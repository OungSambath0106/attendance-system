import { LockKeyhole } from 'lucide-react'
import { adminLinks, can } from '../../components/layout/navigation'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { errorText } from '../../api/axios'
import { Button, Field, LoadingSpinner } from '../../components/common/UI'
import { useAuth } from '../../hooks/useAuth'
import { useBrandIcons } from '../../hooks/useBrandIcons'
import { useBranding } from '../../hooks/useBranding'
import { Brand, Preferences } from '../../layouts/PortalLayout'

export function home(user) {
  return adminLinks.some(([, , permission]) => can(user, permission)) ? '/admin' : '/employee'
}

export default function Login({ change = false }) {
  const { t } = useTranslation()
  const { user, login, password } = useAuth()
  const navigate = useNavigate()
  const branding = useBranding()
  useBrandIcons(branding.data)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm()
  if (user === undefined) return <LoadingSpinner />
  if (user && !change) return <Navigate to={home(user)} replace />
  if (!user && change) return <Navigate to="/login" replace />
  return <main className="auth-screen">
    <div className="auth-brand"><Brand data={branding.data} loading={branding.loading} /><Preferences /></div>
    <section className="auth-visual" aria-hidden="true"><ClockFace /></section>
    <section className="auth-content"><form className="panel auth-form" onSubmit={handleSubmit(async values => {
      try {
        if (change) {
          await password(values)
          navigate(home(user), { replace: true })
        } else {
          await login(values)
        }
      } catch (error) { setError('root', { message: errorText(error) }) }
    })}>
      <div className="auth-lock"><LockKeyhole size={22} /></div>
      <h1>{t(change ? 'change_password' : 'sign_in')}</h1>
      {change ? <Field label={t('current_password')} type="password" autoComplete="current-password" required {...register('current_password')} />
        : <Field label={t('email')} type="email" autoComplete="username" required {...register('email')} />}
      <Field label={t('password')} type="password" minLength={change ? 8 : undefined} autoComplete={change ? 'new-password' : 'current-password'} required {...register('password')} />
      {change && <Field label={t('password_confirmation')} type="password" autoComplete="new-password" minLength={8} required {...register('password_confirmation')} />}
      {errors.root && <p className="error" role="alert">{errors.root.message}</p>}
      <Button type="submit" disabled={isSubmitting}>{t(change ? 'save' : 'sign_in')}</Button>
    {change && <Link to={home(user)}>{t('cancel')}</Link>}
    </form></section>
  </main>
}

function ClockFace() {
  return <div className="face"><div className="face-ring" /><div className="face-hour" /><div className="face-minute" /><div className="face-pin" /></div>
}
