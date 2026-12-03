import { useEffect, useState } from 'react'
import { useQuery } from './useQuery'

const storageKey = 'attendance.branding'

function readSavedBranding() {
  try {
    return JSON.parse(localStorage.getItem(storageKey)) ?? undefined
  } catch {
    return undefined
  }
}

export function useBranding() {
  const [saved, setSaved] = useState(readSavedBranding)
  const query = useQuery('/branding')

  useEffect(() => {
    if (!query.data) return

    setSaved(query.data)
    try {
      localStorage.setItem(storageKey, JSON.stringify(query.data))
    } catch {
      // Keep the branding in memory if browser storage is unavailable.
    }
  }, [query.data])

  const data = query.data ?? saved
  return { ...query, data, loading: !data && query.loading }
}
