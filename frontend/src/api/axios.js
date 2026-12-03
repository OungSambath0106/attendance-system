import axios from 'axios'

export const api = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

api.interceptors.request.use(config => {
  config.headers['Accept-Language'] = localStorage.getItem('language') || 'en'
  return config
})

api.interceptors.response.use(response => response, error => {
  if ([401, 419].includes(error.response?.status) && !error.config?.url?.includes('/auth/login')) {
    window.dispatchEvent(new Event('session-expired'))
  }
  return Promise.reject(error)
})

export const read = async (path, params) => (await api.get(path, { params })).data
export const errorText = error => Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || error.message
export const csrf = () => api.get('/sanctum/csrf-cookie', { baseURL: '/' })

