import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Bell, CalendarDays, Clock3, MapPin, X } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { useAuth } from '../../hooks/useAuth'
import { can } from '../layout/navigation'
import { Button, EmptyState, Modal } from './UI'

export default function NotificationMessages({ items = [], refresh, closePanel, canClear = false, employee = false }) {
  const { t, i18n } = useTranslation()
  const { user } = useAuth()
  const navigate = useNavigate()
  const [selected, setSelected] = useState(null)
  const [opening, setOpening] = useState(null)
  const timestamp = item => new Intl.DateTimeFormat(i18n.language, {
    dateStyle: 'medium', timeStyle: 'short',
  })
    .format(new Date(item.created_at))
  const missed = item => item.data.event === 'missed_clock_out'
  const outside = item => item.data.event === 'outside_attendance'
  const outsideTime = item => new Intl.DateTimeFormat(i18n.language, {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Phnom_Penh',
  }).format(new Date(item.data.submitted_at))
  const missedDate = item => new Intl.DateTimeFormat(i18n.language, { dateStyle: 'long', timeZone: 'UTC' })
    .format(new Date(`${item.data.attendance_date}T00:00:00Z`))

  async function clear(item) {
    setOpening(item.id)
    try {
      await api.patch(`/notifications/${item.id}/dismiss`)
      await refresh()
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      setOpening(null)
    }
  }

  async function open(item) {
    setOpening(item.id)
    try {
      if (!item.read_at) {
        await api.patch(`/notifications/${item.id}/read`)
        refresh()
      }
      const { event, id } = item.data
      if (outside(item) && can(user, 'outside_attendance.view_all') && Number.isInteger(item.data.outside_attendance_id)) {
        closePanel?.()
        navigate(`/admin/outside-attendances/${item.data.outside_attendance_id}`)
        return
      }
      if (missed(item) && can(user, 'attendances.view') && Number.isInteger(item.data.attendance_id)) {
        closePanel?.()
        navigate(`/admin/attendances/${item.data.attendance_id}`)
        return
      }
      if (event?.startsWith('leave_') && Number.isInteger(id) && id > 0) {
        const path = event === 'leave_submitted' && can(user, 'leave.review') ? '/admin/leave-requests'
          : can(user, 'leave.self') ? '/employee/leave' : null
        if (path) {
          closePanel?.()
          navigate(`${path}?request=${id}`)
          return
        }
      }
      setSelected(item)
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      setOpening(null)
    }
  }

  if (!items.length && !selected) return <EmptyState />

  return <>
    <ul className="notification-messages">{items.map(item => <li key={item.id} className={canClear ? `notification-row${item.read_at ? '' : ' notification-unread'}` : undefined}>
      {canClear && <Button variant="plain" className="notification-clear" aria-label={t('clear_notification')} title={t('clear_notification')}
        disabled={opening !== null} onClick={() => clear(item)}><X size={16} aria-hidden="true" /></Button>}
      <button type="button" className={`notification-message${canClear || item.read_at ? '' : ' notification-unread'}`}
        disabled={opening !== null} onClick={() => open(item)}>
        {employee && <span className="emp-tile-icon" aria-hidden="true">
          {outside(item) ? <MapPin size={18} /> : missed(item) ? <Clock3 size={18} /> : item.data.event?.startsWith('leave_') ? <CalendarDays size={18} /> : <Bell size={18} />}
        </span>}
        {!item.read_at && <span className="notification-dot" aria-label={t('unread')} role="img" />}
        <span className="notification-message-copy"><strong>{t(outside(item) ? 'go_outside' : item.data.event)}</strong>
          {outside(item) ? <>
            <span>{t('outside_notification_message', { name: item.data.employee_name,
              purpose: i18n.language === 'km' ? item.data.outside_purpose_kh || item.data.outside_purpose : item.data.outside_purpose })}</span>
            <time dateTime={item.data.submitted_at}>{outsideTime(item)}</time>
          </> : missed(item) ? <>
            <span>{item.data.employee_name}</span>
            <time dateTime={item.data.attendance_date}>{missedDate(item)}</time>
            {/* <span>{t('view_details')}</span> */}
          </> : <time dateTime={item.created_at}>{timestamp(item)}</time>}
        </span>
      </button>
    </li>)}</ul>
    {selected && <Modal title={t('notifications')} close={() => setSelected(null)}>
      <p>{t(selected.data.event)}</p><time dateTime={selected.created_at}>{timestamp(selected)}</time>
    </Modal>}
  </>
}
