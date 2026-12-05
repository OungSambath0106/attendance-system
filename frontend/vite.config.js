import { isIP } from 'node:net'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwind from '@tailwindcss/vite'

export default defineConfig(({ mode, command, isPreview }) => {
  const backend = process.env.ATTENDANCE_DEV_API_TARGET || 'http://127.0.0.1:8000'
  const backendDirectory = fileURLToPath(new URL('../backend/', import.meta.url))
  const { ATTENDANCE_LOCAL_PROXY_KEY: proxyKey } = loadEnv(mode, backendDirectory, 'ATTENDANCE_LOCAL_PROXY_KEY')
  const target = new URL(backend)
  const localTarget = target.protocol === 'http:' && target.hostname === '127.0.0.1'
  const apiProxy = {
    target: backend,
    configure(proxy) {
      proxy.on('proxyReq', (outgoing, incoming) => {
        for (const header of Object.keys(outgoing.getHeaders())) {
          if (header === 'forwarded' || header.startsWith('x-forwarded-') || header === 'x-attendance-local-proxy') {
            outgoing.removeHeader(header)
          }
        }
        const peer = incoming.socket.remoteAddress?.replace(/^::ffff:/, '')
        if (localTarget && proxyKey && peer && isIP(peer)) {
          outgoing.setHeader('X-Forwarded-For', peer)
          outgoing.setHeader('X-Attendance-Local-Proxy', proxyKey)
        }
      })
    },
  }
  const proxy = { '/api': apiProxy, '/sanctum': apiProxy, '/up': apiProxy }
  const { ATTENDANCE_DEV_HTTPS_CERT: cert, ATTENDANCE_DEV_HTTPS_KEY: key } = process.env
  const useHttps = command === 'serve' && !isPreview && cert && key

  return {
    plugins: [react(), tailwind()],
    server: { host: '0.0.0.0', port: 5173, strictPort: true, proxy,
      ...(useHttps && { https: { cert: readFileSync(cert), key: readFileSync(key) } }),
    },
    preview: { proxy },
  }
})
