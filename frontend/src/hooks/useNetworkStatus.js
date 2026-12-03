import { useEffect } from 'react'
import { useQuery } from './useQuery'

export function useNetworkStatus() {
  const network = useQuery('/attendance/network-status')
  const { refresh } = network
  useEffect(() => {
    window.addEventListener('focus', refresh)
    window.addEventListener('online', refresh)
    return () => {
      window.removeEventListener('focus', refresh)
      window.removeEventListener('online', refresh)
    }
  }, [refresh])
  return network
}

