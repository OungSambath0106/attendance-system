import { useRef, useState } from 'react'
import { Bell, CalendarClock, CalendarDays, Camera, ChevronRight, KeyRound, LogOut, MapPin } from 'lucide-react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { Button, Field, QueryResult } from '../../components/common/UI'
import { useAuth } from '../../hooks/useAuth'
import { Preferences } from '../../layouts/PortalLayout'
import { can } from '../../components/layout/navigation'
import { appVersion } from '../../appVersion'

export default function Profile() {
  const { t } = useTranslation()
  const { profile } = useOutletContext()
  const { logout, user } = useAuth()
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const [uploading, setUploading] = useState(false)
  const photoInput = useRef(null)
  async function signOut() {
    try { await logout(); navigate('/login', { replace: true }) }
    catch (error) { toast.error(errorText(error)) }
  }

  async function uploadPhoto(event) {
    const input = event.currentTarget
    const avatar = input.files?.[0]
    if (!avatar) return

    const data = new FormData()
    data.append('avatar', avatar)
    setUploading(true)
    try {
      await api.post('/my-profile/avatar', data)
      await profile.refresh({ background: true })
      toast.success(t('saved'))
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      input.value = ''
      setUploading(false)
    }
  }
  async function submit(event) {
    event.preventDefault(); setBusy(true)
    const data = Object.fromEntries(new FormData(event.currentTarget))
    try {
      await api.put('/my-profile', data)
      profile.refresh()
      toast.success(t('saved'))
    } catch (error) { toast.error(errorText(error)) } finally { setBusy(false) }
  }
  return <section className="stack"><h1>{t('profile')}</h1><QueryResult query={profile}>{profile.data && <form className="panel stack" onSubmit={event => submit(event)}>
    <div className="profile-identity">
      <button className="profile-photo-button" type="button" aria-label={t('change_profile_photo')}
        title={t('change_profile_photo')} aria-busy={uploading} disabled={uploading}
        onClick={() => photoInput.current.click()}>
        {profile.data.avatar
          ? <img className="avatar profile-avatar" alt="" src={`/api/v1/employees/${profile.data.id}/avatar?v=${encodeURIComponent(profile.data.avatar.split('/').pop())}`} />
          : <span className="avatar profile-avatar" aria-hidden="true">{profile.data.user.name.slice(0, 1)}</span>}
        <span className="profile-photo-camera" aria-hidden="true"><Camera size={16} /></span>
      </button>
      <input ref={photoInput} type="file" accept="image/png,image/jpeg,image/webp" onChange={uploadPhoto} hidden />
      <h2>{profile.data.user.name} · {profile.data.employee_code}</h2>
      <p>{profile.data.user.email}</p>
      <p className="muted">{[profile.data.position?.name, profile.data.department?.name, profile.data.branch?.name].filter(Boolean).join(' · ')}</p>
    </div>
    <h2>{t('emp_personal_information')}</h2>
    <Field label={t('phone')} name="phone" type="tel" maxLength={30} defaultValue={profile.data.phone ?? ''} />
    <Button type="submit" disabled={busy}>{t('save')}</Button>
  </form>}</QueryResult>
    <section className="panel emp-profile-menu"><Link to="/change-password"><KeyRound size={18} />{t('change_password')}<ChevronRight size={18} /></Link></section>
    <div className="emp-grid">
      <section className="panel emp-profile-menu"><h2>{t('emp_work')}</h2>
        <Link to="/employee/schedule"><CalendarClock size={19} />{t('standard_office_schedule')}<ChevronRight size={18} /></Link>
        <Link to="/employee/holidays"><CalendarDays size={19} />{t('holidays')}<ChevronRight size={18} /></Link>
        {can(user, 'outside_attendance.view_own') && <Link to="/employee/outside-attendances"><MapPin size={19} />{t('outside_attendance')}<ChevronRight size={18} /></Link>}
      </section>
      <section className="panel stack emp-profile-menu"><h2>{t('emp_preferences')}</h2>
        <div className="emp-inline"><span>{t('language')} · {t('theme')}</span><Preferences /></div>
        <Link to="/employee/notifications"><Bell size={19} />{t('notifications')}<ChevronRight size={18} /></Link>
        <Button variant="plain" onClick={signOut}><LogOut size={19} />{t('logout')}</Button>
      </section>
    </div>
    <footer className="emp-version"><strong>CARE Attendance</strong><p>{t('emp_version', { version: appVersion })}</p></footer>
  </section>
}
