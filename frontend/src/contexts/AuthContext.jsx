import { createContext, useEffect, useState } from 'react'
import { api, csrf, read } from '../api/axios'

export const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(undefined)
  useEffect(() => {
    let active = true
    read('/auth/me').then(result => { if (active) setUser(result.data) }).catch(() => { if (active) setUser(null) })
    const expire = () => setUser(null)
    window.addEventListener('session-expired', expire)
    return () => { active = false; window.removeEventListener('session-expired', expire) }
  }, [])

  async function login(credentials) {
    await csrf()
    const response = await api.post('/auth/login', credentials)
    setUser(response.data.data)
  }

  async function logout() {
    await api.post('/auth/logout')
    setUser(null)
  }

  async function password(values) {
    const response = await api.put('/auth/change-password', values)
    setUser(response.data.data)
  }

  return <AuthContext.Provider value={{ user, login, logout, password }}>{children}</AuthContext.Provider>
}

