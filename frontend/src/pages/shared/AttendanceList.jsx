import { useState } from 'react'
import { Download, Eye } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useOutletContext, useParams } from 'react-router-dom'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import ActionIcon from '../../components/common/ActionIcon'
import ReferenceSelect from '../../components/common/ReferenceSelect'
import { Badge, Button, DataTable, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { can } from '../../components/layout/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly, duration, formatTime } from '../../utils/dateUtils'

export const statuses = ['present', 'absent', 'on_leave', 'holiday', 'day_off', 'incomplete']

export function AttendanceTable({ rows, admin, monthly, inspect }) {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext() || {}
  const showTime = (value, timezone) => formatTime(value, timezone, i18n.language, branding?.time_format !== '24h')
  const employee = [{ key: 'employee', label: t('employee'), render: row => row.employee?.user?.name }, { key: 'employee_code', label: t('employee_code'), render: row => row.employee?.employee_code },
    { key: 'department', label: t('department_id'), render: row => row.employee?.department?.name }]
  const columns = monthly ? [...employee, { key: 'position', label: t('position_id'), render: row => row.employee?.position?.name }, ...['scheduled_days', 'present_days', 'absent_days', 'leave_days', 'late_days', 'late_minutes', 'early_leave_minutes', 'working_minutes', 'overtime_minutes', 'missing_clock_out_days'].map(key => ({
    key, label: t(key), render: row => ['working_minutes', 'overtime_minutes'].includes(key) ? duration(row[key]) : row[key],
  }))] : [
    ...(admin ? employee : []),
    { key: 'attendance_date', label: t('date'), render: row => dateOnly(row.attendance_date, branding?.date_format) },
    { key: 'shift', label: t('schedule'), render: row => row.scheduled_start_at ? `${showTime(row.scheduled_start_at, row.timezone)} – ${showTime(row.scheduled_end_at, row.timezone)}` : '—' },
    ...['clock_in_at', 'clock_out_at'].map(key => ({ key, label: t(key.replace('_at', '')), render: row => showTime(row[key], row.timezone) })),
    { key: 'working_minutes', label: t('working_time'), render: row => duration(row.working_minutes) },
    { key: 'late_minutes', label: t('late_arrival'), render: row => duration(row.late_minutes) },
    { key: 'early_leave_minutes', label: t('early'), render: row => duration(row.early_leave_minutes, { showZeroHours: true }) },
    { key: 'overtime_minutes', label: t('overtime_minutes'), render: row => duration(row.overtime_minutes) },
    { key: 'status', label: t('status'), render: row => <Badge value={row.clock_in_at && !row.clock_out_at && row.status === 'present' ? 'currently_working' : row.status} /> },
    ...(rows?.some(row => row.network_verified !== undefined) ? [{ key: 'network_verified', label: t('networks'), render: row => row.network_verified ? t('verified') : '—' }] : []),
    ...(inspect ? [{ key: 'inspect', label: t('actions'), render: row => <ActionIcon icon={Eye} label={t('details')} onClick={() => inspect(row.id)} /> }] : []),
  ]
  return <DataTable columns={columns} rows={rows} />
}

const attendanceFilters = [
  { key: 'employee_id', resource: 'employees', optional: true },
  { key: 'department_id', resource: 'departments', optional: true },
  { key: 'position_id', resource: 'positions', optional: true },
  { key: 'branch_id', resource: 'branches', optional: true },
]

const reports = ['daily', 'weekly', 'monthly', 'employee', 'department', 'branch', 'late', 'absence', 'leave', 'missing-clock-out']

export default function AttendanceList({ admin = false, reporting = false }) {
  const { t } = useTranslation()
  const { user } = useAuth()
  const { employeeId } = useParams()
  const [page, setPage] = useState(1)
  const [filters, setFilters] = useState({})
  const [report, setReport] = useState('monthly')
  const [selection, select] = useState(null)
  const idField = ['employee', 'department', 'branch'].includes(report) ? `${report}_id` : null
  const path = reporting ? idField ? filters[idField] ? `/admin/reports/${report}/${filters[idField]}` : null : `/admin/reports/${report}` : admin ? '/admin/attendances' : '/attendance/history'
  const params = { ...filters, ...(employeeId && { employee_id: employeeId }), page }
  const query = useQuery(path, params)
  const selected = useQuery(selection ? `/admin/attendances/${selection}` : null)

  const filter = (key, value) => {
    setPage(1)
    setFilters(old => ({ ...old, [key]: value || undefined }))
  }

  async function download() {
    try {
      const response = await api.get('/admin/reports/export/excel', { params: { ...filters, report: idField ? 'monthly' : report }, responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const link = document.createElement('a')
      link.href = url; link.download = 'attendance.xlsx'; link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) { toast.error(errorText(error)) }
  }

  return <section className="stack"><div className="page-heading"><h1>{t(reporting ? 'reports' : admin ? 'attendance' : 'history')}</h1>
    {reporting && can(user, 'reports.export') && <Button onClick={download}><Download size={18} />{t('export_excel')}</Button>}</div>
    <div className="panel filter-grid">
      {reporting && <Field label={t('report_type')}><select value={report} onChange={event => { setPage(1); setReport(event.target.value) }}>{reports.map(item => <option key={item} value={item}>{t(item)}</option>)}</select></Field>}
      {['start_date', 'end_date'].map(key => <Field key={key} label={t(key)} type="date" onChange={event => filter(key, event.target.value)} />)}
      {!admin && <Field label={t('month')} type="month" onChange={event => filter('month', event.target.value)} />}
      <Field label={t('status')}><select onChange={event => filter('status', event.target.value)}><option value="">{t('all')}</option>{statuses.map(value => <option key={value} value={value}>{t(value)}</option>)}</select></Field>
      {admin && attendanceFilters.map(field => {
        const lockedEmployee = field.key === 'employee_id' && employeeId
        return <ReferenceSelect key={field.key} field={field} value={lockedEmployee || filters[field.key]}
          change={value => filter(field.key, value)} disabled={!!lockedEmployee} includeInactive />
      })}
      {admin && ['late', 'early', 'missing'].map(key => <Field key={key} label={t(key)} type="checkbox" onChange={event => filter(key, event.target.checked ? 1 : undefined)} />)}
    </div>
    <div className="panel"><QueryResult query={query}><AttendanceTable rows={query.data?.data} admin={admin} monthly={reporting && report === 'monthly'} inspect={admin && !reporting ? select : null} />
      <Pagination data={query.data} onChange={setPage} /></QueryResult></div>
    {selection && <Modal title={t('details')} close={() => select(null)}><QueryResult query={selected}>
      {selected.data && <AttendanceTable rows={[selected.data]} />}
      {selected.data?.events && <DataTable rows={selected.data.events} columns={['event_type', 'event_at', 'ip_address', 'matched_network_snapshot'].map(key => ({ key, label: t(key) }))} />}
    </QueryResult></Modal>}
  </section>
}
