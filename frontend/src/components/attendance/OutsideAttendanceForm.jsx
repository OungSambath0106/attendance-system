import { MapPin } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import toast from 'react-hot-toast'
import { api, errorText } from '../../api/axios'
import { useQuery } from '../../hooks/useQuery'
import { useOutsideLocation } from '../../hooks/useOutsideLocation'
import { newRequestId } from '../../utils/requestId'
import { Button, Field, Modal, QueryResult } from '../common/UI'
import CameraCapture from './CameraCapture'
import { compressOutsidePhoto } from './outsidePhoto'

export const purposeName = (purpose, language) => language === 'km' ? purpose?.name_kh || purpose?.name : purpose?.name

export function outsideDateTime(value, language) {
  return value ? new Intl.DateTimeFormat(language, {
    timeZone: 'Asia/Phnom_Penh', dateStyle: 'medium', timeStyle: 'short',
  }).format(new Date(value)) : '—'
}

export default function OutsideAttendanceForm({ employee, serverTime, closed, saved }) {
  const { t } = useTranslation()
  const query = useQuery('/outside-purposes')
  const uploading = useRef(false)
  function close(event) {
    if (uploading.current) event?.preventDefault()
    else closed()
  }
  return <Modal title={t('go_outside')} close={close}>
    <p className="muted">{t('emp_outside_description')}</p>
    <QueryResult query={query}>
      {query.limits && <OutsideFields purposes={query.data} limits={query.limits}
        employee={employee} serverTime={serverTime} closed={close} saved={saved} submitting={uploading} />}
    </QueryResult>
  </Modal>
}

function OutsideFields({ purposes, limits, employee, serverTime, closed, saved, submitting }) {
  const { t, i18n } = useTranslation()
  const [purposeId, setPurposeId] = useState('')
  const [remarks, setRemarks] = useState('')
  const [photo, setPhoto] = useState(null)
  const [preview, setPreview] = useState(null)
  const [compressing, setCompressing] = useState(false)
  const [photoError, setPhotoError] = useState(null)
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState(null)
  const requestId = useRef(null)
  const gps = useOutsideLocation(limits)
  const purpose = purposes.find(row => String(row.id) === purposeId)
  const maximumBytes = Math.min(500, limits.max_photo_kb) * 1024

  useEffect(() => {
    if (!photo) { setPreview(null); return }
    const url = URL.createObjectURL(photo.compressed)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [photo])

  async function selectPhoto(file) {
    setPhoto(null)
    setPhotoError(null)
    setCompressing(true)
    gps.capture()
    try {
      const compressed = await compressOutsidePhoto(file, maximumBytes)
      setPhoto({ compressed, originalSize: file.size })
    } catch (error) {
      setPhotoError(error.message.startsWith('outside_') ? error.message : 'outside_compression_failed')
    } finally { setCompressing(false) }
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current || !purpose || !photo || photo.compressed.size > maximumBytes) return
    submitting.current = true
    setBusy(true)
    setFailure(null)
    try {
      const location = await gps.fresh()
      if (!location) return
      requestId.current ??= newRequestId()
      const data = new FormData()
      for (const [key, value] of Object.entries({ outside_purpose_id: purposeId, remarks, request_id: requestId.current, ...location })) {
        data.append(key, value)
      }
      data.append('photo', photo.compressed, photo.compressed.type === 'image/webp' ? 'evidence.webp' : 'evidence.jpg')
      const { data: result } = await api.post('/outside-attendances', data)
      if (!result.data?.id) toast.success(t('outside_success'))
      await saved(result.data)
    } catch (error) { setFailure(errorText(error)) }
    finally {
      submitting.current = false
      setBusy(false)
    }
  }

  const size = bytes => new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 1 }).format(bytes / 1024)
  return <form className="stack emp-outside-form" onSubmit={submit}>
    <p className="muted">{employee} · {outsideDateTime(serverTime, i18n.language)}</p>
    <fieldset className="emp-step stack"><legend><small>{t('ref_step', { number: '01' })}</small> {t('outside_work_purpose')}</legend>
    <Field label={t('outside_work_purpose')}><select required value={purposeId} disabled={busy} onChange={event => setPurposeId(event.target.value)}>
      <option value="">{t('select')}</option>
      {purposes.map(row => <option key={row.id} value={row.id}>{purposeName(row, i18n.language)}</option>)}
    </select></Field></fieldset>
    <fieldset className="emp-step stack"><legend><small>{t('ref_step', { number: '02' })}</small> {t('outside_evidence')}</legend>
    {!photo && <p className="muted">{t('ref_compression')}</p>}
    <CameraCapture onPhoto={selectPhoto} hasPhoto={Boolean(photo)} disabled={compressing || busy} />
    {compressing && <p role="status">{t('outside_compressing')}</p>}
    {photoError && <p className="error" role="alert">{t(photoError)}</p>}
    {photo && preview && <div className="stack">
      <img className="outside-preview" src={preview} alt={t('outside_photo_preview')} />
      <p>{t('outside_photo_sizes', { original: size(photo.originalSize), compressed: size(photo.compressed.size) })}</p>
      <Button variant="plain" disabled={busy} onClick={() => setPhoto(null)}>{t('outside_remove_photo')}</Button>
    </div>}</fieldset>
    <fieldset className="emp-step stack"><legend><small>{t('ref_step', { number: '03' })}</small> {t('current_location')}</legend>
      <Button variant="plain" disabled={busy || gps.loading} onClick={gps.capture}><MapPin size={16} />{t(gps.location || gps.error ? 'outside_retry_location' : 'capture_location')}</Button>
      {gps.loading && <p role="status">{t('outside_locating')}</p>}
      {gps.error && <p className="error" role="alert">{t(gps.error, { meters: limits.max_accuracy_meters })}</p>}
      {!gps.location && !gps.error && !gps.loading && <p className="muted">{t('emp_location_waiting')}</p>}
      {gps.location && <><p role="status">{t('emp_location_captured')}</p><dl className="form-grid">
        <div><dt>{t('latitude')}</dt><dd>{gps.location.latitude.toFixed(7)}</dd></div>
        <div><dt>{t('longitude')}</dt><dd>{gps.location.longitude.toFixed(7)}</dd></div>
        <div><dt>{t('accuracy_meters')}</dt><dd>{gps.location.accuracy_meters.toFixed(1)} m</dd></div>
      </dl></>}
    </fieldset>
    <Field label={t('remarks')}><textarea maxLength={1000} required={purpose?.requires_remarks}
      disabled={busy} value={remarks} onChange={event => setRemarks(event.target.value)} /></Field>
    {failure && <p className="error" role="alert">{failure}</p>}
    <p className="muted">{t('outside_privacy')}</p>
    <div className="modal-actions">
      <Button variant="plain" disabled={busy} onClick={closed}>{t('cancel')}</Button>
      <Button type="submit" disabled={busy || compressing || gps.loading || !gps.location || !purpose || !photo}>{t(busy ? 'emp_uploading' : 'outside_submit')}</Button>
    </div>
  </form>
}
