import { useRef, useState } from 'react'

export function useOutsideLocation(limits) {
  const [location, setLocation] = useState(null)
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)
  const pending = useRef(null)

  function capture() {
    if (pending.current) return pending.current
    setLocation(null)
    setError(null)
    if (!window.isSecureContext || !navigator.geolocation) {
      setError(window.isSecureContext ? 'outside_gps_unsupported' : 'outside_secure_context')
      return Promise.resolve(null)
    }
    setLoading(true)
    pending.current = new Promise(resolve => {
      navigator.geolocation.getCurrentPosition(({ coords, timestamp }) => {
        const { latitude, longitude, accuracy } = coords
        if (![latitude, longitude, accuracy, timestamp].every(Number.isFinite) ||
            Math.abs(latitude) > 90 || Math.abs(longitude) > 180 || accuracy < 0) {
          setError('outside_gps_unavailable')
          resolve(null)
        } else if (accuracy > limits.max_accuracy_meters) {
          setError('outside_gps_accuracy')
          resolve(null)
        } else {
          const value = { latitude, longitude, accuracy_meters: accuracy, location_captured_at: new Date(timestamp).toISOString() }
          setLocation(value)
          resolve(value)
        }
      }, failure => {
        setError({ 1: 'outside_gps_denied', 2: 'outside_gps_unavailable', 3: 'outside_gps_timeout' }[failure.code] || 'outside_gps_unavailable')
        resolve(null)
      }, { enableHighAccuracy: true, maximumAge: 0, timeout: limits.location_timeout_seconds * 1000 })
    }).finally(() => {
      setLoading(false)
      pending.current = null
    })
    return pending.current
  }

  function fresh() {
    const maxAge = Math.max(0, limits.max_location_age_seconds - 5) * 1000
    return location && Date.now() - Date.parse(location.location_captured_at) < maxAge
      ? Promise.resolve(location) : capture()
  }

  return { location, capture, fresh, loading, error }
}
