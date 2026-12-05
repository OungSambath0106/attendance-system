import { useEffect } from 'react'
import { useQuery } from './useQuery'

export function useNetworkStatus(checkWhileWaitingToClockIn) {
  const network = useQuery('/attendance/network-status')
  const { refresh } = network
  useEffect(() => {
    const check = () => refresh()
    window.addEventListener('focus', check)
    window.addEventListener('online', check)
    return () => {
      window.removeEventListener('focus', check)
      window.removeEventListener('online', check)
    }
  }, [refresh])
  useEffect(() => {
    if (!checkWhileWaitingToClockIn) return
    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible') refresh({ background: true })
    }, 15_000)
    return () => window.clearInterval(timer)
  }, [checkWhileWaitingToClockIn, refresh])
  return network
}

