import { Eye } from 'lucide-react'
import ActionIcon from '../../components/common/ActionIcon'
import { useState } from 'react'
import OfficeScheduleEditor from './OfficeScheduleEditor'
import { can } from '../../components/layout/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { Button, DataTable, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly } from '../../utils/dateUtils'

export function Permissions() {
  const { t } = useTranslation()
  const query = useQuery('/admin/permissions')
  return <section className="stack"><h1>{t('permissions')}</h1><div className="panel"><QueryResult query={query}>
    <DataTable rows={query.data} paginate columns={[{ key: 'name', label: t('name') }]} />
  </QueryResult></div></section>
}

export function ActivityLogs() {
  const { t } = useTranslation()
  const [page, setPage] = useState(1)
  const [selected, select] = useState(null)
  const query = useQuery('/admin/activity-logs', { page })
  return <section className="stack"><h1>{t('activity')}</h1><div className="panel"><QueryResult query={query}>
    <DataTable rows={query.data?.data} columns={[
      { key: 'created_at', label: t('date'), render: row => dateOnly(row.created_at) },
      { key: 'user', label: t('employee'), render: row => row.user?.name },
      ...['action', 'subject_type', 'subject_id', 'ip_address'].map(key => ({ key, label: t(key) })),
      { key: 'details', label: t('actions'), render: row => <ActionIcon icon={Eye} label={t('details')} onClick={() => select(row)} /> },
    ]} /><Pagination data={query.data} onChange={setPage} />
  </QueryResult></div>{selected && <Modal title={t('details')} close={() => select(null)}>
    <h3>{t('old_values')}</h3><pre>{JSON.stringify(selected.old_values, null, 2)}</pre>
    <h3>{t('new_values')}</h3><pre>{JSON.stringify(selected.new_values, null, 2)}</pre>
  </Modal>}</section>
}

function GeneralSettings() {
  const { t } = useTranslation()
  const { refreshBranding } = useOutletContext()
  const query = useQuery('/admin/settings')
  const [busy, setBusy] = useState(false)
  async function submit(event) {
    event.preventDefault(); setBusy(true)
    const form = event.currentTarget
    const fields = Object.fromEntries(new FormData(form))
    try {
      await api.put('/admin/settings', { ...fields, allow_overtime: fields.allow_overtime === 'on' })
      await Promise.all([query.refresh(), refreshBranding({ background: true })]); toast.success(t('saved'))
    } catch (error) { toast.error(errorText(error)) } finally { setBusy(false) }
  }
  async function uploadLogo(event) {
    const input = event.currentTarget
    const logo = input.files?.[0]
    if (!logo) return
    const data = new FormData()
    data.append('logo', logo)
    setBusy(true)
    try {
      await api.post('/admin/settings/logo', data)
      await Promise.all([query.refresh({ background: true }), refreshBranding({ background: true })])
      toast.success(t('saved'))
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      input.value = ''
      setBusy(false)
    }
  }
  return <QueryResult query={query}>{query.data && <form className="panel stack" onSubmit={submit}>
    <div className="brand">
      <img src={query.data.company_logo || '/logo.png'} alt="" />
      <Field label={t('company_logo')} type="file" accept="image/png,image/jpeg,image/webp" disabled={busy} onChange={uploadLogo} />
    </div>
    <div className="form-grid">{['company_name', 'company_timezone'].map(key => <Field key={key} name={key} label={t(key)} required defaultValue={query.data[key] || ''} />)}
      {Object.entries({ default_language: ['en', 'km'], date_format: ['DD/MM/YYYY', 'YYYY-MM-DD'], time_format: ['12h', '24h'] }).map(([key, options]) => <Field key={key} label={t(key)}>
        <select name={key} defaultValue={query.data[key]}>{options.map(value => <option value={value} key={value}>{value}</option>)}</select></Field>)}
      <Field name="allow_overtime" label={t('allow_overtime')} type="checkbox" defaultChecked={query.data.allow_overtime === 'true'} /></div>
    <Button type="submit" disabled={busy}>{t('save')}</Button>
  </form>}</QueryResult>
}

export function Settings() {
  const { t } = useTranslation()
  const { user } = useAuth()
  return <section className="stack">
    <h1>{t('settings')}</h1>
    {can(user, 'office-schedule.manage') && <OfficeScheduleEditor />}
    {can(user, 'settings.manage') && <GeneralSettings />}
  </section>
}
