import { useEffect, useRef, useState } from 'react'
import { Camera } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button, Field } from '../common/UI'

export default function CameraCapture({ onPhoto, hasPhoto, disabled }) {
  const { t } = useTranslation()
  const video = useRef(null)
  const active = useRef(true)
  const stream = useRef(null)
  const [live, setLive] = useState(false)
  const [starting, setStarting] = useState(false)
  const [ready, setReady] = useState(false)
  const [error, setError] = useState(null)

  useEffect(() => {
    active.current = true
    return () => {
      active.current = false
      stream.current?.getTracks().forEach(track => track.stop())
    }
  }, [])

  function stop() {
    stream.current?.getTracks().forEach(track => track.stop())
    stream.current = null
    setLive(false)
    setReady(false)
  }

  async function start() {
    setError(null)
    setStarting(true)
    try {
      const source = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
      if (!active.current) {
        source.getTracks().forEach(track => track.stop())
        return
      }
      stream.current = source
      video.current.srcObject = source
      setLive(true)
    } catch { if (active.current) setError('outside_camera_error') }
    finally { if (active.current) setStarting(false) }
  }

  function capture() {
    const canvas = document.createElement('canvas')
    const { videoWidth, videoHeight } = video.current
    if (!videoWidth || !videoHeight) return
    const scale = Math.min(1, 1600 / Math.max(videoWidth, videoHeight))
    canvas.width = Math.max(1, Math.round(videoWidth * scale))
    canvas.height = Math.max(1, Math.round(videoHeight * scale))
    canvas.getContext('2d').drawImage(video.current, 0, 0, canvas.width, canvas.height)
    stop()
    canvas.toBlob(photo => {
      if (photo && active.current) onPhoto(photo)
      else if (active.current) setError('outside_camera_error')
    }, 'image/jpeg', .96)
  }

  function choose(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (file) {
      setError(null)
      onPhoto(file)
    }
  }

  return <div className="stack emp-camera">
    {!hasPhoto && !live && <div className="emp-inline"><span className="emp-tile-icon"><Camera size={20} /></span><p className="muted">{t('emp_camera_hint')}</p></div>}
    <div className="form-grid">
      <Field label={t(hasPhoto ? 'retake_photo' : 'take_photo')} type="file" accept="image/*" capture="environment"
        disabled={disabled || live || starting} onChange={choose} />
      <Field label={t('outside_choose_photo')} type="file" accept="image/*" disabled={disabled || live || starting} onChange={choose} />
    </div>
    {!live && window.isSecureContext && navigator.mediaDevices?.getUserMedia &&
      <Button variant="plain" disabled={disabled || starting} onClick={start}>{t(starting ? 'loading' : 'outside_live_camera')}</Button>}
    <video ref={video} hidden={!live} muted autoPlay playsInline className="outside-preview" onCanPlay={() => setReady(true)} />
    {live && <div className="row-actions">
      <Button variant="plain" onClick={capture} disabled={!ready || disabled}>{t('take_photo')}</Button>
      <Button variant="plain" onClick={stop}>{t('cancel')}</Button>
    </div>}
    {error && <p className="error" role="alert">{t(error)}</p>}
  </div>
}
