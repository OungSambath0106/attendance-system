import { useEffect, useRef, useState } from 'react'
import { Bell, CalendarCheck, CalendarDays, House, MapPin, UserRound } from 'lucide-react'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Brand } from './PortalLayout'
import NotificationMessages from '../components/common/NotificationMessages'
import { QueryResult } from '../components/common/UI'
import { can, employeeLinks } from '../components/layout/navigation'
import { useAuth } from '../hooks/useAuth'
import { useBrandIcons } from '../hooks/useBrandIcons'
import { useBranding } from '../hooks/useBranding'
import { useQuery } from '../hooks/useQuery'
import './employee.css'

const mobilePaths = ['', 'history', 'outside-attendances', 'leave', 'profile']
const dockIcons = [House, CalendarDays, MapPin, CalendarCheck, UserRound]
const desktopPaths = ['', 'history', 'outside-attendances', 'leave', 'holidays', 'schedule', 'profile']

export default function EmployeeLayout() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const branding = useBranding()
  const profile = useQuery(can(user, 'profile.self') ? '/my-profile' : null)
  const notifications = useQuery('/notifications', { dropdown: 1 })
  const { unread, refresh: refreshNotifications } = notifications
  const [openedAt, setOpenedAt] = useState(null)
  const { key: locationKey } = useLocation()
  const bellOpen = openedAt === locationKey
  const bell = useRef(null)
  useEffect(() => {
    if (!bellOpen) return
    function close(event) {
      if (event.key === 'Escape' || event.type === 'pointerdown' && !bell.current?.contains(event.target)) setOpenedAt(null)
    }
    document.addEventListener('pointerdown', close)
    document.addEventListener('keydown', close)
    return () => {
      document.removeEventListener('pointerdown', close)
      document.removeEventListener('keydown', close)
    }
  }, [bellOpen])
  useBrandIcons(branding.data)
  useEffect(() => {
    const refresh = () => refreshNotifications({ background: true })
    const timer = window.setInterval(refresh, 30_000)
    window.addEventListener('focus', refresh)
    return () => {
      window.clearInterval(timer)
      window.removeEventListener('focus', refresh)
    }
  }, [refreshNotifications])
  useEffect(() => {
    if (branding.data?.default_language && !localStorage.getItem('language')) {
      window.dispatchEvent(new CustomEvent('default-language', { detail: branding.data.default_language }))
    }
  }, [branding.data?.default_language])

  function links(paths, mobile = false) {
    const dockLabels = { history: 'ref_history', 'outside-attendances': 'outside', leave: 'ref_dock_leave' }
    return paths.map(path => {
      const [label, , permission, DefaultIcon] = employeeLinks.find(entry => entry[1] === path)
      const Icon = mobile ? dockIcons[mobilePaths.indexOf(path)] : DefaultIcon
      const outside = mobile && path === 'outside-attendances'
      if (!can(user, permission)) return null
      return <NavLink key={path} end={!path} to={path ? `/employee/${path}` : '/employee'} className={outside ? 'emp-nav-outside' : undefined}>
        <span><Icon size={20} aria-hidden="true" /></span>{t(mobile ? dockLabels[path] || label : label)}
      </NavLink>
    })
  }

  const employee = profile.data
  return <div className="emp-shell">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" />
    <aside className="emp-sidebar"><Brand data={branding.data} loading={branding.loading} />
      <nav aria-label={t('navigation')}>{links(desktopPaths)}</nav>
    </aside>
    <div className="emp-body">
      <header className="emp-header">
        <div className="emp-brand">
          {branding.loading ? <span className="emp-brand-logo" /> : <img className="emp-brand-logo" alt="" src={branding.data?.company_logo || '/logo.png'} />}
          <span><strong>CARE</strong><small>{t('ref_workspace')}</small></span>
        </div>
        <div className="emp-header-actions">
          <div ref={bell} className="emp-bell">
            <button type="button" className="emp-icon-link" aria-expanded={bellOpen}
              aria-label={unread ? t('notifications_unread', { count: unread }) : t('notifications')} onClick={() => {
                if (!bellOpen) refreshNotifications({ background: true })
                setOpenedAt(bellOpen ? null : locationKey)
              }}>
              <Bell size={20} />{unread > 0 && <span className="emp-unread" aria-hidden="true" />}
            </button>
            {bellOpen && <div className="bell-panel"><h2>{t('notifications')}</h2><QueryResult query={notifications}>
              <NotificationMessages canClear items={notifications.data?.data?.slice(0, 5)} refresh={() => refreshNotifications({ background: true })} closePanel={() => setOpenedAt(null)} />
            </QueryResult><Link to="/employee/notifications" onClick={() => setOpenedAt(null)}>{t('view_all_notifications')}</Link></div>}
          </div>
          {can(user, 'profile.self') && <Link className="emp-icon-link" to="/employee/profile" aria-label={t('profile')}>
            {employee?.avatar
              ? <img className="avatar" alt="" src={`/api/v1/employees/${employee.id}/avatar?v=${encodeURIComponent(employee.avatar.split('/').pop())}`} />
              : <span className="avatar" aria-hidden="true">{(employee?.user?.name || user.name)?.slice(0, 1)}</span>}
          </Link>}
        </div>
      </header>
      <main className="emp-content" id="main-content"><Outlet context={{ branding: branding.data, profile, refreshNotifications }} /></main>
    </div>
    <nav className="emp-dock" aria-label={t('navigation')}>{links(mobilePaths, true)}</nav>
  </div>
}
