import { useEffect, useRef, useState } from 'react'
import { newRequestId } from '../../utils/requestId'
import { ArrowRight, CalendarClock, CheckCircle2, ChevronRight, Clock3, LogIn, LogOut, MapPin, RotateCw, Wifi, WifiOff } from 'lucide-react'
import { Link, useOutletContext, useSearchParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { clockAction } from '../../components/attendance/clockAction'
import { QueryResult, Badge } from '../../components/common/UI'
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
  return <div className="emp-hero-time">{formatter.formatToParts(time).map((part, index) =>
    part.type === 'dayPeriod' ? <small key={index}>{part.value}</small> : part.value)}</div>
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
  const greetingDate = currentTime && new Intl.DateTimeFormat(i18n.language === 'en' ? 'en-GB' : i18n.language, {
    timeZone: timezone, weekday: 'long', day: '2-digit', month: 'long',
  }).formatToParts(currentTime).map((part, index, parts) =>
    i18n.language === 'en' && part.type === 'literal' && parts[index - 1]?.type === 'weekday' ? ', ' : part.value).join('')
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
      {currentTime && <time dateTime={today.data.attendance_date}>{greetingDate}</time>}
      <h1>{t(hour == null ? 'home' : hour < 12 ? 'ref_morning' : hour < 18 ? 'ref_afternoon' : 'ref_evening')}</h1>
      <p>{t('emp_welcome')}</p>
    </section>
    <div className="emp-home-hero">{today.loading ? <div className="emp-hero" role="status">
      <span>{t('loading')}</span><div className="emp-skeleton" aria-hidden="true" /><div className="emp-skeleton emp-skeleton-short" aria-hidden="true" />
    </div> : <QueryResult query={today}>
      {today.data && <section className="emp-hero">
        <div className="emp-hero-heading"><h2>{t('emp_today_attendance')}</h2><Badge value={status === 'currently_working' ? 'ref_working' : status} /></div>
        <Clock time={currentTime} timezone={timezone} hour12={hour12} />
        <div><span className="emp-hero-copy">{t('standard_office_schedule')}</span><p className="emp-hero-copy">{schedule?.scheduled_start_at ? `${time(schedule.scheduled_start_at)} – ${time(schedule.scheduled_end_at)}` : t('no_schedule')}</p></div>
        {working != null && record?.clock_in_at && (record.clock_out_method !== 'automatic' || record.scheduled_end_at) &&
          <p className="emp-hero-copy">{t(record.clock_out_method === 'automatic' ? 'provisional_working_minutes' : 'working_time')} · {duration(working)}</p>}
        {status === 'attendance_completed' ? <div className="emp-action-ring emp-action-done"><span><CheckCircle2 size={24} />{t('ref_completed')}</span></div>
          : leaveBlocksClockIn ? <p className="emp-hero-copy">{t('clock_in_approved_leave')}</p>
          : !record?.clock_out_at && <div className={`emp-action-ring ${clockingOut ? 'emp-action-working' : ''}`}>
            <button type="button" aria-label={t(action.label)} onClick={submit} disabled={!action.enabled || busy}>
              {clockingOut ? <LogOut size={23} aria-hidden="true" /> : <Clock3 size={23} aria-hidden="true" />}
              {t(busy ? 'loading' : action.label)}
            </button>
          </div>}
        <div className={`emp-network ${networkKey}`}>
          {network.data?.network_verified ? <Wifi size={15} /> : <WifiOff size={15} />}
          <span>{t(networkKey === 'network_authorized' ? 'ref_verified' : networkKey === 'network_unauthorized' ? 'ref_external' : networkKey)}</span>
          {!network.data?.network_verified && <button className="emp-network-retry" type="button" aria-label={t('retry_network')} title={t('retry_network')} onClick={network.refresh} disabled={network.loading}><RotateCw size={14} /></button>}
        </div>
      </section>}
    </QueryResult>}

    </div>
      {today.data && <div className="emp-times">
        <section className="panel emp-time-card"><h2><LogIn size={15} />{t('clock_in')}</h2>
          <strong>{time(record?.clock_in_at)}</strong>
          {record?.clock_in_method && <p className="muted">{t(record.clock_in_method)}</p>}
          {today.data.outside_purpose && <p className="muted">{purposeName(today.data.outside_purpose, i18n.language)}</p>}
          {late > 0 && <p className="muted">{t('late_arrival')} · <span>{lateDisplay}</span></p>}
        </section>
        <section className="panel emp-time-card"><h2><LogOut size={15} />{t('clock_out')}</h2>
          <strong>{attendanceTime(record, i18n.language, 'out', hour12)}</strong>
          {record?.clock_out_method && <p className="muted">{t(record.clock_out_method)}</p>}
          {record?.clock_out_method === 'automatic' && <p className="muted">{t('missing_clock_out')}</p>}
        </section>
      </div>}
      {can(user, 'outside_attendance.submit') && today.data && (!record?.clock_in_at || outsideRequested) && <div className="emp-home-outside">
        <button className="panel emp-outside-action" type="button" aria-label={t('go_outside')} onClick={() => { setOutsideReceipt(null); setOutsideForm(true) }} disabled={!showOutside || outsideDisabled}>
          <span className="emp-tile-icon"><MapPin size={22} /></span><span><strong>{t('go_outside')}</strong><small>{t(!showOutside ? 'ref_outside_ineligible' : network.loading ? 'network_checking' : network.error ? 'network_error' : network.data?.network_verified ? 'ref_outside_office' : 'emp_outside_hint')}</small></span><ChevronRight size={16} />
        </button>
      </div>}
      {outsideReceipt && <section className="panel stack emp-home-outside" role="status">
        <strong className="emp-inline"><CheckCircle2 size={19} />{t('outside_success')}</strong>
        {can(user, 'outside_attendance.view_own') && <Link to={`/employee/outside-attendances/${outsideReceipt}`}>{t('view_details')}</Link>}
      </section>}
      <section className="emp-home-month"><div className="page-heading"><h2>{t('ref_this_month')}</h2><Link to="/employee/history">{t('ref_view_history')}</Link></div>
        <QueryResult query={summary}><AttendanceSummary rows={summary.data} compact /></QueryResult>
      </section>
      {can(user, 'profile.self') && <Link className="panel emp-outside-action emp-home-schedule" to="/employee/schedule">
        <span className="emp-tile-icon"><CalendarClock size={20} /></span><span>{t('standard_office_schedule')}</span><ArrowRight size={18} />
      </Link>}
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
