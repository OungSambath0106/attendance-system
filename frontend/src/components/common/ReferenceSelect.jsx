import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { errorText } from '../../api/axios'
import { useQuery } from '../../hooks/useQuery'
import SearchableSelect from './SearchableSelect'

export default function ReferenceSelect({ field, value, change, department, includeInactive = false, disabled = false }) {
  const { t } = useTranslation()
  const [term, setTerm] = useState('')
  const [search, setSearch] = useState('')
  const [selected, setSelected] = useState(null)
  useEffect(() => {
    const timer = setTimeout(() => setSearch(term), 250)
    return () => clearTimeout(timer)
  }, [term])
  const path = `/admin/options/${field.resource}`
  const choices = useQuery(disabled ? null : path, { search, department_id: field.resource === 'positions' ? department : undefined,
    include_inactive: includeInactive ? 1 : undefined })
  const existing = useQuery(value ? path : null, { id: value })
  const options = new Map([...choices.data || [], ...existing.data || [], ...selected ? [selected] : []].map(item => [Number(item.id), item.name]))
  const results = (choices.data || []).map(item => ({ id: Number(item.id), name: item.name }))
  if (field.optional && !term) results.unshift({ id: null, name: t('all') })
  return <div>
    <SearchableSelect disabled={disabled} label={t(field.key)} placeholder={t(field.optional ? 'all' : 'select_option')}
      searchLabel={t('search_options', { name: t(field.key) })} value={options.get(Number(value))}
      options={results} term={term} onSearch={setTerm} emptyText={t(choices.loading ? 'loading' : 'empty')}
      onChange={id => {
        setSelected(id ? { id, name: options.get(id) } : null)
        change(id)
      }} />
    {choices.error && <small className="error">{errorText(choices.error)}</small>}
  </div>
}
