import { useEffect, useState } from 'react'
import { CalendarClock, Image, KeyRound, LogOut, Pencil, Plus, Shield, ToggleLeft, ToggleRight, Trash2 } from 'lucide-react'
import ActionIcon from '../../components/common/ActionIcon'
import ReferenceSelect from '../../components/common/ReferenceSelect'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { Badge, Button, DataTable, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { can } from '../../components/layout/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly } from '../../utils/dateUtils'
import { definitions, protectedRoles } from './catalogDefinitions'

function Editor({ module, item, close, saved }) {
  const { t } = useTranslation()
  const definition = definitions[module]
  const [values, setValues] = useState(() => Object.fromEntries(definition.fields.map(field => [
    field.key, item?.[field.key] ?? item?.user?.[field.key] ?? field.default ?? field.options?.[0] ?? (field.type === 'checkbox' ? false : ''),
  ])))
  const [permissions, setPermissions] = useState(() => item?.permissions?.map(record => record.name) || [])
  const [confirmed, setConfirmed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState()
  const permissionList = useQuery(module === 'roles' ? '/admin/permissions' : null)
  function change(key, value) {
    setValues(state => ({ ...state, ...(module === 'employees' && key === 'department_id' ? { position_id: null } : {}), [key]: value }))
  }
  async function submit(event) {
    event.preventDefault(); setBusy(true); setFailure(null)
    const payload = Object.fromEntries(Object.entries(values).filter(([key]) => !item || key !== 'password').map(([key, value]) => [key, value === '' ? null : value]))
    if (module === 'allowed-networks' && !item) payload.confirmed = confirmed
    if (module === 'roles') payload.permissions = permissions
    try {
      if (item) await api.put(`/admin/${module}/${item.id}`, payload)
      else await api.post(`/admin/${module}`, payload)
      toast.success(t('saved')); saved()
    } catch (error) { setFailure(errorText(error)) } finally { setBusy(false) }
  }
  return <Modal title={t(item ? 'edit' : 'create')} close={close}><form className="stack" onSubmit={submit}>
    <div className="form-grid">{definition.fields.filter(field => !item || !field.createOnly).map(field => {
      const value = values[field.key]
      const modify = newValue => change(field.key, newValue)
      if (field.resource) return <ReferenceSelect key={field.key} field={field} value={value} change={modify} department={values.department_id} />
      if (field.options) return <Field key={field.key} label={t(field.key)}><select value={value} onChange={event => modify(event.target.value)}>
        {field.options.map(option => <option value={option} key={option}>{t(option)}</option>)}</select></Field>
      if (field.type === 'textarea') return <Field key={field.key} label={t(field.key)}><textarea value={value} onChange={event => modify(event.target.value)} /></Field>
      if (field.type === 'checkbox') return <Field key={field.key} label={t(field.key)} type="checkbox" checked={value} onChange={event => modify(event.target.checked)} />
      return <Field key={field.key} label={t(field.key)} type={field.type || 'text'} min={field.min} step={field.step} minLength={field.minLength}
        required={!field.optional} value={value} onChange={event => modify(event.target.value)} />
    })}</div>
    {module === 'roles' && <QueryResult query={permissionList}><div className="form-grid">{permissionList.data?.map(row => <Field key={row.id} label={row.name} type="checkbox"
      checked={permissions.includes(row.name)} onChange={event => setPermissions(current => event.target.checked ? [...current, row.name] : current.filter(name => name !== row.name))} />)}</div></QueryResult>}
    {module === 'allowed-networks' && !item && <Field label={t('confirm_network')} type="checkbox" required checked={confirmed} onChange={event => setConfirmed(event.target.checked)} />}
    {failure && <p className="error" role="alert">{failure}</p>}
    <div className="modal-actions"><Button variant="plain" onClick={close}>{t('cancel')}</Button><Button type="submit" disabled={busy}>{t('save')}</Button></div>
  </form></Modal>
}

export default function Catalog({ module }) {
  const { t } = useTranslation()
  const { user } = useAuth()
  const { title, fields } = definitions[module]
  const [input, setInput] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [filter, setFilter] = useState({})
  const [editor, setEditor] = useState(null)
  const [action, setAction] = useState(null)
  const [extra, setExtra] = useState({})
  const [busy, setBusy] = useState(false)
  const query = useQuery(`/admin/${module}`, { search, page, ...filter })
  const roleOptions = useQuery(action?.kind === 'roles' ? '/admin/options/roles' : null, { id: action?.row.user_id })
  const networks = module === 'allowed-networks'
  const outsidePurposes = module === 'outside-purposes'
  const statusPermission = networks ? 'networks.change_status' : outsidePurposes ? 'outside_purposes.change_status' : null
  const allowCreate = networks ? can(user, 'networks.create') : !outsidePurposes || can(user, 'outside_purposes.create')
  const allowUpdate = networks ? can(user, 'networks.update') : !outsidePurposes || can(user, 'outside_purposes.update')
  useEffect(() => {
    const timer = setTimeout(() => { setPage(1); setSearch(input) }, 280)
    return () => clearTimeout(timer)
  }, [input])
  const attributes = fields.filter(field => !field.createOnly).map(({ key }) => ({
    key, label: t(key), render: (row) => {
      const value = row[key] ?? row.user?.[key]
      if (key === 'status' || typeof value === 'boolean') return <Badge value={typeof value === 'boolean' ? value ? 'active' : 'inactive' : value} />
      if (key.endsWith('_date')) return dateOnly(value)
      return row[key.replace('_id', '')]?.name || t(String(value ?? '—'), { defaultValue: String(value ?? '—') })
    },
  }))

  async function approveAction(event) {
    event.preventDefault(); setBusy(true)
    try {
      const { row, kind } = action
      if (kind === 'status') await api.patch(`/admin/${module}/${row.id}/status`, { is_active: !row.is_active })
      if (kind === 'reset') await api.post(`/admin/employees/${row.id}/reset-password`, extra)
      if (kind === 'revoke_sessions') await api.delete(`/admin/employees/${row.id}/sessions`)
      if (kind === 'roles') await api.put(`/admin/users/${row.user_id}/roles`, { roles: extra.roles || roleOptions.data?.assigned })
      if (kind === 'delete_holiday') await api.delete(`/admin/holidays/${row.id}`)
      if (kind === 'avatar') {
        const form = new FormData()
        form.append('avatar', extra.avatar)
        await api.post(`/admin/employees/${row.id}/avatar`, form)
      }
      setAction(null)
      if (kind === 'delete_holiday' && page > 1 && query.data?.data?.length === 1) setPage(page - 1)
      else query.refresh()
      toast.success(t(kind === 'delete_holiday' ? 'holiday_deleted' : 'saved'))
    } catch (error) { toast.error(errorText(error)) } finally { setBusy(false) }
  }
  const openAction = (kind, row) => { setExtra({}); setAction({ kind, row }) }
  return <section className="stack"><div className="page-heading"><h1>{t(title || module)}</h1>
    {module === 'holidays' && <Link to="/admin/holidays/calendar">{t('calendar')}</Link>}
    {allowCreate && <Button onClick={() => setEditor({})}><Plus size={18} />{t('create')}</Button>}</div>
    <div className="panel stack">
      <div className="filter-grid">
        {module !== 'roles' && <Field label={t('search')} type="search" value={input} onChange={event => setInput(event.target.value)} />}
        {networks && <>
          <ReferenceSelect field={{ key: 'branch_id', resource: 'branches', optional: true }}
            value={filter.branch_id} includeInactive change={branchId => { setPage(1); setFilter(old => ({ ...old, branch_id: branchId || undefined })) }} />
          <Field label={t('status')}><select onChange={event => { setPage(1); setFilter(old => ({ ...old, is_active: event.target.value || undefined })) }}>
          <option value="">{t('all')}</option><option value="1">{t('active')}</option><option value="0">{t('inactive')}</option></select></Field></>
        }
        {module === 'holidays' && <Field label={t('year')} type="number" min="1900" max="2100" onChange={event => { setPage(1); setFilter({ year: event.target.value || undefined }) }} />}
      </div>
      {networks && query.request_ip && <p className="muted">{t('server_request_ip')} <strong>{query.request_ip}</strong></p>}
      <QueryResult query={query}><DataTable rows={query.data?.data} columns={[
        ...(module === 'employees' ? [{ key: 'avatar', label: t('avatar'), render: row => row.avatar ? <img className="avatar" alt="" src={`/api/v1/employees/${row.id}/avatar`} /> : <span className="avatar">{row.user?.name?.[0]}</span> }] : []),
        ...attributes,
        ...(networks ? [{ key: 'active', label: t('status'), render: row => <Badge value={row.is_active ? 'active' : 'inactive'} /> }, { key: 'created_by', label: t('created_by'), render: row => row.created_by?.name }, { key: 'created_at', label: t('date'), render: row => dateOnly(row.created_at) }] : []),
        ...(outsidePurposes ? [{ key: 'active', label: t('status'), render: row => <Badge value={row.is_active ? 'active' : 'inactive'} /> }] : []),
        ...(module === 'roles' ? [{ key: 'permissions', label: t('permissions'), render: row => row.permissions?.length || 0 }] : []),
        { key: 'actions', label: t('actions'), render: row => <div className="row-actions">
          {allowUpdate && !(module === 'roles' && protectedRoles.includes(row.name)) && <ActionIcon icon={Pencil} label={t('edit')} onClick={() => setEditor({ item: row })} />}
          {module === 'holidays' && <ActionIcon icon={Trash2} label={t('delete_holiday')} onClick={() => openAction('delete_holiday', row)} />}
          {statusPermission && can(user, statusPermission) && <ActionIcon icon={row.is_active ? ToggleLeft : ToggleRight} label={t(row.is_active ? 'deactivate' : 'activate')} onClick={() => openAction('status', row)} />}
          {module === 'employees' && <><ActionIcon icon={KeyRound} label={t('reset_password')} onClick={() => openAction('reset', row)} />
            <ActionIcon icon={Image} label={t('avatar')} onClick={() => openAction('avatar', row)} />
            {can(user, 'attendances.view') && <ActionIcon icon={CalendarClock} label={t('history')} to={`/admin/attendances/employee/${row.id}`} />}
            {user.roles.includes('super_admin') && user.id !== row.user_id && <>
              <ActionIcon icon={Shield} label={t('roles')} onClick={() => openAction('roles', row)} />
              <ActionIcon icon={LogOut} label={t('revoke_sessions')} onClick={() => openAction('revoke_sessions', row)} />
            </>}</>}
        </div> },
      ]} /><Pagination data={query.data} onChange={setPage} /></QueryResult>
    </div>
    {editor && <Editor module={module} item={editor.item} close={() => setEditor(null)} saved={() => { setEditor(null); query.refresh() }} />}
    {action && <Modal title={t(action.kind === 'status' ? action.row.is_active ? 'deactivate' : 'activate' : action.kind === 'reset' ? 'reset_password' : action.kind)} close={() => setAction(null)}>
      <form className="stack" onSubmit={approveAction}>
        {action.kind === 'reset' && ['password', 'password_confirmation'].map(key => <Field key={key} label={t(key)} type="password" autoComplete="new-password" minLength={8} required onChange={event => setExtra(old => ({ ...old, [key]: event.target.value }))} />)}
        {action.kind === 'avatar' && <Field label={t('avatar')} type="file" accept="image/jpeg,image/png,image/webp" required onChange={event => setExtra({ avatar: event.target.files[0] })} />}
        {action.kind === 'roles' && <QueryResult query={roleOptions}>{roleOptions.data?.options?.map(role => <Field key={role.id} label={role.name} type="checkbox"
          checked={(extra.roles || roleOptions.data.assigned).includes(role.name)} onChange={event => setExtra(old => ({
            roles: event.target.checked ? [...old.roles || roleOptions.data.assigned, role.name] : (old.roles || roleOptions.data.assigned).filter(name => name !== role.name),
          }))} />)}</QueryResult>}
        {action.kind === 'status' && <p>{action.row.name} · {action.row.ip_address}</p>}
        {action.kind === 'delete_holiday' && <p>{t('confirm_delete_holiday', { name: action.row.name })}</p>}
        {action.kind === 'revoke_sessions' && <p>{t('confirm_revoke_sessions', { name: action.row.user?.name })}</p>}
        <div className="modal-actions">
          {['delete_holiday', 'revoke_sessions'].includes(action.kind) && <Button variant="plain" disabled={busy} onClick={() => setAction(null)}>{t('cancel')}</Button>}
          <Button type="submit" disabled={busy || action.kind === 'roles' && roleOptions.loading}>{t('confirm')}</Button>
        </div>
      </form>
    </Modal>}
  </section>
}
