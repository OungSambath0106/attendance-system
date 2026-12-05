import { useEffect, useState } from 'react'
import { useOutletContext, useSearchParams } from 'react-router-dom'
import { CalendarDays, Check, Eye, Paperclip, Plus, SlidersHorizontal, X } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText, read } from '../../api/axios'
import ActionIcon from '../../components/common/ActionIcon'
import { Badge, Button, DataTable, EmptyState, Field, Modal, Pagination, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly } from '../../utils/dateUtils'

function RequestForm({ path, saved, close }) {
  const { t } = useTranslation()
  const types = useQuery('/leave-types')
  const { register, watch, handleSubmit, setError, formState: { isSubmitting, errors } } = useForm({
    defaultValues: { start_portion: 'full_day', end_portion: 'full_day' },
  })
  const [startDate, endDate] = watch(['start_date', 'end_date'])
  const multiDay = Boolean(startDate && endDate && endDate > startDate)
  const portionOptions = ['full_day', 'morning', 'afternoon'].map(value => <option key={value} value={value}>{t(value)}</option>)
  return <Modal title={t('leave')} close={close}>
    <form className="stack" onSubmit={handleSubmit(async values => {
      try {
        const form = new FormData()
        const portions = multiDay ? values : { ...values, end_portion: values.start_portion }
        Object.entries(portions).forEach(([key, value]) => { if (key !== 'attachment') form.append(key, value) })
        if (values.attachment?.[0]) form.append('attachment', values.attachment[0])
        await api.post(path, form)
        toast.success(t('saved')); saved()
      } catch (error) { setError('root', { message: errorText(error) }) }
    })}>
      <div className="form-grid">
        <Field label={t('leave_type_id')}><select required {...register('leave_type_id')}><option value="">{t('select_option')}</option>{types.data?.map(type => <option key={type.id} value={type.id}>{type.name}</option>)}</select></Field>
        {['start_date', 'end_date'].map(key => <Field key={key} label={t(key)} type="date" required {...register(key)} />)}
        <Field label={t(multiDay ? 'start_portion' : 'day_portion_single')}>
          <select {...register('start_portion')}>{portionOptions}</select>
        </Field>
        {multiDay && <Field label={t('end_portion')}>
          <select {...register('end_portion')}>{portionOptions}</select>
        </Field>}
        <Field label={t('attachment')} type="file" accept="application/pdf,image/jpeg,image/png" {...register('attachment')} />
      </div>
      <Field label={t('reason')}><textarea required maxLength={4000} {...register('reason')} /></Field>
      {errors.root && <p className="error" role="alert">{errors.root.message}</p>}
      <Button type="submit" disabled={isSubmitting}>{t('submit')}</Button>
    </form>
  </Modal>
}

function LeaveDetails({ id, close, cancel }) {
  const { t, i18n } = useTranslation()
  const detail = useQuery(`/leave-requests/${id}`)
  const row = detail.data
  const dateTime = value => value ? new Intl.DateTimeFormat(i18n.language, {
    dateStyle: 'medium', timeStyle: 'short',
  }).format(new Date(value)) : '—'

  return <Modal title={t('leave_details')} close={close}><QueryResult query={detail}>
    {row && <div className="stack">
      <dl className="details">
        <div><dt>{t('employee')}</dt><dd>{row.employee_name}</dd></div>
        <div><dt>{t('leave_type_id')}</dt><dd>{row.leave_type_name}</dd></div>
        <div><dt>{t('start_date')}</dt><dd>{dateOnly(row.start_date)} · {t(row.start_portion)}</dd></div>
        <div><dt>{t('end_date')}</dt><dd>{dateOnly(row.end_date)} · {t(row.end_portion)}</dd></div>
        <div><dt>{t('total_days')}</dt><dd>{row.total_days}</dd></div>
        <div><dt>{t('status')}</dt><dd><Badge value={row.status} /></dd></div>
        <div><dt>{t('submitted_at')}</dt><dd>{dateTime(row.created_at)}</dd></div>
        {row.reviewed_at && <div><dt>{t('reviewed_at')}</dt><dd>{dateTime(row.reviewed_at)}</dd></div>}
        {row.reviewer_name && <div><dt>{t('reviewed_by')}</dt><dd>{row.reviewer_name}</dd></div>}
      </dl>
      <div><h3>{t('reason')}</h3><p className="request-detail-text">{row.reason}</p></div>
      {row.review_note && <div><h3>{t('review_note')}</h3><p className="request-detail-text">{row.review_note}</p></div>}
      {row.date_cancellations?.length > 0 && <div className="stack"><h3>{t('cancelled_leave_dates')}</h3>
        <ul>{row.date_cancellations.map(entry => <li key={entry.leave_date}>
          <strong>{dateOnly(entry.leave_date)}</strong>{entry.cancelled_by && ` · ${entry.cancelled_by}`}
          <p className="request-detail-text">{entry.reason}</p>
        </li>)}</ul>
      </div>}
      {cancel && row.status === 'pending' && <Button variant="plain" onClick={() => cancel(row)}>{t('cancel')}</Button>}
      {row.has_attachment && <a href={`/api/v1/leave-requests/${row.id}/attachment`}>{t('attachment')}</a>}
    </div>}
  </QueryResult></Modal>
}

function LeaveTotals({ revision }) {
  const { t } = useTranslation()
  const { branding } = useOutletContext() || {}
  const [counts, setCounts] = useState(null)
  const timezone = branding?.company_timezone || 'Asia/Phnom_Penh'
  useEffect(() => {
    let active = true
    const format = new Intl.DateTimeFormat('sv-SE', { timeZone: timezone, year: 'numeric', month: '2-digit' })
    const month = format.format(new Date())
    async function load() {
      const result = { total: 0, approved: 0, pending: 0, rejected: 0, cancelled: 0 }
      for (let page = 1; active; page++) {
        const { data } = await read('/leave-requests', { page })
        for (const row of data.data) {
          if (!row.created_at || format.format(new Date(row.created_at)) !== month) continue
          result.total++
          if (Object.hasOwn(result, row.status)) result[row.status]++
        }
        if (page >= data.last_page) break
      }
      if (active) setCounts(result)
    }
    load().catch(() => { if (active) setCounts(null) })
    return () => { active = false }
  }, [revision, timezone])
  return <section className="emp-leave-summary"><h2>{t('ref_leave_month')}</h2><strong>{counts?.total ?? '—'}</strong>
    <div className="emp-leave-counts">{['approved', 'pending'].map(key => <div key={key}><small>{t(key)}</small><strong>{counts?.[key] ?? '—'}</strong></div>)}</div>
    <details><summary>{t('details')}</summary><div className="emp-leave-counts">
      {['rejected', 'cancelled'].map(key => <div key={key}><small>{t(key)}</small><strong>{counts?.[key] ?? '—'}</strong></div>)}
    </div></details>
  </section>
}

export default function Requests({ admin = false }) {
  const { t } = useTranslation()
  const path = `${admin ? '/admin' : ''}/leave-requests`
  const [params, setParams] = useSearchParams()
  const requestId = params.get('request')
  function selectRequest(id) {
    const next = new URLSearchParams(params)
    if (id) next.set('request', id)
    else next.delete('request')
    setParams(next, { replace: !id })
  }
  const [page, setPage] = useState(1)
  const [filterOpen, setFilterOpen] = useState(false)
  const [status, setStatus] = useState('')
  const [create, setCreate] = useState(false)
  const [review, setReview] = useState(null)
  const [note, setNote] = useState('')
  const [leaveDates, setLeaveDates] = useState([])
  const [busy, setBusy] = useState(false)
  const [revision, setRevision] = useState(0)
  const query = useQuery(path, { page, status: status || undefined })
  const edit = (row, action) => {
    setNote('')
    setLeaveDates([])
    setReview({ row, action })
  }
  const cancellingApproved = review?.action === 'cancel-approved-date'
  const dates = useQuery(cancellingApproved ? `${path}/${review.row.id}/cancellation-dates` : null)
  const canCancelDates = leaveDates.length > 0 &&
    leaveDates.every(date => dates.data?.some(entry => entry.leave_date === date && entry.can_cancel))

  async function transition(event) {
    event.preventDefault()
    if (busy || (cancellingApproved && !canCancelDates)) return
    setBusy(true)
    try {
      await api.post(`${path}/${review.row.id}/${review.action}`, cancellingApproved
        ? { leave_dates: leaveDates, reason: note.trim() } : { review_note: note || null })
      setReview(null); query.refresh()
      if (!admin) setRevision(value => value + 1)
      toast.success(t(cancellingApproved
        ? leaveDates.length === 1 ? 'leave_approved_date_cancelled' : 'leave_approved_dates_cancelled'
        : 'saved'))
    } catch (error) { toast.error(errorText(error)) } finally { setBusy(false) }
  }

  const statusField = <Field label={t('status')}><select value={status} onChange={event => { setPage(1); setStatus(event.target.value) }}>
    <option value="">{t('all')}</option>{['pending', 'approved', 'rejected', 'cancelled'].map(value => <option value={value} key={value}>{t(value)}</option>)}</select></Field>
  return <section className="stack"><div className="page-heading"><div><h1>{t(admin ? 'leave_requests' : 'ref_leave')}</h1>
    {!admin && <p>{t('ref_leave_hint')}</p>}</div></div>
    {!admin && <>
      <LeaveTotals revision={revision} />
      <Button onClick={() => setCreate(true)}><Plus size={18} />{t('emp_request_leave')}</Button>
      <div className="page-heading"><h2>{t('ref_recent_requests')}</h2><Button variant="plain" onClick={() => setFilterOpen(true)}><SlidersHorizontal size={16} />{t('ref_filter')}</Button></div>
      {filterOpen && <Modal title={t('ref_filter')} close={() => setFilterOpen(false)}>{statusField}</Modal>}
    </>}
    <div className={admin ? 'panel stack' : 'stack'}>{admin && <div className="filter-grid">{statusField}</div>}
      <QueryResult query={query}>{admin ? <DataTable rows={query.data?.data} columns={[
        ...(admin ? [{ key: 'employee', label: t('employee'), render: row => row.employee?.user?.name }] : []),
          { key: 'leave_type', label: t('leave_type_id'), render: row => row.leave_type?.name },
          { key: 'range', label: t('date'), render: row => `${dateOnly(row.start_date)} – ${dateOnly(row.end_date)}` },
          { key: 'total_days', label: t('total_days') },
          { key: 'portions', label: t('day_portion'), render: row => `${t(row.start_portion)} / ${t(row.end_portion)}` },
        { key: 'reason', label: t('reason') }, { key: 'review_note', label: t('review_note') },
        { key: 'status', label: t('status'), render: row => <Badge value={row.status} /> },
        { key: 'actions', label: t('actions'), render: row => <div className="row-actions">
          <ActionIcon icon={Eye} label={t('details')} onClick={() => selectRequest(row.id)} />
          {row.has_attachment && <ActionIcon icon={Paperclip} label={t('attachment')} href={`/api/v1/leave-requests/${row.id}/attachment`} />}
          {row.status === 'pending' && (admin ? ['approve', 'reject'] : ['cancel']).map(action => <ActionIcon key={action} icon={action === 'approve' ? Check : X} label={t(action)} onClick={() => edit(row, action)} />)}
          {admin && row.status === 'approved' && <ActionIcon icon={X} label={t('cancel_approved_leave')} onClick={() => edit(row, 'cancel-approved-date')} />}
        </div> },
      ]} /> : query.data?.data?.length ? <div className="emp-grid">{query.data.data.map(row => <button className="panel emp-leave-card" key={row.id} type="button" onClick={() => selectRequest(row.id)}>
        <span className="emp-tile-icon"><CalendarDays size={16} /></span>
        <span><strong>{row.leave_type?.name}</strong><small>{dateOnly(row.start_date)} – {dateOnly(row.end_date)} · {row.total_days}</small></span>
        <Badge value={row.status} />
      </button>)}</div> : <EmptyState />}<Pagination data={query.data} onChange={setPage} /></QueryResult>
    </div>
    {requestId && /^\d+$/.test(requestId) && <LeaveDetails key={requestId} id={requestId} close={() => selectRequest(null)} cancel={!admin ? row => { selectRequest(null); edit(row, 'cancel') } : undefined} />}
    {create && <RequestForm path={path} close={() => setCreate(false)} saved={() => { setCreate(false); query.refresh(); setRevision(value => value + 1) }} />}
    {review && <Modal title={t(cancellingApproved ? 'cancel_approved_leave' : review.action)} close={() => setReview(null)}><form className="stack" onSubmit={transition}>
      <p>{review.row.reason}</p>
      {cancellingApproved && <QueryResult query={dates}><fieldset className="stack">
        <legend>{t('leave_date_to_cancel')}</legend>
        {!dates.data?.some(entry => entry.can_cancel) && <p>{t('leave_no_cancellable_dates')}</p>}
        {dates.data?.map(entry => <label className="leave-date-option" key={entry.leave_date}>
          <input type="checkbox" name="leave_dates" value={entry.leave_date} checked={leaveDates.includes(entry.leave_date)}
            disabled={!entry.can_cancel || busy} onChange={event => {
              const { checked } = event.target
              setLeaveDates(selected => checked ? [...selected, entry.leave_date] : selected.filter(date => date !== entry.leave_date))
            }} />
          <span>{dateOnly(entry.leave_date)} : {t(entry.portion)}{entry.cancelled && ` (${t('cancelled')})`}</span>
        </label>)}
      </fieldset></QueryResult>}
      {admin && <Field label={t(cancellingApproved ? 'leave_cancellation_reason' : 'review_note')}>
        <textarea required={cancellingApproved} maxLength={4000} value={note} onChange={event => setNote(event.target.value)} />
      </Field>}
      <Button type="submit" disabled={busy || (cancellingApproved && !canCancelDates)}>{t('confirm')}</Button>
    </form></Modal>}
  </section>
}
