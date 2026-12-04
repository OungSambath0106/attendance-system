export function formatTime(value, timezone = 'Asia/Phnom_Penh', language = 'en', hour12 = true) {
  if (!value) return '—'
  return new Intl.DateTimeFormat(language, { timeZone: timezone, hour: 'numeric', minute: '2-digit', hour12 }).format(new Date(value))
}

export function dateOnly(value, format = 'DD/MM/YYYY') {
  if (!value) return '—'
  const date = value.slice(0, 10)
  return format === 'YYYY-MM-DD' ? date : date.split('-').reverse().join('/')
}

export function duration(value, { showZeroHours = false, alwaysShowHours = false } = {}) {
  const minutes = Number(value || 0)
  if (minutes === 0 && showZeroHours) return '0h 0m'
  if (minutes < 60 && !alwaysShowHours) return `${minutes}m`
  return `${Math.floor(minutes / 60)}h ${minutes % 60}m`
}
