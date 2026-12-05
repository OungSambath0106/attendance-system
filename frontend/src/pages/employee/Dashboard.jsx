import { useEffect, useRef, useState } from 'react'
import { newRequestId } from '../../utils/requestId'
import { CalendarClock, Clock3, ClipboardCheck, LogIn, LogOut, MapPin, Wifi, WifiOff } from 'lucide-react'
import { Link, useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { clockAction } from '../../components/attendance/clockAction'
import { Button, QueryResult, Badge } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { useNetworkStatus } from '../../hooks/useNetworkStatus'
import { duration, formatTime } from '../../utils/dateUtils'
import { AttendanceTable } from '../shared/AttendanceList'
import OutsideAttendanceForm, { purposeName } from '../../components/attendance/OutsideAttendanceForm'
import { useAuth } from '../../hooks/useAuth'
import { can } from '../../components/layout/navigation'

function useServerClock(source) {
  const [time, setTime] = useState(null)
  useEffect(() => {
    if (!source) return
    const received = performance.now()
    const epoch = new Date(source).getTime()
    const update = () => setTime(new Date(epoch + performance.now() - received))
    update()
    const timer = setInterval(update, 1000)
    return () => clearInterval(timer)
  }, [source])
  return time
}

function Clock({ time, timezone, hour12 }) {
  const { i18n } = useTranslation()
  if (!time) return null
  const formatter = new Intl.DateTimeFormat(i18n.language, { timeZone: timezone, hour: 'numeric', minute: '2-digit', second: '2-digit', hour12 })
  return <><p className="clock-date">{new Intl.DateTimeFormat(i18n.language, { timeZone: timezone, dateStyle: 'full' }).format(time)}</p>
    <div className="clock-time">{formatter.format(time)}</div></>
}

function liveWorkingMinutes(record, time) {
  const clockedIn = new Date(record.clock_in_at).getTime()
  const now = time.getTime()
  const minutes = milliseconds => Math.max(0, Math.floor(milliseconds / 60_000))
  const breakStart = record.scheduled_break_start_at
  const breakEnd = record.scheduled_break_end_at
  const unpaid = breakStart && breakEnd
    ? minutes(Math.min(now, new Date(breakEnd).getTime()) - Math.max(clockedIn, new Date(breakStart).getTime()))
    : Number(record.break_minutes || 0)
  return Math.max(0, minutes(now - clockedIn) - unpaid)
}

export default function Dashboard() {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext()
  const { user } = useAuth()
  const hour12 = branding?.time_format !== '24h'
  const profile = useQuery('/my-profile')
  const today = useQuery('/attendance/today')
  const { refresh: refreshToday } = today
  const onApprovedLeave = today.data?.on_approved_leave
  useEffect(() => {
    if (!onApprovedLeave) return
    const refresh = () => refreshToday({ background: true })
    const timer = window.setInterval(refresh, 30_000)
    window.addEventListener('focus', refresh)
    return () => {
      window.clearInterval(timer)
      window.removeEventListener('focus', refresh)
    }
  }, [onApprovedLeave, refreshToday])
  const currentTime = useServerClock(today.data?.server_time)
  const network = useNetworkStatus(today.data?.can_clock_in)
  const history = useQuery('/attendance/history')
  const month = today.data?.attendance_date?.slice(0, 7)
  const summary = useQuery(month ? '/attendance/summary' : null, { month })
  const [busy, setBusy] = useState(false)
  const [outsideForm, setOutsideForm] = useState(false)
  const submitting = useRef(false)
  const request = useRef(null)
  const action = clockAction(today.data, network)
  const clockingOut = action.label === 'clock_out'
  const leaveBlocksClockIn = today.data?.on_approved_leave && action.label === 'clock_in'
  const record = today.data?.attendance
  const schedule = today.data?.schedule
  const late = Number(record?.late_minutes ?? 0)
  const halfDay = today.data?.half_day_minutes
  const lateDuration = minutes => duration(minutes).replace(/ 0m$/, '')
  const lateDisplay = halfDay && late >= halfDay
    ? [t('half_day'), late > halfDay && lateDuration(late - halfDay)].filter(Boolean).join(' + ')
    : lateDuration(late)
  const time = value => formatTime(value, today.data?.timezone, i18n.language, hour12)
  const networkKey = network.loading ? 'network_checking' : network.error ? 'network_error' : network.data?.network_verified ? 'network_authorized' : 'network_unauthorized'
  async function submit() {
    if (submitting.current || !action.enabled) return
    submitting.current = true
    setBusy(true)
    const path = clockingOut ? 'clock-out' : 'clock-in'
    request.current = request.current?.path === path ? request.current : { path, id: newRequestId() }
    try {
      await api.post(`/attendance/${path}`, { request_id: request.current.id })
      request.current = null
      toast.success(t(clockingOut ? 'clock_out_success' : 'clock_in_success'))
      await Promise.all([today.refresh(), history.refresh(), summary.refresh()])
    } catch (error) {
      if (error.response) request.current = null
      toast.error(errorText(error))
      if (!clockingOut) network.refresh()
      await today.refresh()
    } finally {
      setBusy(false)
      submitting.current = false
    }
  }

  return <div className="stack">
    <div className="page-heading employee-dashboard-heading">
      {profile.data?.avatar && <img className="avatar profile-avatar" alt="" src={`/api/v1/employees/${profile.data.id}/avatar`} />}
      <div><p className="eyebrow">{t('employee_portal')}</p><h1>{t('greeting', { name: profile.data?.user?.name || '' })}</h1>
      <p>{[profile.data?.employee_code, profile.data?.department?.name, profile.data?.position?.name].filter(Boolean).join(' · ')}</p></div></div>
    <QueryResult query={today}>
      {today.data && <div className="employee-grid">
        <section className="clock-card"><Clock3 size={25} /><Clock time={currentTime} timezone={today.data.timezone} hour12={hour12} />
          <div className="clock-divider" />
          <div className={`network-strip ${networkKey}`}>
            {network.data?.network_verified ? <Wifi size={20} /> : <WifiOff size={20} />}
            <div><strong>{t(networkKey)}</strong>{network.data?.network_name && <small>{network.data.network_name}</small>}</div>
          </div>
          {leaveBlocksClockIn ? <p className="clock-hint">{t('clock_in_approved_leave')}</p> : <>
            {!clockingOut && !network.loading && !network.data?.network_verified && <p className="clock-hint">{t('network_instruction')}</p>}
            <Button variant="white" className="clock-button" onClick={submit} disabled={!action.enabled || busy}>
              {clockingOut ? <LogOut size={22} /> : <LogIn size={22} />}{t(busy ? 'loading' : action.label)}</Button>
          </>}
          {today.data.can_go_outside && can(user, 'outside_attendance.submit') &&
            <Button variant="white" className="clock-button" onClick={() => setOutsideForm(true)}
              disabled={busy || network.loading || !!network.error || network.data?.network_verified !== false}>
              <MapPin size={22} />{t('go_outside')}
            </Button>}
          <Button variant="glass" onClick={network.refresh} disabled={network.loading}>{t('retry_network')}</Button>
        </section>
        <div className="stack"><section className="panel"><h2><CalendarClock size={20} />{t('schedule')}</h2>
          <p className="schedule-range">{schedule?.scheduled_start_at ? `${time(schedule.scheduled_start_at)} – ${time(schedule.scheduled_end_at)}` : t('no_schedule')}</p>
          {record && <Badge value={record.missing_clock_out ? 'missing_clock_out'
            : today.data.can_clock_out && record.clock_in_method !== 'outside' && record.status !== 'incomplete' ? 'currently_working' : record.status} />}
        </section>
        <section className="panel"><h2><ClipboardCheck size={20} />{t('today')}</h2><dl className="details">
          <div><dt>{t('clock_in')}</dt><dd>{time(record?.clock_in_at)}</dd></div>
          {record?.clock_in_method && <div><dt>{t('clock_in_method')}</dt><dd>{t(record.clock_in_method)}</dd></div>}
          {today.data.outside_purpose && <div><dt>{t('outside_work_purpose')}</dt><dd>{purposeName(today.data.outside_purpose, i18n.language)}</dd></div>}
          <div><dt>{t('clock_out')}</dt><dd>{time(record?.clock_out_at)}</dd></div>
          <div><dt>{t('working_time')}</dt><dd>{duration(today.data.can_clock_out && currentTime ? liveWorkingMinutes(record, currentTime) : today.data.working_minutes)}</dd></div>
          <div><dt>{t('late_arrival')}</dt><dd>{lateDisplay}</dd></div>
          <div><dt>{t('early_leave_minutes')}</dt><dd>{duration(record?.early_leave_minutes, { showZeroHours: true })}</dd></div>
        </dl></section></div>
      </div>}
    </QueryResult>
    <section className="panel"><h2>{t('monthly_summary')}</h2><QueryResult query={summary}>
      {summary.data && <div className="summary">
        {summary.data.filter(row => row.status !== 'incomplete').map(row => <div key={row.status}><Badge value={row.status} /><strong>{row.days}</strong></div>)}
        <div><Badge value="missing_clock_out" /><strong>{summary.data.reduce((total, row) => total + Number(row.missing_clock_out_days || 0), 0)}</strong></div>
        <div><Badge value="outside_attendance_count" />
          <strong>{summary.data.reduce((total, row) => total + Number(row.outside_attendance_count || 0), 0)}</strong></div>
      </div>}
    </QueryResult></section>
    <section className="panel"><div className="section-heading"><h2>{t('recent_attendance')}</h2><Link to="/employee/history">{t('history')}</Link></div>
      <QueryResult query={history}><AttendanceTable rows={history.data?.data?.slice(0, 5)} /></QueryResult></section>
    {outsideForm && <OutsideAttendanceForm employee={profile.data?.user?.name || user.name} serverTime={currentTime || today.data?.server_time}
      closed={() => setOutsideForm(false)} saved={async () => {
        setOutsideForm(false)
        await Promise.all([today.refresh(), history.refresh(), summary.refresh()])
      }} />}
  </div>
}
