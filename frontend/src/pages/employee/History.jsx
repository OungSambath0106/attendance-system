import { useState } from 'react'
import { SlidersHorizontal } from 'lucide-react'
import { Link, useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Button, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { AttendanceActivity, AttendanceSummary } from './attendanceViews'

const statuses = ['present', 'absent', 'on_leave', 'holiday', 'day_off', 'incomplete']
const filters = {
  status: statuses,
  clock_in_method: ['office', 'outside'],
  clock_out_filter: ['normal', 'missing_clock_out', 'automatic', 'manual', 'historical_missing'],
}
const filterLabels = { normal: 'normal_attendance', automatic: 'automatic_clock_out', manual: 'manual_clock_out', historical_missing: 'historical_missing_clock_out_days' }

export default function History() {
  const { t } = useTranslation()
  const { branding } = useOutletContext()
  const timezone = branding?.company_timezone || 'Asia/Phnom_Penh'
  const [page, setPage] = useState(1)
  const [values, setValues] = useState({})
  const [draft, setDraft] = useState(null)
  const currentMonth = new Intl.DateTimeFormat('sv-SE', { year: 'numeric', month: '2-digit', timeZone: timezone }).format(new Date())
  const history = useQuery('/attendance/history', { ...values, page })
  const summaryMonth = values.month || values.start_date?.slice(0, 7) || values.end_date?.slice(0, 7) || currentMonth
  const summary = useQuery('/attendance/summary', { ...values, month: summaryMonth })
  return <section className="stack">
    <div className="page-heading"><div><h1>{t('history')}</h1><p>{t('ref_history_hint')}</p></div><Button variant="plain" onClick={() => setDraft(values)}><SlidersHorizontal size={16} />{t('ref_filter')}</Button></div>
    {draft && <Modal title={t('ref_filter')} close={() => setDraft(null)}><form className="stack" onSubmit={event => {
      event.preventDefault(); setValues(draft); setPage(1); setDraft(null)
    }}>
    <div className="filter-grid">
      {Object.entries(filters).map(([key, options]) => <Field label={t(key)} key={key}>
        <select value={draft[key] || ''} onChange={event => { setDraft({ ...draft, [key]: event.target.value || undefined }) }}>
          <option value="">{t('all')}</option>{options.map(value => <option key={value} value={value}>{t(key === 'clock_out_filter' ? filterLabels[value] || value : value)}</option>)}
        </select>
      </Field>)}
      <Field label={t('month')} type="month" value={draft.month || ''} onChange={event => setDraft({ ...draft, month: event.target.value || undefined })} />
      {['start_date', 'end_date'].map(key => <Field key={key} label={t(key)} type="date" value={draft[key] || ''} onChange={event => {
        setDraft({ ...draft, [key]: event.target.value || undefined })
      }} />)}
    </div>
    <div className="modal-actions"><Button variant="plain" onClick={() => setDraft({})}>{t('ref_reset')}</Button><Button type="submit">{t('ref_apply')}</Button></div>
    </form></Modal>}
    <section className="panel stack"><h2>{t('monthly_summary')}</h2>
      <QueryResult query={summary}><AttendanceSummary rows={summary.data} /></QueryResult>
    </section>
    <section className="stack">
      <div className="page-heading"><h2>{t('recent_attendance')}</h2><Link to="/employee/holidays">{t('holidays')}</Link></div>
      <QueryResult query={history}>
        <AttendanceActivity rows={history.data?.data} />
        <Pagination data={history.data} onChange={setPage} />
      </QueryResult>
    </section>
  </section>
}
