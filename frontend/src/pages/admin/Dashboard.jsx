import { Activity, CalendarCheck, CalendarClock, CircleAlert, ClipboardList, Clock3, UserCheck, UserMinus, Users } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { useTranslation } from 'react-i18next'
import { QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly } from '../../utils/dateUtils'
import { AttendanceTable } from '../shared/AttendanceList'

const icons = [Users, CalendarClock, UserCheck, Activity, CalendarCheck, Clock3, UserMinus, CalendarCheck, Users, CircleAlert, ClipboardList, Clock3]

function Chart({ title, rows, category = 'attendance_date', lines = false, metrics }) {
  const { t } = useTranslation()
  const Graph = lines ? LineChart : BarChart
  const Series = lines ? Line : Bar
  return <section className="panel chart"><h2>{t(title)}</h2>
    <ResponsiveContainer width="100%" height={245}>
      <Graph data={rows} margin={{ left: -18, right: 12, top: 8 }}>
        <CartesianGrid stroke="var(--border)" vertical={false} />
        <XAxis dataKey={category} tickFormatter={value => category === 'attendance_date' ? dateOnly(value).slice(0, 5) : value} tick={{ fill: 'var(--muted)', fontSize: 12 }} />
        <YAxis allowDecimals={false} tick={{ fill: 'var(--muted)', fontSize: 12 }} />
        <Tooltip contentStyle={{ background: 'var(--surface)', border: '1px solid var(--border)', color: 'var(--ink)' }} /><Legend />
        {metrics.map((key, index) => <Series key={key} dataKey={key} name={t(key)} fill={['#2563eb', '#f59e0b', '#14b8a6'][index]} stroke={['#2563eb', '#f59e0b', '#14b8a6'][index]} />)}
      </Graph>
    </ResponsiveContainer></section>
}

export default function Dashboard() {
  const { t } = useTranslation()
  const query = useQuery('/admin/dashboard')
  const data = query.data
  return <div className="stack"><div className="page-heading"><div><p className="eyebrow">{t('admin_portal')}</p><h1>{t('dashboard')}</h1></div></div>
    <QueryResult query={query}>{data && <>
      <div className="stats-grid">{Object.entries(data.cards).map(([key, value], index) => {
        const Icon = icons[index]
        return <article className="panel stat" key={key}><span className="stat-icon"><Icon size={19} /></span><span>{t(key)}</span><strong>{value}</strong></article>
      })}</div>
      <div className="chart-grid">
        <Chart title="weekly_overview" rows={data.trend.slice(-7)} metrics={['present', 'absent']} />
        <Chart title="monthly_overview" rows={data.trend} metrics={['present', 'absent']} lines />
        <Chart title="late_trend" rows={data.trend} metrics={['late']} lines />
        <Chart title="present_absent" rows={[{ name: t('today'), present: data.cards.present, absent: data.cards.absent }]} category="name" metrics={['present', 'absent']} />
        <Chart title="by_department" rows={data.departments} category="name" metrics={['total', 'present']} />
        <Chart title="by_branch" rows={data.branches} category="name" metrics={['total', 'present']} />
      </div>
      <section className="panel"><h2>{t('recent_attendance')}</h2><AttendanceTable rows={data.recent} admin /></section>
    </>}</QueryResult>
  </div>
}
