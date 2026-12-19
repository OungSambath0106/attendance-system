import { useState } from 'react'
import { createPortal, flushSync } from 'react-dom'
import { Download, Eye, Printer } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useOutletContext, useParams, useSearchParams } from 'react-router-dom'
import toast from 'react-hot-toast'
import { api, errorText, read } from '../../api/axios'
import ActionIcon from '../../components/common/ActionIcon'
import ReferenceSelect from '../../components/common/ReferenceSelect'
import { Badge, Button, DataTable, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { can } from '../../components/layout/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly, duration, formatTime } from '../../utils/dateUtils'
import './attendanceReportPrint.css'

export const statuses = ['present', 'absent', 'on_leave', 'holiday', 'day_off', 'incomplete']
const clockOutFilters = ['normal', 'missing_clock_out', 'automatic', 'manual', 'historical_missing']
const clockOutLabels = { normal: 'normal_attendance', automatic: 'automatic_clock_out', manual: 'manual_clock_out', historical_missing: 'historical_missing_clock_out_days' }
const provisional = row => row.clock_out_method === 'automatic'
const statusOf = row => row.missing_clock_out ? 'missing_clock_out'
  : row.clock_in_at && !row.clock_out_at && row.status === 'present' ? 'currently_working' : row.status

function dateTime(value, row, language, branding, automatic = false) {
  if (!value) return '—'
  return new Intl.DateTimeFormat(language, {
    timeZone: automatic ? 'Asia/Phnom_Penh' : row.timezone || 'Asia/Phnom_Penh',
    dateStyle: 'medium', timeStyle: 'short', hour12: branding?.time_format !== '24h',
  }).format(new Date(value))
}

function AttendanceDetails({ row }) {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext() || {}
  const employee = row.employee
  const fields = {
    employee_code: employee?.employee_code, department_id: employee?.department?.name,
    position_id: employee?.position?.name, branch_id: row.branch?.name,
    attendance_date: dateOnly(row.attendance_date, branding?.date_format),
    clock_in: dateTime(row.clock_in_at, row, i18n.language, branding),
    clock_in_method: row.clock_in_method && t(row.clock_in_method),
    outside_attendance_count: row.outside_attendance_count,
    scheduled_clock_out: dateTime(row.scheduled_end_at, row, i18n.language, branding),
    clock_out: dateTime(row.clock_out_at, row, i18n.language, branding, row.clock_out_method === 'automatic'),
    ...(row.is_auto_clock_out && { automatic_clock_out: dateTime(row.auto_clock_out_at, row, i18n.language, branding, true) }),
    clock_out_method: row.clock_out_method && t(row.clock_out_method),
    status: <Badge value={statusOf(row)} />,
    reason: row.auto_clock_out_reason && t('auto_clock_out_reason'),
    [provisional(row) ? 'provisional_working_minutes' : 'working_minutes']: !provisional(row) || row.scheduled_end_at ? duration(row.working_minutes) : '—',
  }
  return <div className="stack">
    <div className="row-actions">
      {employee?.avatar && <img className="avatar" alt="" src={`/api/v1/employees/${employee.id}/avatar`} />}
      <h2>{employee?.user?.name}</h2>
    </div>
    <dl className="form-grid">{Object.entries(fields).map(([key, value]) => <div key={key}><dt>{t(key)}</dt><dd>{value ?? '—'}</dd></div>)}</dl>
    {row.events && <DataTable rows={row.events} paginate columns={['event_type', 'event_at', 'ip_address', 'matched_network_snapshot'].map(key => ({ key, label: t(key) }))} />}
  </div>
}

export function AttendanceDetailPage() {
  const { t } = useTranslation()
  const { id } = useParams()
  const query = useQuery(`/admin/attendances/${id}`)
  return <section className="panel stack"><h1>{t('details')}</h1><QueryResult query={query}>
    {query.data && <AttendanceDetails row={query.data} />}
  </QueryResult></section>
}

export function AttendanceTable({ rows, admin, monthly, inspect, showStatus = true }) {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext() || {}
  const showTime = (value, timezone) => formatTime(value, timezone, i18n.language, branding?.time_format !== '24h')
  const employee = [{ key: 'employee', label: t('employee'), render: row => row.employee?.user?.name }, { key: 'employee_code', label: t('employee_code'), render: row => row.employee?.employee_code },
    { key: 'department', label: t('department_id'), render: row => row.employee?.department?.name }]
  const columns = monthly ? [...employee, { key: 'position', label: t('position_id'), render: row => row.employee?.position?.name }, ...['scheduled_days', 'present_days', 'absent_days', 'leave_days', 'late_days', 'late_minutes', 'early_leave_minutes', 'working_minutes', 'provisional_working_minutes', 'overtime_minutes', 'missing_clock_out_days', 'historical_missing_clock_out_days', 'outside_attendance_count'].map(key => ({
    key, label: t(key), render: row => {
      if (['late_minutes', 'early_leave_minutes'].includes(key)) return duration(row[key], { alwaysShowHours: true })
      return ['working_minutes', 'provisional_working_minutes', 'overtime_minutes'].includes(key) ? duration(row[key]) : row[key]
    },
  }))] : [
    ...(admin ? employee : []),
    { key: 'attendance_date', label: t('attendance_date'), render: row => dateOnly(row.attendance_date, branding?.date_format) },
    { key: 'shift', label: t('schedule'), render: row => row.scheduled_start_at ? `${showTime(row.scheduled_start_at, row.timezone)} – ${showTime(row.scheduled_end_at, row.timezone)}` : '—' },
    { key: 'clock_in_at', label: t('clock_in'), render: row => showTime(row.clock_in_at, row.timezone) },
    { key: 'clock_in_method', label: t('clock_in_method'), render: row => row.clock_in_method ? t(row.clock_in_method) : '—' },
    { key: 'clock_out_at', label: t('clock_out'), render: row => {
      const time = dateTime(row.clock_out_at, row, i18n.language, branding, row.clock_out_method === 'automatic')
      return !admin && provisional(row) ? t('employee_auto_clock_out', { time }) : time
    } },
    { key: 'clock_out_method', label: t('clock_out_method'), render: row => row.clock_out_method ? t(row.clock_out_method) : '—' },
    { key: 'working_minutes', label: t('working_time'), render: row => provisional(row)
      ? row.scheduled_end_at ? t('provisional_duration', { duration: duration(row.working_minutes) }) : '—'
      : duration(row.working_minutes) },
    { key: 'late_minutes', label: t('late_arrival'), render: row => duration(row.late_minutes) },
    { key: 'early_leave_minutes', label: t('early'), render: row => provisional(row) ? t('unverified') : duration(row.early_leave_minutes, { showZeroHours: true }) },
    { key: 'overtime_minutes', label: t('overtime_minutes'), render: row => duration(row.overtime_minutes) },
    { key: 'status', label: t('status'), render: row => <Badge value={statusOf(row)} /> },
    { key: 'outside_attendance_count', label: t('outside_attendance_count'), render: row => row.outside_attendance_count ?? 0 },
    ...(rows?.some(row => row.network_verified !== undefined) ? [{ key: 'network_verified', label: t('networks'), render: row => row.network_verified ? t('verified') : '—' }] : []),
    ...(inspect ? [{ key: 'inspect', label: t('actions'), render: row => <ActionIcon icon={Eye} label={t('details')} onClick={() => inspect(row.id)} /> }] : []),
  ]
  return <DataTable columns={showStatus ? columns : columns.filter(column => column.key !== 'status')} rows={rows} />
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
  const { branding } = useOutletContext() || {}
  const { user } = useAuth()
  const { employeeId } = useParams()
  const [searchParams] = useSearchParams()
  const clockOutOptions = admin && !reporting ? clockOutFilters.filter(value => value !== 'historical_missing') : clockOutFilters
  const [page, setPage] = useState(1)
  const [filters, setFilters] = useState(() => Object.fromEntries(['start_date', 'end_date', 'clock_out_filter']
    .filter(key => searchParams.has(key) && (key !== 'clock_out_filter' || clockOutOptions.includes(searchParams.get(key))))
    .map(key => [key, searchParams.get(key)])))
  const [report, setReport] = useState('monthly')
  const [selection, select] = useState(null)
  const [printing, setPrinting] = useState(false)
  const [printReport, setPrintReport] = useState(null)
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
      const response = await api.get('/admin/reports/export/excel', { params: { ...filters, report }, responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const link = document.createElement('a')
      link.href = url; link.download = 'attendance.xlsx'; link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) { toast.error(errorText(error)) }
  }

  async function exportPdf() {
    setPrinting(true)
    try {
      const first = await read(path, { ...params, page: 1 })
      const rows = [...first.data.data]
      for (let nextPage = 2; nextPage <= first.data.last_page; nextPage++) {
        const result = await read(path, { ...params, page: nextPage })
        rows.push(...result.data.data)
      }
      flushSync(() => setPrintReport({ rows, report, period: first.period }))
      await document.fonts.ready
      window.print()
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      setPrintReport(null)
      setPrinting(false)
    }
  }

  return <section className="stack"><div className="page-heading"><h1>{t(reporting ? 'reports' : admin ? 'attendance' : 'history')}</h1>
    {!admin && can(user, 'outside_attendance.view_own') && <Link to="/employee/outside-attendances">{t('outside_attendance')}</Link>}
    {reporting && can(user, 'reports.export') && <div className="report-export-actions">
      <Button variant="plain" onClick={exportPdf} disabled={!path || query.loading || !!query.error || printing}>
        <Printer size={18} />{t(printing ? 'loading' : 'export_pdf')}
      </Button>
      <Button onClick={download} disabled={!path}><Download size={18} />{t('export_excel')}</Button>
    </div>}</div>
    <div className="panel filter-grid">
      {reporting && <Field label={t('report_type')}><select value={report} onChange={event => { setPage(1); setReport(event.target.value) }}>{reports.map(item => <option key={item} value={item}>{t(item)}</option>)}</select></Field>}
      {['start_date', 'end_date'].map(key => <Field key={key} label={t(key)} type="date" value={filters[key] || ''} onChange={event => filter(key, event.target.value)} />)}
      {!admin && <Field label={t('month')} type="month" onChange={event => filter('month', event.target.value)} />}
      <Field label={t('status')}><select onChange={event => filter('status', event.target.value)}><option value="">{t('all')}</option>{statuses.map(value => <option key={value} value={value}>{t(value)}</option>)}</select></Field>
      {admin && attendanceFilters.map(field => {
        const lockedEmployee = field.key === 'employee_id' && employeeId
        return <ReferenceSelect key={field.key} field={field} value={lockedEmployee || filters[field.key]}
          change={value => filter(field.key, value)} disabled={!!lockedEmployee} includeInactive />
      })}
      <Field label={t('clock_out_filter')}><select value={filters.clock_out_filter || ''} onChange={event => filter('clock_out_filter', event.target.value)}>
        <option value="">{t('all_attendance')}</option>{clockOutOptions.map(value => <option key={value} value={value}>{t(clockOutLabels[value] || value)}</option>)}
      </select></Field>
      <Field label={t('clock_in_method')}><select value={filters.clock_in_method || ''} onChange={event => filter('clock_in_method', event.target.value)}>
        <option value="">{t('all_clock_in_methods')}</option>{['office', 'outside'].map(value => <option key={value} value={value}>{t(value)}</option>)}
      </select></Field>
      {admin && ['late', 'early'].map(key => <Field key={key} label={t(key)} type="checkbox" onChange={event => filter(key, event.target.checked ? 1 : undefined)} />)}
    </div>
    <div className="panel"><QueryResult query={query}><AttendanceTable rows={query.data?.data} admin={admin} monthly={reporting && report === 'monthly'} inspect={admin && !reporting ? select : null} />
      <Pagination data={query.data} onChange={setPage} /></QueryResult></div>
    {printReport && createPortal(<article className="attendance-report-print">
      <header>
        {branding?.company_name && <p>{branding.company_name}</p>}
        <h1>{t('reports')} · {t(printReport.report)}</h1>
        {printReport.period?.length === 2 && <p>{printReport.period.map(date => dateOnly(date, branding?.date_format)).join(' – ')}</p>}
      </header>
      <AttendanceTable rows={printReport.rows} admin={admin} monthly={printReport.report === 'monthly'} showStatus={false} />
    </article>, document.body)}
    {selection && <Modal title={t('details')} close={() => select(null)}><QueryResult query={selected}>
      {selected.data && <AttendanceDetails row={selected.data} />}
    </QueryResult></Modal>}
  </section>
}
