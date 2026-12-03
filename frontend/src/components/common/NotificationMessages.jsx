import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { useAuth } from '../../hooks/useAuth'
import { can } from '../layout/navigation'
import { EmptyState, Modal } from './UI'

export default function NotificationMessages({ items = [], refresh, closePanel }) {
  const { t, i18n } = useTranslation()
  const { user } = useAuth()
  const navigate = useNavigate()
  const [selected, setSelected] = useState(null)
  const [opening, setOpening] = useState(null)
  const timestamp = item => new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' })
    .format(new Date(item.created_at))

  async function open(item) {
    setOpening(item.id)
    try {
      if (!item.read_at) {
        await api.patch(`/notifications/${item.id}/read`)
        refresh()
      }
      const { event, id } = item.data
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
    <ul className="notification-messages">{items.map(item => <li key={item.id}>
      <button type="button" className={`notification-message${item.read_at ? '' : ' notification-unread'}`}
        disabled={opening !== null} onClick={() => open(item)}>
        {!item.read_at && <span className="notification-dot" aria-label={t('unread')} role="img" />}
        <span><strong>{t(item.data.event)}</strong><time dateTime={item.created_at}>{timestamp(item)}</time></span>
      </button>
    </li>)}</ul>
    {selected && <Modal title={t('notifications')} close={() => setSelected(null)}>
      <p>{t(selected.data.event)}</p><time dateTime={selected.created_at}>{timestamp(selected)}</time>
    </Modal>}
  </>
}
