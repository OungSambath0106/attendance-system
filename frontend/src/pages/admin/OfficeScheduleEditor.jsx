import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { Button, Field, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'

const timeFields = ['start_time', 'end_time', 'break_start', 'break_end']
const toleranceFields = ['grace_minutes', 'early_leave_grace_minutes']

export default function OfficeScheduleEditor() {
  const { t } = useTranslation()
  const path = '/admin/settings/office-schedule'
  const query = useQuery(path)
  const [draft, setDraft] = useState(null)
  const [busy, setBusy] = useState(false)
  const days = draft ?? query.data ?? []

  function update(day, key, value) {
    setDraft(days.map(row => row.day_of_week === day.day_of_week ? { ...row, [key]: value } : row))
  }

  async function save(event) {
    event.preventDefault()
    setBusy(true)
    try {
      const payload = days.map(day => Object.fromEntries([
        'day_of_week', 'is_working_day', ...timeFields, ...toleranceFields,
      ].map(key => [key, day[key] === '' ? null : day[key]])))
      const response = await api.put(path, { days: payload })
      setDraft(response.data.data)
      toast.success(t('saved'))
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return <form className="panel stack" onSubmit={save}>
    <h2>{t('standard_office_schedule')}</h2>
    <QueryResult query={query}>
      {days.map(day => <fieldset key={day.day_of_week} disabled={busy}>
        <legend>{t(`weekday_${day.day_of_week}`)}</legend>
        <div className="form-grid">
          <Field label={t('is_working_day')} type="checkbox" checked={day.is_working_day}
            onChange={event => update(day, 'is_working_day', event.target.checked)} />
          {day.is_working_day && <>
            {timeFields.map(key => <Field key={key} label={t(key)} type="time" value={day[key] ?? ''}
              required={key === 'start_time' || key === 'end_time'} onChange={event => update(day, key, event.target.value)} />)}
            {toleranceFields.map(key => <Field key={key} label={t(key)} type="number" min="0" max="180" required
              value={day[key]} onChange={event => update(day, key, event.target.value)} />)}
          </>}
        </div>
      </fieldset>)}
      <Button type="submit" disabled={busy || days.length !== 7}>{t('save')}</Button>
    </QueryResult>
  </form>
}
