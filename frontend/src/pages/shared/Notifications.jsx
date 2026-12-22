import { ArrowLeft } from 'lucide-react'
import { useState } from 'react'
import { useLocation, useNavigate, useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import NotificationMessages from '../../components/common/NotificationMessages'
import { Button, Pagination, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'

export default function Notifications() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { refreshNotifications } = useOutletContext()
  const { pathname } = useLocation()
  const [page, setPage] = useState(1)
  const query = useQuery('/notifications', { page })
  function refresh() {
    query.refresh({ background: true })
    refreshNotifications({ background: true })
  }

  async function readAll() {
    try { await api.patch('/notifications/read-all'); refresh() }
    catch (error) { toast.error(errorText(error)) }
  }

  return <section className="stack"><div className="page-heading"><div className="page-heading-title">
    {pathname.startsWith('/employee/') && <button className="emp-page-back" type="button" aria-label={t('profile')} onClick={() => navigate(-1)}><ArrowLeft size={19} /></button>}
    <h1>{t('notifications')}</h1>
  </div><Button onClick={readAll} disabled={!query.unread}>{t('mark_all_read')}</Button></div>
    <div className="panel"><QueryResult query={query}>
      <NotificationMessages items={query.data?.data} refresh={refresh} employee={pathname.startsWith('/employee/')} />
      <Pagination data={query.data} onChange={setPage} />
    </QueryResult></div></section>
}
