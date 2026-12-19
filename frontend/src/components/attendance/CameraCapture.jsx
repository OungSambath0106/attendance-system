import { useRef } from 'react'
import { Camera } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '../common/UI'

export default function CameraCapture({ onPhoto, hasPhoto, disabled }) {
  const { t } = useTranslation()
  const input = useRef(null)

  function choosePhoto(event) {
    const photo = event.target.files?.[0]
    event.target.value = ''
    if (photo) onPhoto(photo)
  }

  return <div className="stack emp-camera">
    <input ref={input} type="file" accept="image/*" capture="environment" hidden disabled={disabled} onChange={choosePhoto} />
    <Button className="outside-camera-open" disabled={disabled} onClick={() => input.current?.click()}>
      <Camera size={18} aria-hidden="true" />{t(hasPhoto ? 'retake_photo' : 'outside_live_camera')}
    </Button>
  </div>
}
