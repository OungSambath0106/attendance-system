import { ArrowLeft } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useLocation, useNavigate } from 'react-router-dom'
import { Badge, EmptyState, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'

export default function Schedule() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const query = useQuery('/my-schedule')
  return <section className="stack">
    <div className="page-heading"><div className="page-heading-title">
      {pathname.startsWith('/employee/') && <button className="emp-page-back" type="button" aria-label={t('profile')} onClick={() => navigate(-1)}><ArrowLeft size={19} /></button>}
      <h1>{t('standard_office_schedule')}</h1>
    </div></div>
    <QueryResult query={query}>
      {query.data?.length ? <div className="emp-grid">{query.data.map(row => <article className="panel stack" key={row.day_of_week}>
        <div className="emp-inline"><h2>{t(`weekday_${row.day_of_week}`)}</h2><Badge value={row.is_working_day ? 'is_working_day' : 'day_off'} /></div>
        {row.is_working_day && <dl className="form-grid">
          {['start_time', 'end_time', 'break_start', 'break_end', 'grace_minutes'].map(key => <div key={key}><dt>{t(key)}</dt><dd>{row[key] ?? '—'}</dd></div>)}
        </dl>}
      </article>)}</div> : <EmptyState />}
    </QueryResult>
  </section>
}
