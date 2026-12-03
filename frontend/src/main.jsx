import React from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { Toaster } from 'react-hot-toast'
import i18next from 'i18next'
import { initReactI18next } from 'react-i18next'
import { AuthProvider } from './contexts/AuthContext'
import AppRoutes from './routes/AppRoutes'
import en from './locales/en.json'
import km from './locales/km.json'
import './index.css'

i18next.use(initReactI18next).init({
  resources: { en: { translation: en }, km: { translation: km } },
  lng: localStorage.getItem('language') || 'en', fallbackLng: 'en', interpolation: { escapeValue: false },
})
window.addEventListener('default-language', event => i18next.changeLanguage(event.detail))
document.documentElement.lang = i18next.language
i18next.on('languageChanged', language => { document.documentElement.lang = language })
document.documentElement.classList.toggle('dark', localStorage.getItem('theme') === 'dark')

createRoot(document.getElementById('root')).render(<React.StrictMode><BrowserRouter><AuthProvider>
  <AppRoutes /><Toaster position="top-right" />
</AuthProvider></BrowserRouter></React.StrictMode>)
