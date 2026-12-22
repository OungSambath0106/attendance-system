import { useState } from 'react'
import { ArrowLeft, ChevronLeft, ChevronRight } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation, useNavigate, useOutletContext } from 'react-router-dom'
import { Button, EmptyState, Field, Modal, QueryResult } from '../../components/common/UI'
import { useQuery } from '../../hooks/useQuery'
import { dateOnly } from '../../utils/dateUtils'

const shortHolidayNames = {
  'International New Year': 'New Year',
  'Victory over Genocide Day': 'Victory Day',
  'International Women’s Day': 'Women’s Day',
  'International Labour Day': 'Labour Day',
  'International Labour Day and Visak Bochea': 'Labour / Visak',
  'Royal Ploughing Ceremony': 'Royal Ploughing',
  'King Norodom Sihamoni’s Birthday': 'King’s Birthday',
  'Queen Mother’s Birthday': 'Queen’s Birthday',
  'Commemoration of King Father Norodom Sihanouk': 'King Father Day',
  'King Norodom Sihamoni’s Coronation Day': 'Coronation Day',
  'National Independence Day': 'Independence Day',
  'Peace Day in Cambodia': 'Peace Day',
}

export default function HolidayCalendar({ admin = false }) {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const { branding } = useOutletContext()
  const [selectedHoliday, setSelectedHoliday] = useState(null)
  const formatter = new Intl.DateTimeFormat('en', {
    year: 'numeric', month: '2-digit', day: '2-digit', timeZone: branding?.company_timezone || 'Asia/Phnom_Penh',
  })
  const parts = Object.fromEntries(formatter.formatToParts().map(({ type, value }) => [type, value]))
  const currentMonth = `${parts.year}-${parts.month}`
  const [month, setMonth] = useState(currentMonth)
  const holidays = useQuery(admin ? '/admin/holidays/calendar' : '/my-holidays/calendar', { month })
  const [year, number] = month.split('-').map(Number)
  const offset = (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 6) % 7
  const last = new Date(Date.UTC(year, number, 0)).getUTCDate()
  const shortDay = new Intl.DateTimeFormat(i18n.language, { weekday: 'short', timeZone: 'UTC' })
  function changeMonth(step) {
    setMonth(new Date(Date.UTC(year, number - 1 + step, 1)).toISOString().slice(0, 7))
  }
  return <section className="stack">
    <div className="page-heading"><div className="page-heading-title">
      {!admin && pathname.startsWith('/employee/') && <button className="emp-page-back" type="button" aria-label={t('profile')} onClick={() => navigate(-1)}><ArrowLeft size={19} /></button>}
      <h1>{t('holidays')}</h1>
    </div>{admin && <Link to="/admin/holidays">{t('holiday_list')}</Link>}</div>
    <div className="panel stack">
      <div className="holiday-month-controls">
        <Field label={t('month')} type="month" value={month} onChange={event => event.target.value && setMonth(event.target.value)} />
        <div className="holiday-month-buttons">
          <Button variant="plain" onClick={() => changeMonth(-1)}><ChevronLeft size={16} />{t('previous_month')}</Button>
          <Button variant="plain" onClick={() => changeMonth(1)}>{t('next_month')}<ChevronRight size={16} /></Button>
        </div>
      </div>
      <QueryResult query={holidays}>
        <div className="holiday-calendar">
          {Array.from({ length: 7 }, (_, day) => <strong key={day}>{shortDay.format(Date.UTC(2026, 10, 30 + day))}</strong>)}
          {Array.from({ length: offset + last }, (_, index) => {
            const day = index - offset + 1
            const sunday = day > 0 && index % 7 === 6
            const today = month === currentMonth && day === Number(parts.day)
            const records = holidays.data?.filter(record => record.holiday_date === `${month}-${String(day).padStart(2, '0')}`)
            const className = day < 1 ? 'calendar-blank' : [
              'calendar-day', (sunday || records?.length) && 'calendar-day-holiday', today && 'calendar-day-today',
            ].filter(Boolean).join(' ')
            return <div className={className} aria-current={today ? 'date' : undefined} key={index}>
              {day > 0 && <span aria-label={sunday ? `${day}, ${t('day_off')}` : undefined} title={sunday ? t('day_off') : undefined}>{day}</span>}
              {records?.map(record => <Button variant="plain" className="calendar-holiday" key={record.id}
                aria-label={record.name} onClick={() => setSelectedHoliday(record)}>
                <span>{record.is_cambodia_public ? shortHolidayNames[record.name] || record.name : record.name}</span>
              </Button>)}
            </div>
          })}
        </div>
      </QueryResult>
    </div>
    {!admin && <section className="panel stack"><h2>{t('emp_upcoming_holidays')}</h2>
      <QueryResult query={holidays}>
        {(holidays.data || []).filter(row => row.holiday_date >= `${currentMonth}-${parts.day}`).length
          ? <div className="emp-grid">{holidays.data.filter(row => row.holiday_date >= `${currentMonth}-${parts.day}`).map(row =>
            <button className="panel emp-activity" key={row.id} type="button" aria-label={`${t('details')} · ${row.name}`} onClick={() => setSelectedHoliday(row)}>
              <strong>{row.name}</strong><span>{dateOnly(row.holiday_date, branding?.date_format)} · {row.branch?.name || t(row.type)}</span>
            </button>)}</div> : <EmptyState />}
      </QueryResult>
    </section>}
    {selectedHoliday && <Modal title={selectedHoliday.name} close={() => setSelectedHoliday(null)}>
      <dl className="stack">
        <div><dt>{t('holiday_date')}</dt><dd>{dateOnly(selectedHoliday.holiday_date, branding?.date_format)}</dd></div>
        <div><dt>{t('type')}</dt><dd>{t(selectedHoliday.type)}</dd></div>
        {selectedHoliday.branch && <div><dt>{t('branch_id')}</dt><dd>{selectedHoliday.branch.name}</dd></div>}
        {selectedHoliday.description && <div><dt>{t('description')}</dt><dd>{selectedHoliday.description}</dd></div>}
      </dl>
    </Modal>}
  </section>
}
