import version from '../../VERSION?raw'

export const appVersion = import.meta.env.VITE_APP_VERSION || version.trim()
