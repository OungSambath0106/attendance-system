import { useRef, useState } from 'react'
import { Camera } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { Button, Field, QueryResult } from '../../components/common/UI'
import { useAuth } from '../../hooks/useAuth'
import { useQuery } from '../../hooks/useQuery'

export default function Profile() {
  const { t } = useTranslation()
  const profile = useQuery('/my-profile')
  const { password } = useAuth()
  const [busy, setBusy] = useState(false)
  const [uploading, setUploading] = useState(false)
  const photoInput = useRef(null)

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
  async function submit(event, change) {
    event.preventDefault(); setBusy(true)
    const data = Object.fromEntries(new FormData(event.currentTarget))
    const form = event.currentTarget
    try {
      if (change) { await password(data); form.reset() }
      else { await api.put('/my-profile', data); profile.refresh() }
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
    </div>
    <Field label={t('phone')} name="phone" type="tel" maxLength={30} defaultValue={profile.data.phone ?? ''} />
    <Button type="submit" disabled={busy}>{t('save')}</Button>
  </form>}</QueryResult>
  <form className="panel stack" onSubmit={event => submit(event, true)}><h2>{t('change_password')}</h2>
    {['current_password', 'password', 'password_confirmation'].map(key => <Field key={key} name={key} label={t(key)} type="password" minLength={key === 'current_password' ? undefined : 8} autoComplete={key === 'current_password' ? 'current-password' : 'new-password'} required />)}
    <Button type="submit" disabled={busy}>{t('save')}</Button></form></section>
}
