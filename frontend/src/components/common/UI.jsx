import { useEffect, useRef, useState } from 'react'
import { AlertCircle, Inbox, LoaderCircle, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { errorText } from '../../api/axios'

export function Button({ variant = 'primary', className = '', ...props }) {
  return <button className={`button button-${variant} ${className}`} type="button" {...props} />
}

export function Field({ label, children, ...props }) {
  const dateField = ['date', 'datetime-local', 'month', 'time', 'week'].includes(props.type)
  const control = children || <input {...props} />
  return <label className="field"><span>{label}</span>
    {dateField ? <span className="date-control">{control}</span> : control}
  </label>
}

export function LoadingSpinner() {
  const { t } = useTranslation()
  return <div className="feedback" role="status"><LoaderCircle className="animate-spin" size={20} />{t('loading')}</div>
}

export function EmptyState() {
  const { t } = useTranslation()
  return <div className="feedback"><Inbox size={20} />{t('empty')}</div>
}

export function ErrorState({ error, retry }) {
  const { t } = useTranslation()
  return <div className="feedback error" role="alert"><AlertCircle size={20} />{errorText(error)}{retry && <Button variant="plain" onClick={retry}>{t('retry')}</Button>}</div>
}

export function Modal({ title, close, children }) {
  const dialog = useRef(null)
  useEffect(() => { dialog.current.showModal() }, [])
  return <dialog ref={dialog} aria-label={title} onCancel={close}>
    <header className="modal-heading"><h2>{title}</h2><Button variant="plain" onClick={close} aria-label="Close"><X size={19} /></Button></header>
    {children}
  </dialog>
}

export function DataTable({ columns, rows, paginate = false }) {
  const [page, setPage] = useState(1)
  if (!rows?.length) return <EmptyState />
  const lastPage = Math.ceil(rows.length / 10)
  const currentPage = Math.min(page, lastPage)
  const visibleRows = paginate ? rows.slice((currentPage - 1) * 10, currentPage * 10) : rows
  return <><div className="table-scroll"><table><thead><tr>{columns.map(column => <th key={column.key} scope="col">{column.label}</th>)}</tr></thead>
    <tbody>{visibleRows.map((row, index) => <tr key={row.id ?? row.employee_id ?? index}>{columns.map(column => <td key={column.key}>{column.render ? column.render(row) : String(row[column.key] ?? '—')}</td>)}</tr>)}</tbody></table></div>
    {paginate && <Pagination data={{ current_page: currentPage, last_page: lastPage }} onChange={setPage} />}
  </>
}

export function Pagination({ data, onChange }) {
  const { t } = useTranslation()
  if (!data || data.last_page <= 1) return null
  return <div className="pagination"><Button variant="plain" disabled={data.current_page <= 1} onClick={() => onChange(data.current_page - 1)}>{t('previous')}</Button>
    <span>{data.current_page} / {data.last_page}</span><Button variant="plain" disabled={data.current_page >= data.last_page} onClick={() => onChange(data.current_page + 1)}>{t('next')}</Button></div>
}

export function Badge({ value }) {
  const { t } = useTranslation()
  return <span className={`badge badge-${value}`}>{t(value, { defaultValue: value?.replaceAll('_', ' ') || '—' })}</span>
}

export function QueryResult({ query, children }) {
  if (query.loading) return <LoadingSpinner />
  if (query.error) return <ErrorState error={query.error} retry={query.refresh} />
  return children
}
