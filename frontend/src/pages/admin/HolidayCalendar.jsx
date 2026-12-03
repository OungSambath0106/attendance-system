import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useOutletContext } from 'react-router-dom'
import { Field, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'

export default function HolidayCalendar() {
  const { t, i18n } = useTranslation()
  const { branding } = useOutletContext()
  const [month, setMonth] = useState(() => {
    const formatter = new Intl.DateTimeFormat('en', { year: 'numeric', month: '2-digit', timeZone: branding?.company_timezone || 'Asia/Phnom_Penh' })
    const parts = Object.fromEntries(formatter.formatToParts().map(({ type, value }) => [type, value]))
    return `${parts.year}-${parts.month}`
  })
  const holidays = useQuery('/admin/holidays/calendar', { month })
  const [year, number] = month.split('-').map(Number)
  const offset = (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 6) % 7
  const last = new Date(Date.UTC(year, number, 0)).getUTCDate()
  const shortDay = new Intl.DateTimeFormat(i18n.language, { weekday: 'short', timeZone: 'UTC' })
  return <section className="stack">
    <div className="page-heading"><h1>{t('holidays')}</h1><Link to="/admin/holidays">{t('holiday_list')}</Link></div>
    <div className="panel stack">
      <Field label={t('month')} type="month" value={month} onChange={event => event.target.value && setMonth(event.target.value)} />
      <QueryResult query={holidays}>
        <div className="holiday-calendar">
          {Array.from({ length: 7 }, (_, day) => <strong key={day}>{shortDay.format(Date.UTC(2026, 10, 30 + day))}</strong>)}
          {Array.from({ length: offset + last }, (_, index) => {
            const day = index - offset + 1
            const records = holidays.data?.filter(record => record.holiday_date === `${month}-${String(day).padStart(2, '0')}`)
            return <div className={day < 1 ? 'calendar-blank' : 'calendar-day'} key={index}>
              {day > 0 && <span>{day}</span>}
              {records?.map(record => <div className="calendar-holiday" key={record.id}><strong>{record.name}</strong>{record.branch && <small>{record.branch.name}</small>}</div>)}
            </div>
          })}
        </div>
      </QueryResult>
    </div>
  </section>
}
