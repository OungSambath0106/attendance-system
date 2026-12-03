import { useTranslation } from 'react-i18next'
import { Badge, DataTable, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'

export default function Schedule() {
  const { t } = useTranslation()
  const query = useQuery('/my-schedule')
  return <section className="stack">
    <h1>{t('standard_office_schedule')}</h1>
    <div className="panel"><QueryResult query={query}>
      <DataTable rows={query.data} columns={[
        { key: 'day_of_week', label: t('date'), render: row => t(`weekday_${row.day_of_week}`) },
        { key: 'is_working_day', label: t('status'), render: row => <Badge value={row.is_working_day ? 'is_working_day' : 'day_off'} /> },
        ...['start_time', 'end_time', 'break_start', 'break_end', 'grace_minutes'].map(key => ({
          key, label: t(key), render: row => row.is_working_day ? row[key] ?? '—' : '—',
        })),
      ]} />
    </QueryResult></div>
  </section>
}
