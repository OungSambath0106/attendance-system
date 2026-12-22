import { useState } from 'react'
import { ChevronRight } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useOutletContext } from 'react-router-dom'
import { Badge, EmptyState, Modal } from '../../components/common/UI'
import { duration, formatTime } from '../../utils/dateUtils'

export function attendanceStatus(row) {
  if (row.missing_clock_out || row.clock_out_method === 'automatic') return 'missing_clock_out'
  if (row.clock_in_at && row.clock_out_at) return 'attendance_completed'
  if (row.clock_in_at && row.status === 'present') return 'currently_working'
  return row.status
}

export function attendanceLabels(row) {
  return [...new Set([row.status, attendanceStatus(row), row.late_minutes > 0 && 'late_arrival',
    (row.clock_in_method === 'outside' || row.outside_visit_count > 0) && 'outside'].filter(Boolean))]
}

export function attendanceTime(row, language, direction, hour12 = true) {
  const value = direction === 'in' ? row?.clock_in_at : row?.clock_out_at
  if (direction === 'out' && row?.clock_out_method === 'automatic' && value) {
    return new Intl.DateTimeFormat(language, { timeZone: 'Asia/Phnom_Penh', dateStyle: 'medium', timeStyle: 'short', hour12 }).format(new Date(value))
  }
  return formatTime(value, row?.timezone, language, hour12)
}

export function AttendanceSummary({ rows, compact }) {
  const { t } = useTranslation()
  if (!rows) return null
  const days = status => rows.reduce((count, row) => count + (row.status === status ? Number(row.days) : 0), 0)
  const total = key => rows.reduce((count, row) => count + Number(row[key] || 0), 0)
  const stats = { present: days('present') + days('incomplete'), late_arrival: total('late_days'),
    absent: days('absent'), on_leave: days('on_leave'), missing_clock_out: total('missing_clock_out_days'),
    outside_attendance_count: total('outside_attendance_count') }
  if (compact) return <div className="emp-mini-stats">{['present', 'late_arrival', 'absent'].map(key =>
    <div className={`panel emp-mini-${key}`} key={key}><strong>{stats[key]}</strong><span>{t(key === 'late_arrival' ? 'ref_late' : key)}</span></div>)}</div>
  return <div className="emp-stat-grid">{Object.entries(stats).map(([key, value]) => <div key={key}><strong>{value}</strong><Badge value={key} /></div>)}</div>
}

export function AttendanceActivity({ rows = [] }) {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext()
  const [selected, setSelected] = useState(null)
  const hour12 = branding?.time_format !== '24h'
  const date = row => new Intl.DateTimeFormat(i18n.language, { weekday: 'long', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(`${row.attendance_date.slice(0, 10)}T00:00:00Z`))
  const workingLabel = row => row.clock_out_method === 'automatic' ? 'provisional_working_minutes' : 'working_time'
  const details = row => <dl className="form-grid">
    <div><dt>{t('clock_in')}</dt><dd>{attendanceTime(row, i18n.language, 'in', hour12)}{row.clock_in_method && ` · ${t(row.clock_in_method)}`}</dd></div>
    <div><dt>{t('clock_out')}</dt><dd>{attendanceTime(row, i18n.language, 'out', hour12)}{row.clock_out_method && ` · ${t(row.clock_out_method)}`}</dd></div>
    <div><dt>{t(workingLabel(row))}</dt><dd>{row.clock_out_method === 'automatic' && !row.scheduled_end_at ? '—' : duration(row.working_minutes)}</dd></div>
  </dl>
  return <div className="stack">
    {!rows.length && <EmptyState />}
    {rows.map(row => <article className="panel emp-activity" key={row.id}>
      <button type="button" className="emp-activity-head" aria-label={`${t('details')} · ${date(row)}`} onClick={() => setSelected(row)}>
        <span className="emp-date-tile">{row.attendance_date.slice(8, 10)}</span>
        <span><strong>{date(row)}</strong><span className="emp-inline">{attendanceLabels(row).map(label => <Badge key={label} value={label} />)}</span></span>
        <ChevronRight size={16} />
      </button>
      <dl className="emp-activity-times">
        <div><dt>{t('clock_in')}</dt><dd>{attendanceTime(row, i18n.language, 'in', hour12)}</dd></div>
        <div><dt>{t('clock_out')}</dt><dd>{attendanceTime(row, i18n.language, 'out', hour12)}</dd></div>
      </dl>
      {row.clock_out_method === 'automatic' && <p className="muted">{t('employee_auto_clock_out', { time: attendanceTime(row, i18n.language, 'out', hour12) })}</p>}
    </article>)}
    {selected && <Modal title={date(selected)} close={() => setSelected(null)}>
      <div className="stack"><div className="emp-inline">{attendanceLabels(selected).map(label => <Badge key={label} value={label} />)}</div>
        {details(selected)}
        {selected.clock_out_method === 'automatic' && <p>{t('employee_auto_clock_out', { time: attendanceTime(selected, i18n.language, 'out', hour12) })}</p>}
        <p>{t('late_arrival')} · {duration(selected.late_minutes)}</p>
      </div>
    </Modal>}
  </div>
}
