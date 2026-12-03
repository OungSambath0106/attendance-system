import { useEffect } from 'react'

export function useBrandIcons(branding) {
  const logo = branding?.company_logo
  useEffect(() => {
    const uploaded = logo?.startsWith('/api/v1/branding/logo/')
    if (logo) document.querySelector('link[rel="icon"]').href = logo
    document.querySelector('link[rel="apple-touch-icon"]').href = uploaded ? logo.replace(/\/192$/, '/180') : '/icon-180.png'
    document.querySelector('link[rel="manifest"]').href = uploaded
      ? `/api/v1/branding/manifest?logo=${encodeURIComponent(logo)}`
      : '/api/v1/branding/manifest'
  }, [logo])
}
