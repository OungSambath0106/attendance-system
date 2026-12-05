import { useState } from 'react'
import { ChevronLeft, ChevronRight, SlidersHorizontal } from 'lucide-react'
import { Link, useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Button, Field, Modal, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { AttendanceActivity, AttendanceSummary, attendanceLabels } from './attendanceViews'

const statuses = ['present', 'absent', 'on_leave', 'holiday', 'day_off', 'incomplete']
const filters = {
  status: statuses,
  clock_in_method: ['office', 'outside'],
  clock_out_filter: ['normal', 'missing_clock_out', 'automatic', 'manual', 'historical_missing'],
}
const legend = ['present', 'late_arrival', 'absent', 'holiday', 'day_off', 'on_leave', 'outside', 'missing_clock_out']
const filterLabels = { normal: 'normal_attendance', automatic: 'automatic_clock_out', manual: 'manual_clock_out', historical_missing: 'historical_missing_clock_out_days' }

export default function History() {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext()
  const timezone = branding?.company_timezone || 'Asia/Phnom_Penh'
  const [month, setMonth] = useState(() => new Intl.DateTimeFormat('sv-SE', { year: 'numeric', month: '2-digit', timeZone: timezone }).format(new Date()))
  const [selectedDate, setSelectedDate] = useState(null)
  const [values, setValues] = useState({})
  const [draft, setDraft] = useState(null)
  const first = useQuery('/attendance/history', { month, ...values, page: 1 })
  const second = useQuery(first.data?.last_page > 1 ? '/attendance/history' : null, { month, ...values, page: 2 })
  const summary = useQuery('/attendance/summary', { month, ...values })
  const rows = [...(first.data?.data || []), ...(first.data?.last_page > 1 ? second.data?.data || [] : [])]
  const [year, number] = month.split('-').map(Number)
  const start = Date.UTC(year, number - 1, 1)
  const count = new Date(Date.UTC(year, number, 0)).getUTCDate()
  const offset = (new Date(start).getUTCDay() + 6) % 7
  const weekdays = new Intl.DateTimeFormat(i18n.language, { weekday: 'narrow', timeZone: 'UTC' })
  const monthTitle = new Intl.DateTimeFormat(i18n.language, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(start)
  function changeMonth(candidate) {
    if (!candidate) return
    setSelectedDate(null)
    setMonth(candidate)
  }
  const step = direction => changeMonth(new Date(Date.UTC(year, number - 1 + direction, 1)).toISOString().slice(0, 7))
  const activeRows = selectedDate ? rows.filter(row => row.attendance_date.slice(0, 10) === selectedDate) : rows
  const pending = first.loading || (first.data?.last_page > 1 && (second.loading || !second.data && !second.error))
  const history = { ...first, loading: pending, error: first.error || second.error, refresh: second.error ? second.refresh : first.refresh }
  return <section className="stack">
    <div className="page-heading"><div><h1>{t('history')}</h1><p>{t('ref_history_hint')}</p></div><Button variant="plain" onClick={() => setDraft(values)}><SlidersHorizontal size={16} />{t('ref_filter')}</Button></div>
    {draft && <Modal title={t('ref_filter')} close={() => setDraft(null)}><form className="stack" onSubmit={event => {
      event.preventDefault(); setValues(draft); setSelectedDate(null); setDraft(null)
    }}>
    <div className="filter-grid">
      {Object.entries(filters).map(([key, options]) => <Field label={t(key)} key={key}>
        <select value={draft[key] || ''} onChange={event => { setSelectedDate(null); setDraft({ ...draft, [key]: event.target.value || undefined }) }}>
          <option value="">{t('all')}</option>{options.map(value => <option key={value} value={value}>{t(key === 'clock_out_filter' ? filterLabels[value] || value : value)}</option>)}
        </select>
      </Field>)}
      {['start_date', 'end_date'].map(key => <Field key={key} label={t(key)} type="date" value={draft[key] || ''} onChange={event => {
        setSelectedDate(null); setDraft({ ...draft, [key]: event.target.value || undefined })
      }} />)}
    </div>
    <div className="modal-actions"><Button variant="plain" onClick={() => setDraft({})}>{t('ref_reset')}</Button><Button type="submit">{t('ref_apply')}</Button></div>
    </form></Modal>}
    <div className="emp-history-grid">
      <div className="stack">
        <section className="panel stack">
          <div className="emp-month-controls">
            <Button variant="plain" aria-label={t('previous_month')} onClick={() => step(-1)}><ChevronLeft size={18} /></Button>
            <h2><time dateTime={month}>{monthTitle}</time></h2>
            <Button variant="plain" aria-label={t('next_month')} onClick={() => step(1)}><ChevronRight size={18} /></Button>
          </div>
          <QueryResult query={history}>
            <div className="emp-calendar">
              {Array.from({ length: 7 }, (_, day) => <span key={day}>{weekdays.format(Date.UTC(2026, 10, 30 + day))}</span>)}
              {Array.from({ length: offset }, (_, index) => <span key={`blank-${index}`} />)}
              {Array.from({ length: count }, (_, index) => {
                const day = index + 1
                const date = `${month}-${String(day).padStart(2, '0')}`
                const markers = [...new Set(rows.filter(row => row.attendance_date.slice(0, 10) === date).flatMap(attendanceLabels))].filter(label => legend.includes(label))
                return <button className="emp-day" key={date} type="button" aria-pressed={selectedDate === date}
                  aria-label={[date, ...markers.map(label => t(label))].join(' · ')} onClick={() => setSelectedDate(selectedDate === date ? null : date)}>
                  {day}<span className="emp-markers" aria-hidden="true">{markers.map(label => <i className={`emp-marker emp-marker-${label}`} key={label} />)}</span>
                </button>
              })}
            </div>
          </QueryResult>
          <div className="emp-inline">{legend.map(label => <span className="emp-inline muted" key={label}><i className={`emp-marker emp-marker-${label}`} aria-hidden="true" />{t(label)}</span>)}</div>
        </section>
      </div>
      <section className="stack"><div className="page-heading"><h2>{t('recent_attendance')}</h2>
        {selectedDate && <Button variant="plain" onClick={() => setSelectedDate(null)}>{t('all')}</Button>}</div>
        <QueryResult query={history}><AttendanceActivity rows={activeRows} /></QueryResult>
      </section>
    </div>
    <details className="panel"><summary>{t('monthly_summary')}</summary><QueryResult query={summary}>
      <AttendanceSummary rows={summary.data} />
    </QueryResult></details>
    <Link className="emp-holiday-link" to="/employee/holidays">{t('holidays')}</Link>
  </section>
}
