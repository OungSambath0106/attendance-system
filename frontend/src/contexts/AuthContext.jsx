import { createContext, useCallback, useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { api, csrf } from '../api/axios'
import { Button } from '../components/common/UI'

export const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(undefined)
  const [restoreFailed, setRestoreFailed] = useState(false)
  const restoration = useRef(null)
  const { t } = useTranslation()

  const updateUser = useCallback(nextUser => {
    restoration.current?.abort()
    setRestoreFailed(false)
    setUser(nextUser)
  }, [])

  const restore = useCallback(async () => {
    restoration.current?.abort()
    const controller = new AbortController()
    restoration.current = controller
    setRestoreFailed(false)
    try {
      const response = await api.get('/auth/me', { signal: controller.signal })
      if (!controller.signal.aborted) setUser(response.data.data)
    } catch (error) {
      if (controller.signal.aborted) return
      if (error.response?.status === 401) setUser(null)
      else setRestoreFailed(true)
    }
  }, [])

  useEffect(() => {
    void restore()
    const expire = () => updateUser(null)
    const onPageShow = event => { if (event.persisted) void restore() }
    window.addEventListener('session-expired', expire)
    window.addEventListener('session-check', restore)
    window.addEventListener('online', restore)
    window.addEventListener('pageshow', onPageShow)
    return () => {
      restoration.current?.abort()
      window.removeEventListener('session-expired', expire)
      window.removeEventListener('session-check', restore)
      window.removeEventListener('online', restore)
      window.removeEventListener('pageshow', onPageShow)
    }
  }, [restore, updateUser])

  async function login(credentials) {
    await csrf()
    const response = await api.post('/auth/login', credentials)
    updateUser(response.data.data)
  }

  async function logout() {
    await api.post('/auth/logout')
    updateUser(null)
  }

  async function password(values) {
    await api.put('/auth/change-password', values)
    updateUser(null)
  }

  if (user === undefined && restoreFailed) return <main className="feedback">
    <p role="alert">{t('session_restore_failed')}</p>
    <Button onClick={restore}>{t('retry')}</Button>
  </main>

  return <AuthContext.Provider value={{ user, login, logout, password }}>{children}</AuthContext.Provider>
}

