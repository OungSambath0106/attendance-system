import { ArrowRight, Building2, Eye, EyeOff, LoaderCircle } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { adminLinks, can } from '../../components/layout/navigation'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { errorText } from '../../api/axios'
import { appVersion } from '../../appVersion'
import { Button, Field, LoadingSpinner } from '../../components/common/UI'
import { useAuth } from '../../hooks/useAuth'
import { useBrandIcons } from '../../hooks/useBrandIcons'
import { useBranding } from '../../hooks/useBranding'
import { Preferences } from '../../layouts/PortalLayout'
import './login.css'

export function home(user) {
  return adminLinks.some(([, , permission]) => can(user, permission)) ? '/admin' : '/employee'
}

export default function Login({ change = false }) {
  const { t } = useTranslation()
  const { user, login, password } = useAuth()
  const navigate = useNavigate()
  const branding = useBranding()
  const { refresh } = branding
  useBrandIcons(branding.data)
  useEffect(() => {
    const refreshBranding = () => refresh({ background: true })
    const restore = event => { if (event.persisted) refreshBranding() }
    window.addEventListener('focus', refreshBranding)
    window.addEventListener('pageshow', restore)
    return () => {
      window.removeEventListener('focus', refreshBranding)
      window.removeEventListener('pageshow', restore)
    }
  }, [refresh])
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm()
  const pending = useRef(false)
  if (user === undefined) return <LoadingSpinner />
  if (user && !change) return <Navigate to={home(user)} replace />
  if (!user && change) return <Navigate to="/login" replace />
  return <main className="login-screen">
    {change && <div className="login-preferences"><Preferences /></div>}
    <div className="login-content">
      <header className="login-heading">
        <BrandingLogo key={branding.data?.company_logo} src={branding.data?.company_logo} loading={branding.loading} />
        <h1>{t(change ? 'change_password' : 'login_welcome')}</h1>
        {!change && <p>{t('login_subtitle')}</p>}
      </header>
      <form className="login-form" onSubmit={event => {
        event.preventDefault()
        if (pending.current) return
        pending.current = true
        void handleSubmit(async values => {
          try {
            if (change) {
              await password(values)
              navigate('/login', { replace: true })
            } else {
              await login(values)
            }
          } catch (error) {
            setError('root', { message: errorText(error) })
          }
        })(event).finally(() => { pending.current = false })
      }}>
        {change
          ? <PasswordField label={t('current_password')} autoComplete="current-password" registration={register('current_password')} />
          : <Field label={t('login_email')} type="email" autoComplete="username" required {...register('email')} />}
        <PasswordField label={t('password')} autoComplete={change ? 'new-password' : 'current-password'}
          minLength={change ? 8 : undefined} registration={register('password')} />
        {change && <PasswordField label={t('password_confirmation')} autoComplete="new-password" minLength={8} registration={register('password_confirmation')} />}
        {!change && <label className="login-remember">
          <input type="checkbox" {...register('remember')} />
          {t('login_remember')}
        </label>}
        {errors.root && <p className="error" role="alert">{errors.root.message}</p>}
        <Button type="submit" disabled={isSubmitting}>
          {isSubmitting ? t('loading') : t(change ? 'save' : 'login_submit')}
          {isSubmitting && <LoaderCircle className="animate-spin" size={16} aria-hidden="true" />}
          {!isSubmitting && !change && <ArrowRight size={16} aria-hidden="true" />}
        </Button>
        {change && <Link className="login-cancel" to={home(user)}>{t('cancel')}</Link>}
      </form>
      <footer className="login-footer">
        <p>{branding.data?.app_name || 'CARE Attendance System'}</p>
        <p>{t('emp_version', { version: appVersion })}</p>
      </footer>
    </div>
  </main>
}

function PasswordField({ label, autoComplete, minLength, registration }) {
  const { t } = useTranslation()
  const [visible, setVisible] = useState(false)
  const id = `auth-${registration.name}`
  return <div className="field">
    <label htmlFor={id}>{label}</label>
    <div className="login-password">
      <input id={id} type={visible ? 'text' : 'password'} autoComplete={autoComplete} minLength={minLength} required {...registration} />
      <button type="button" aria-label={t(visible ? 'login_hide_password' : 'login_show_password')} onClick={() => setVisible(value => !value)}>
        {visible ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
      </button>
    </div>
  </div>
}

function BrandingLogo({ src, loading }) {
  const [failed, setFailed] = useState(false)
  return <div className="auth-logo" aria-hidden="true">
    {src && !failed ? <img src={src} alt="" onError={() => setFailed(true)} />
      : !loading && <Building2 />}
  </div>
}
