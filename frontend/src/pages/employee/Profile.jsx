import { useRef, useState } from 'react'
import { Bell, CalendarClock, CalendarDays, Camera, ChevronRight, Eye, EyeOff, Languages, LockKeyhole, LogOut, MapPin, Moon, Sun, UserRound } from 'lucide-react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { Button, Field, Modal, QueryResult } from '../../components/common/UI'
import { useAuth } from '../../hooks/useAuth'
import { can } from '../../components/layout/navigation'
import { appVersion } from '../../appVersion'

export default function Profile() {
  const { t, i18n } = useTranslation()
  const { profile } = useOutletContext()
  const { logout, password, user } = useAuth()
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [editing, setEditing] = useState(false)
  const [passwordOpen, setPasswordOpen] = useState(false)
  const [passwordBusy, setPasswordBusy] = useState(false)
  const [visiblePasswords, setVisiblePasswords] = useState({})
  const [passwordHasValue, setPasswordHasValue] = useState({})
  const [languageOpen, setLanguageOpen] = useState(false)
  const [dark, setDark] = useState(() => localStorage.getItem('theme') === 'dark')
  function toggleTheme() {
    document.documentElement.classList.toggle('dark', !dark)
    localStorage.setItem('theme', dark ? 'light' : 'dark')
    setDark(!dark)
  }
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
      await profile.refresh({ background: true })
      setEditing(false)
      toast.success(t('saved'))
    } catch (error) { toast.error(errorText(error)) } finally { setBusy(false) }
  }
  async function submitPassword(event) {
    event.preventDefault()
    setPasswordBusy(true)
    const values = Object.fromEntries(new FormData(event.currentTarget))
    try {
      await password(values)
      navigate('/login', { replace: true })
    } catch (error) {
      toast.error(errorText(error))
    } finally {
      setPasswordBusy(false)
    }
  }
  return <section className="stack emp-profile"><h1>{t('ref_profile')}</h1><QueryResult query={profile}>{profile.data && <section className="panel">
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
      <div className="emp-profile-details"><h2>{profile.data.user.name}</h2>
      <p>{profile.data.position?.name}</p>
      <p className="muted">{[profile.data.employee_code, profile.data.department?.name, profile.data.branch?.name].filter(Boolean).join(' · ')}</p>
      </div>
    </div>
  </section>}</QueryResult>
    <section className="panel emp-profile-menu">
      <button type="button" onClick={() => setEditing(true)} disabled={!profile.data}><UserRound size={18} />{t('emp_personal_information')}<ChevronRight className="emp-row-chevron" size={16} /></button>
      <Link to="/employee/schedule"><CalendarClock size={18} />{t('standard_office_schedule')}<ChevronRight size={16} /></Link>
      <Link to="/employee/holidays"><CalendarDays size={18} />{t('holidays')}<ChevronRight size={16} /></Link>
      {can(user, 'outside_attendance.view_own') && <Link to="/employee/outside-attendances"><MapPin size={18} />{t('outside_attendance')}<ChevronRight size={16} /></Link>}
      <Link to="/employee/notifications"><Bell size={18} />{t('notifications')}<ChevronRight size={16} /></Link>
      <button type="button" aria-label={t('language')} onClick={() => setLanguageOpen(true)}><Languages size={18} />{t('language')}<span className="muted emp-row-chevron">{i18n.language === 'km' ? 'ខ្មែរ' : 'English'}</span><ChevronRight size={16} /></button>
      <button type="button" onClick={() => setPasswordOpen(true)}><LockKeyhole size={18} />{t('change_password')}<ChevronRight size={16} /></button>
      <button type="button" aria-label={t('theme')} onClick={toggleTheme}>{dark ? <Moon size={18} /> : <Sun size={18} />}{t('theme')}<span className="muted emp-row-chevron">{t(dark ? 'ref_dark' : 'ref_light')}</span></button>
    </section>
    <Button variant="plain" onClick={signOut}><LogOut size={18} />{t('logout')}</Button>
    {editing && profile.data && <Modal title={t('emp_personal_information')} close={() => setEditing(false)}>
      <form className="stack" onSubmit={submit}>
        <Field label={t('name')} name="name" autoComplete="name" maxLength={150} defaultValue={profile.data.user.name} required />
        <Field label={t('email')} name="email" type="email" autoComplete="email" maxLength={191} defaultValue={profile.data.user.email} required />
        <Field label={t('phone')} name="phone" type="tel" autoComplete="tel" maxLength={30} defaultValue={profile.data.phone ?? ''} />
        <Button type="submit" disabled={busy}>{t('save')}</Button>
      </form>
    </Modal>}
    {passwordOpen && <Modal title={t('change_password')} close={() => setPasswordOpen(false)}>
      <form className="stack" onSubmit={submitPassword}>
        {[
          ['current_password', t('current_password'), 'current-password'],
          ['password', t('password'), 'new-password'],
          ['password_confirmation', t('password_confirmation'), 'new-password'],
        ].map(([name, label, autoComplete]) => <Field key={name} label={label}>
          <div className="emp-password-control">
            <input name={name} type={visiblePasswords[name] ? 'text' : 'password'} autoComplete={autoComplete} minLength={name === 'current_password' ? undefined : 8} required onChange={event => setPasswordHasValue(current => ({ ...current, [name]: event.target.value.length > 0 }))} />
            {passwordHasValue[name] && <button type="button" aria-label={t(visiblePasswords[name] ? 'login_hide_password' : 'login_show_password')} onClick={() => setVisiblePasswords(current => ({ ...current, [name]: !current[name] }))}>
              {visiblePasswords[name] ? <Eye size={18} aria-hidden="true" /> : <EyeOff size={18} aria-hidden="true" />}
            </button>}
          </div>
        </Field>)}
        <Button type="submit" disabled={passwordBusy}>{passwordBusy ? t('loading') : t('save')}</Button>
      </form>
    </Modal>}
    {languageOpen && <Modal title={t('language')} close={() => setLanguageOpen(false)}><div className="stack">
      {Object.entries({ en: 'English', km: 'ខ្មែរ' }).map(([code, label]) => <Button key={code} variant="plain" aria-pressed={i18n.language === code} onClick={() => {
        i18n.changeLanguage(code)
        localStorage.setItem('language', code)
        setLanguageOpen(false)
      }}><img className="language-flag" src={code === 'km' ? '/cambodia-flag-icon.png' : '/english-flag-icon.png'} alt="" />{label}</Button>)}
    </div></Modal>}
    <footer className="emp-version"><strong>CARE Attendance</strong><p>{t('emp_version', { version: appVersion })}</p></footer>
  </section>
}
