import { useEffect, useRef, useState } from 'react'
import { newRequestId } from '../../utils/requestId'
import { ArrowRight, CalendarClock, CheckCircle2, Clock3, LogIn, LogOut, MapPin, Wifi, WifiOff } from 'lucide-react'
import { Link, useOutletContext, useSearchParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { clockAction } from '../../components/attendance/clockAction'
import { Button, QueryResult, Badge } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { useNetworkStatus } from '../../hooks/useNetworkStatus'
import { duration, formatTime } from '../../utils/dateUtils'
import OutsideAttendanceForm, { purposeName } from '../../components/attendance/OutsideAttendanceForm'
import { AttendanceActivity, AttendanceSummary, attendanceStatus, attendanceTime } from './attendanceViews'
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
  return source ? time : null
}

function Clock({ time, timezone, hour12 }) {
  const { i18n } = useTranslation()
  if (!time) return <div className="emp-hero-time">--:--</div>
  const formatter = new Intl.DateTimeFormat(i18n.language, { timeZone: timezone, hour: 'numeric', minute: '2-digit', second: '2-digit', hour12 })
  return <div className="emp-hero-time">{formatter.format(time)}</div>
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
  const { branding, profile } = useOutletContext()
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const hour12 = branding?.time_format !== '24h'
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
  const [outsideReceipt, setOutsideReceipt] = useState(null)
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

  const timezone = today.data?.timezone
  const hour = currentTime && Number(new Intl.DateTimeFormat('en', { timeZone: timezone, hour: 'numeric', hourCycle: 'h23' }).format(currentTime))
  const status = record ? attendanceStatus(record) : today.data?.on_approved_leave ? 'on_leave' : 'not_started'
  const working = today.data?.can_clock_out && currentTime && record ? liveWorkingMinutes(record, currentTime) : today.data?.working_minutes
  const showOutside = today.data?.can_go_outside && can(user, 'outside_attendance.submit')
  const outsideDisabled = busy || network.loading || !!network.error || network.data?.network_verified !== false
  const outsideRequested = params.get('outside') === '1'
  function closeOutside() {
    setOutsideForm(false)
    if (outsideRequested) setParams({}, { replace: true })
  }
  return <div className="emp-dashboard">
    <section className="emp-welcome">
      {currentTime && <time dateTime={today.data.attendance_date}>{new Intl.DateTimeFormat(i18n.language, { timeZone: timezone, dateStyle: 'full' }).format(currentTime)}</time>}
      <h1>{t(hour == null ? 'greeting' : hour < 12 ? 'emp_morning' : hour < 18 ? 'emp_afternoon' : 'emp_evening', { name: profile.data?.user?.name || user.name })}</h1>
      <p>{t('emp_welcome')}</p>
    </section>
    <div className="stack">{today.loading ? <div className="emp-hero" role="status">
      <span>{t('loading')}</span><div className="emp-skeleton" aria-hidden="true" /><div className="emp-skeleton emp-skeleton-short" aria-hidden="true" />
    </div> : <QueryResult query={today}>
      {today.data && <section className="emp-hero">
        <div className="emp-inline"><Clock3 size={20} aria-hidden="true" /><h2>{t('emp_today_attendance')}</h2><Badge value={status} /></div>
        <Clock time={currentTime} timezone={timezone} hour12={hour12} />
        <div><h3>{t('standard_office_schedule')}</h3><p className="emp-hero-copy">{schedule?.scheduled_start_at ? `${time(schedule.scheduled_start_at)} – ${time(schedule.scheduled_end_at)}` : t('no_schedule')}</p></div>
        {working != null && record?.clock_in_at && (record.clock_out_method !== 'automatic' || record.scheduled_end_at) &&
          <p className="emp-hero-copy">{t(record.clock_out_method === 'automatic' ? 'provisional_working_minutes' : 'working_time')} · {duration(working)}</p>}
        <div className={`emp-network ${networkKey}`}>
          {network.data?.network_verified ? <Wifi size={19} /> : <WifiOff size={19} />}
          <span>{t(networkKey)}</span>{network.data?.network_name && <small>{network.data.network_name}</small>}
          <Button variant="glass" onClick={network.refresh} disabled={network.loading}>{t('retry_network')}</Button>
        </div>
        {status === 'attendance_completed' ? <p className="emp-inline"><CheckCircle2 size={20} />{t('emp_attendance_done')}</p>
          : leaveBlocksClockIn ? <p className="emp-hero-copy">{t('clock_in_approved_leave')}</p>
          : !record?.clock_out_at && <>{!clockingOut && !network.loading && !network.data?.network_verified && <p className="emp-hero-copy">{t('network_instruction')}</p>}
            <Button variant="white" className="clock-button" onClick={submit} disabled={!action.enabled || busy}>
              {clockingOut ? <LogOut size={22} /> : <LogIn size={22} />}{t(busy ? 'loading' : action.label)}
            </Button></>}
      </section>}
    </QueryResult>}
    {showOutside && <button className="panel emp-outside-action" type="button" aria-label={t('go_outside')} onClick={() => { setOutsideReceipt(null); setOutsideForm(true) }} disabled={outsideDisabled}>
      <span className="emp-tile-icon"><MapPin size={22} /></span><span><strong>{t('go_outside')}</strong><small>{t('emp_outside_hint')}</small></span><ArrowRight size={19} />
    </button>}
    {outsideRequested && today.data && !network.loading && (!showOutside || outsideDisabled) && <p className="panel muted" role="status">{t('emp_outside_unavailable')}</p>}
    {outsideReceipt && <section className="panel stack" role="status">
      <strong className="emp-inline"><CheckCircle2 size={19} />{t('outside_success')}</strong>
      {can(user, 'outside_attendance.view_own') && <Link to={`/employee/outside-attendances/${outsideReceipt}`}>{t('view_details')}</Link>}
    </section>}
    </div>
    <div className="stack">
      {today.data && <div className="emp-times">
        <section className="panel emp-time-card"><span className="emp-tile-icon"><LogIn size={19} /></span><h2>{t('clock_in')}</h2>
          <strong>{time(record?.clock_in_at)}</strong>
          {record?.clock_in_method && <p className="muted">{t(record.clock_in_method)}</p>}
          {today.data.outside_purpose && <p className="muted">{purposeName(today.data.outside_purpose, i18n.language)}</p>}
          {late > 0 && <p className="muted">{t('late_arrival')} · <span>{lateDisplay}</span></p>}
        </section>
        <section className="panel emp-time-card"><span className="emp-tile-icon"><LogOut size={19} /></span><h2>{t('clock_out')}</h2>
          <strong>{attendanceTime(record, i18n.language, 'out', hour12)}</strong>
          {record?.clock_out_method && <p className="muted">{t(record.clock_out_method)}</p>}
          {record?.clock_out_method === 'automatic' && <p className="muted">{t('missing_clock_out')}</p>}
        </section>
      </div>}
      <section className="panel"><div className="section-heading"><h2>{t('monthly_summary')}</h2><Link to="/employee/history">{t('history')}</Link></div>
        <QueryResult query={summary}><AttendanceSummary rows={summary.data} /></QueryResult>
      </section>
      {can(user, 'profile.self') && <Link className="panel emp-outside-action" to="/employee/schedule">
        <span className="emp-tile-icon"><CalendarClock size={20} /></span><span>{t('standard_office_schedule')}</span><ArrowRight size={18} />
      </Link>}
    </div>
    <section className="emp-recent stack"><div className="page-heading"><h2>{t('recent_attendance')}</h2><Link to="/employee/history">{t('history')}</Link></div>
      <QueryResult query={history}><AttendanceActivity rows={history.data?.data?.slice(0, 5)} /></QueryResult>
    </section>
    {(outsideForm || outsideRequested && showOutside && !outsideDisabled) && <OutsideAttendanceForm employee={profile.data?.user?.name || user.name} serverTime={currentTime || today.data?.server_time}
      closed={closeOutside} saved={async outside => {
        closeOutside()
        setOutsideReceipt(outside?.id)
        await Promise.all([today.refresh(), history.refresh(), summary.refresh()])
      }} />}
  </div>
}
