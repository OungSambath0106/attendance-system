import { useCallback, useEffect, useRef, useState } from 'react'
import { read } from '../api/axios'

export function useQuery(path, params = {}) {
  const [state, setState] = useState({ loading: true })
  const sequence = useRef(0)
  const serialized = JSON.stringify(params)
  const refresh = useCallback(async ({ background = false } = {}) => {
    const request = ++sequence.current
    if (!path) {
      setState({ loading: false })
      return
    }
    if (!background) setState({ loading: true })
    try {
      const result = await read(path, JSON.parse(serialized))
      if (sequence.current === request) setState({ ...result, loading: false })
    } catch (error) {
      if (sequence.current === request) setState({ error, loading: false })
    }
  }, [path, serialized])

  useEffect(() => {
    refresh()
    return () => { sequence.current++ }
  }, [refresh])
  return { ...state, refresh }
}

