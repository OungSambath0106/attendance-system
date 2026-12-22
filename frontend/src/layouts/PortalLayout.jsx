import { useEffect, useRef, useState } from 'react'
import { Bell, KeyRound, LogOut, Menu, Moon, Sun, X } from 'lucide-react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { errorText } from '../api/axios'
import NotificationMessages from '../components/common/NotificationMessages'
import { Button, QueryResult } from '../components/common/UI'
import { adminLinks, can, employeeLinks } from '../components/layout/navigation'
import { useAuth } from '../hooks/useAuth'
import { useBrandIcons } from '../hooks/useBrandIcons'
import { useBranding } from '../hooks/useBranding'
import { useQuery } from '../hooks/useQuery'

export function Brand({ data, loading }) {
  const { t } = useTranslation()
  return <span className="brand">{loading ? <span className="brand-logo-placeholder" aria-hidden="true" /> : <img alt="" src={data?.company_logo || '/logo.png'} />}
      <span>{data?.company_name || 'CARE'}
        {/* <small>{t('portal')}</small> */}
      </span>
    </span>
}

export function Preferences() {
  const { t, i18n } = useTranslation()
  const [dark, setDark] = useState(() => localStorage.getItem('theme') === 'dark')
  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark)
    localStorage.setItem('theme', dark ? 'dark' : 'light')
  }, [dark])
  const languageMenu = useRef(null)
  useEffect(() => {
    function closeLanguageMenu(event) {
      const menu = languageMenu.current
      if (menu?.open && !menu.contains(event.target)) menu.open = false
    }
    document.addEventListener('pointerdown', closeLanguageMenu)
    return () => document.removeEventListener('pointerdown', closeLanguageMenu)
  }, [])
  const languageName = { en: 'English', km: 'ភាសាខ្មែរ' }
  const flag = language => <img className="language-flag" src={language === 'km' ? '/cambodia-flag-icon.png' : '/english-flag-icon.png'} alt="" />
  return <div className="preferences">
    <details className="language-menu" ref={languageMenu}>
      <summary className="button button-plain" aria-label={t('language')} title={t('language')}>{flag(i18n.language === 'km' ? 'km' : 'en')}</summary>
      <div className="language-options">
        {Object.keys(languageName).map(language => <Button className="language-option" key={language} variant="plain" title={languageName[language]} aria-label={languageName[language]}
          aria-pressed={i18n.language === language} onClick={() => {
            i18n.changeLanguage(language)
            localStorage.setItem('language', language)
            languageMenu.current.open = false
          }}>{flag(language)}<span>{languageName[language]}</span></Button>)}
      </div>
    </details>
    <Button variant="plain" aria-label={t('theme')} onClick={() => setDark(!dark)}>{dark ? <Sun size={18} /> : <Moon size={18} />}</Button>
  </div>
}

export default function PortalLayout({ admin }) {
  const { t } = useTranslation()
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [drawer, setDrawer] = useState(false)
  const [collapsed, setCollapsed] = useState(false)
  const [bell, setBell] = useState(false)
  const bellRef = useRef(null)
  useEffect(() => {
    if (!bell) return
    function closeOnOutsidePress(event) {
      if (!bellRef.current?.contains(event.target)) setBell(false)
    }
    document.addEventListener('pointerdown', closeOnOutsidePress)
    return () => document.removeEventListener('pointerdown', closeOnOutsidePress)
  }, [bell])
  const branding = useBranding()
  useBrandIcons(branding.data)
  const notifications = useQuery('/notifications', { dropdown: 1 })
  const { refresh: refreshNotifications } = notifications
  useEffect(() => {
    const refresh = () => refreshNotifications({ background: true })
    const interval = window.setInterval(refresh, 30_000)
    window.addEventListener('focus', refresh)
    return () => { window.clearInterval(interval); window.removeEventListener('focus', refresh) }
  }, [refreshNotifications])
  useEffect(() => {
    if (branding.data?.default_language && !localStorage.getItem('language')) {
      window.dispatchEvent(new CustomEvent('default-language', { detail: branding.data.default_language }))
    }
  }, [branding.data?.default_language])
  const root = admin ? '/admin' : '/employee'
  const links = (admin ? adminLinks : employeeLinks).filter(([, , permission]) => can(user, permission))
  const active = links.find(([, path]) => location.pathname === (path ? `${root}/${path}` : root))
  const makeLinks = (entries) => entries.map(([key, path, , Icon]) => <NavLink key={key} end to={path ? `${root}/${path}` : root}
    onClick={() => setDrawer(false)}><Icon size={19} /><span>{t(key)}</span></NavLink>)

  async function signOut() {
    try { await logout(); navigate('/login') } catch (error) { toast.error(errorText(error)) }
  }

  return <div className={admin ? `portal admin ${collapsed ? 'sidebar-collapsed' : ''}` : 'portal employee'}>
    {drawer && <button type="button" aria-label={t('close')} onClick={() => setDrawer(false)} className="scrim" />}
    <aside className={drawer ? 'sidebar sidebar-open' : 'sidebar'}>
      <div className="sidebar-brand"><Brand data={branding.data} loading={branding.loading} /><Button className="drawer-close" variant="plain" aria-label={t('close')} onClick={() => setDrawer(false)}><X size={20} /></Button></div>
      <nav aria-label={t('navigation')}>{makeLinks(links)}</nav>
    </aside>
    <div className="portal-body">
      <header className="topbar">
        <div className="topbar-title"><Button className="drawer-toggle" variant="plain" onClick={() => window.matchMedia('(min-width: 1024px)').matches ? setCollapsed(!collapsed) : setDrawer(!drawer)} aria-expanded={window.matchMedia('(min-width: 1024px)').matches ? !collapsed : drawer} aria-label={t('navigation')}><Menu size={22} /></Button>
          <div className="employee-brand"><Brand data={branding.data} loading={branding.loading} /></div><span className="breadcrumb">{active ? t(active[0]) : t('portal')}</span></div>
        <div className="topbar-actions">
          <Preferences />
          <div className="bell" ref={bellRef}><Button variant="plain"
            aria-label={notifications.unread ? t('notifications_unread', { count: notifications.unread }) : t('notifications')}
            aria-expanded={bell} onClick={() => {
              if (!bell) refreshNotifications({ background: true })
              setBell(!bell)
            }}><Bell size={19} />
            {notifications.unread > 0 && <span aria-hidden="true" className="notification-count">{notifications.unread}</span>}
          </Button>
            {bell && <div className="bell-panel"><h3>{t('notifications')}</h3>
              <QueryResult query={notifications}><NotificationMessages canClear items={notifications.data?.data?.slice(0, 5)}
                refresh={() => refreshNotifications({ background: true })} closePanel={() => setBell(false)} /></QueryResult>
              <Link to={`${root}/notifications`} onClick={() => setBell(false)}>{t('view_all_notifications')}</Link></div>}</div>
          {admin && <span className="avatar" aria-hidden="true">{user.name.slice(0, 1)}</span>}
          <Link className="button button-plain" to="/change-password" aria-label={t('change_password')} title={t('change_password')}><KeyRound size={19} /></Link>
          <Button variant="plain" onClick={signOut} aria-label={t('logout')}><LogOut size={19} /></Button>
        </div>
      </header>
      <main className="content" id="main-content"><Outlet context={{ branding: branding.data, refreshBranding: branding.refresh, refreshNotifications }} /></main>
    </div>
    {!admin && <nav className="bottom-nav" aria-label={t('navigation')}>{makeLinks(links.filter(([key], index) => index < 4 || key === 'holidays'))}</nav>}
  </div>
}
