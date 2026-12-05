import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Download, Eye, Image, MapPin } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { useAuth } from '../../hooks/useAuth'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly } from '../../utils/dateUtils'
import { outsideDateTime, purposeName } from '../../components/attendance/OutsideAttendanceForm'
import ActionIcon from '../../components/common/ActionIcon'
import ReferenceSelect from '../../components/common/ReferenceSelect'
import { Badge, Button, DataTable, EmptyState, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { can } from '../../components/layout/navigation'

const pathFor = admin => `${admin ? '/admin' : ''}/outside-attendances`
const photoFor = (row, admin) => `/api/v1${pathFor(admin)}/${row.id}/photo`
const coordinates = row => `${row.latitude},${row.longitude}`
const mapsFor = row => `https://www.google.com/maps?q=${coordinates(row)}`

function EmployeePhoto({ employee }) {
  return employee.avatar
    ? <img className="avatar" alt="" src={`/api/v1/employees/${employee.id}/avatar`} />
    : <span className="avatar" aria-hidden="true">{employee.name?.slice(0, 1)}</span>
}

function Evidence({ row, admin, enlarged = false }) {
  const { t } = useTranslation()
  return <img className={enlarged ? 'outside-preview outside-evidence-image' : 'outside-thumbnail'}
    src={photoFor(row, admin)} alt={t('outside_evidence')} loading="lazy" />
}

export function OutsideAttendanceDetail({ admin = false }) {
  const { t, i18n } = useTranslation()
  const { id } = useParams()
  const query = useQuery(`${pathFor(admin)}/${id}`)
  const [enlarged, setEnlarged] = useState(false)
  const row = query.data
  async function copyLocation() {
    try {
      await navigator.clipboard.writeText(coordinates(row))
      toast.success(t('outside_copied'))
    } catch { toast.error(t('outside_copy_error')) }
  }
  return <section className="panel stack">
    <div className="section-heading"><h1>{t('outside_attendance')}</h1>
      <Link to={`${admin ? '/admin' : '/employee'}/outside-attendances`}>{t('history')}</Link></div>
    <QueryResult query={query}>{row && <>
      <div className="row-actions"><EmployeePhoto employee={row.employee} /><h2>{row.employee.name}</h2></div>
      <dl className="form-grid">
        {Object.entries({
          employee_code: row.employee.employee_code, department_id: row.employee.department,
          position_id: row.employee.position, branch_id: row.employee.branch,
          attendance_date: dateOnly(row.attendance_date), outside_submitted_at: outsideDateTime(row.submitted_at, i18n.language),
          outside_work_purpose: purposeName(row.purpose, i18n.language), outside_submission_type: t(row.submission_type),
          latitude: row.latitude, longitude: row.longitude, accuracy_meters: `${row.accuracy_meters} m`, remarks: row.remarks,
        }).map(([key, value]) => <div key={key}><dt>{t(key)}</dt><dd className="outside-remarks">{value || '—'}</dd></div>)}
      </dl>
      <button className="outside-evidence-button" type="button" aria-label={t('outside_view_photo')} onClick={() => setEnlarged(true)}>
        <Evidence row={row} admin={admin} enlarged />
      </button>
      <div className="row-actions">
        <Button variant="plain" onClick={copyLocation}>{t('outside_copy_location')}</Button>
        {admin && <a className="button button-plain" href={mapsFor(row)} target="_blank" rel="noopener noreferrer">
          <MapPin size={18} />{t('outside_google_maps')}
        </a>}
      </div>
      {enlarged && <Modal title={t('outside_evidence')} close={() => setEnlarged(false)}><Evidence row={row} admin={admin} enlarged /></Modal>}
    </>}</QueryResult>
  </section>
}

export default function OutsideAttendance({ admin = false }) {
  const { t, i18n } = useTranslation()
  const { user } = useAuth()
  const [filters, setFilters] = useState({})
  const [page, setPage] = useState(1)
  const [photo, setPhoto] = useState(null)
  const [exporting, setExporting] = useState(false)
  const path = pathFor(admin)
  const query = useQuery(path, { ...filters, page })
  const totals = useQuery(admin ? `${path}/summary` : null)
  const purposes = useQuery(admin ? `${path}/purposes` : null)
  const detail = row => `${admin ? '/admin' : '/employee'}/outside-attendances/${row.id}`
  function change(key, value) {
    setPage(1)
    setFilters(previous => ({ ...previous, [key]: value || undefined }))
  }
  async function download() {
    setExporting(true)
    try {
      const response = await api.get(`${path}/export/excel`, { params: filters, responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = 'outside-attendance.xlsx'
      anchor.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (error) { toast.error(errorText(error)) }
    finally { setExporting(false) }
  }
  const columns = [
    ...(admin ? [
      { key: 'avatar', label: t('avatar'), render: row => <EmployeePhoto employee={row.employee} /> },
      ...['employee_code', 'name', 'department', 'branch'].map(key => ({
        key, label: t(key === 'department' || key === 'branch' ? `${key}_id` : key), render: row => row.employee[key],
      })),
    ] : []),
    { key: 'attendance_date', label: t('attendance_date'), render: row => dateOnly(row.attendance_date) },
    { key: 'submitted_at', label: t('outside_submitted_at'), render: row => outsideDateTime(row.submitted_at, i18n.language) },
    { key: 'purpose', label: t('outside_work_purpose'), render: row => purposeName(row.purpose, i18n.language) },
    { key: 'submission_type', label: t('outside_submission_type'), render: row => <Badge value={row.submission_type} /> },
    { key: 'photo', label: t('outside_evidence'), render: row => <button type="button" className="outside-evidence-button"
      aria-label={t('outside_view_photo')} onClick={() => setPhoto(row)}><Evidence row={row} admin={admin} /></button> },
    { key: 'location', label: t('current_location'), render: coordinates },
    ...(!admin ? [{ key: 'remarks', label: t('remarks') }] : []),
    { key: 'actions', label: t('actions'), render: row => <div className="row-actions">
      <ActionIcon icon={Eye} label={t('view_details')} to={detail(row)} />
      <ActionIcon icon={Image} label={t('outside_view_photo')} onClick={() => setPhoto(row)} />
      {admin && <a className="button button-plain" href={mapsFor(row)} target="_blank" rel="noopener noreferrer" aria-label={t('view_location')}>
        <MapPin size={18} />
      </a>}
    </div> },
  ]
  return <section className="stack">
    <div className="page-heading"><h1>{t('outside_attendance')}</h1>
      {!admin && can(user, 'outside_attendance.submit') && <Link className="button button-primary" to="/employee?outside=1"><MapPin size={18} />{t('go_outside')}</Link>}
      {admin && can(user, 'outside_attendance.export') && <Button disabled={exporting} onClick={download}>
        <Download size={18} />{t(exporting ? 'loading' : 'export_excel')}
      </Button>}
    </div>
    {admin && <QueryResult query={totals}><div className="stats-grid">
      {Object.entries(totals.data || {}).filter(([key, value]) => key !== 'outside_visits_today' || value > 0)
        .map(([key, value]) => <div key={key} className="panel stack"><h2>{t(key)}</h2><strong>{value}</strong></div>)}
    </div></QueryResult>}
    <div className="panel stack">
      <div className="filter-grid">
        {admin && <Field label={t('search')} type="search" value={filters.search || ''} onChange={event => change('search', event.target.value)} />}
        {['start_date', 'end_date'].map(key => <Field key={key} label={t(key)} type="date" value={filters[key] || ''}
          onChange={event => change(key, event.target.value)} />)}
        {admin && [['employee_id', 'employees'], ['department_id', 'departments'], ['branch_id', 'branches']].map(([key, resource]) =>
          <ReferenceSelect key={key} field={{ key, resource, optional: true }} value={filters[key]} change={value => change(key, value)} includeInactive />)}
        {admin && <Field label={t('outside_work_purpose')}><select value={filters.outside_purpose_id || ''} onChange={event => change('outside_purpose_id', event.target.value)}>
          <option value="">{t('all')}</option>
          {purposes.data?.map(row => <option key={row.id} value={row.id}>{purposeName(row, i18n.language)}</option>)}
        </select></Field>}
        <Field label={t('outside_sort')}><select value={filters.sort || 'newest'} onChange={event => change('sort', event.target.value)}>
          <option value="newest">{t('outside_newest')}</option><option value="oldest">{t('outside_oldest')}</option>
        </select></Field>
      </div>
      <QueryResult query={query}>{admin ? <DataTable rows={query.data?.data} columns={columns} />
        : query.data?.data?.length ? <div className="emp-grid">
          {query.data.data.map(row => <article className="panel stack" key={row.id}>
            <div className="emp-inline"><button type="button" className="outside-evidence-button" aria-label={t('outside_view_photo')} onClick={() => setPhoto(row)}><Evidence row={row} /></button>
              <div><h2>{purposeName(row.purpose, i18n.language)}</h2><p className="muted">{dateOnly(row.attendance_date)}</p></div></div>
            <div><Badge value={row.submission_type} /></div>
            <dl className="stack"><div><dt>{t('outside_submitted_at')}</dt><dd>{outsideDateTime(row.submitted_at, i18n.language)}</dd></div>
              <div><dt>{t('current_location')}</dt><dd className="outside-remarks">{coordinates(row)} · {row.accuracy_meters} m</dd></div>
              {row.remarks && <div><dt>{t('remarks')}</dt><dd className="outside-remarks">{row.remarks}</dd></div>}
            </dl><Link className="button button-plain" to={detail(row)}>{t('view_details')}</Link>
          </article>)}
        </div> : <EmptyState />}
        <Pagination data={query.data} onChange={setPage} /></QueryResult>
    </div>
    {photo && <Modal title={t('outside_evidence')} close={() => setPhoto(null)}><Evidence row={photo} admin={admin} enlarged /></Modal>}
  </section>
}
