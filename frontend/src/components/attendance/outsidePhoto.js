const maximumDimension = 1600
const supported = ['image/jpeg', 'image/png', 'image/webp']

function decode(file) {
  const url = URL.createObjectURL(file)
  const image = new Image()
  image.src = url
  return image.decode().then(() => image).finally(() => URL.revokeObjectURL(url))
}

export async function compressOutsidePhoto(file, maximumBytes = 500 * 1024) {
  if (/hei[cf]|heic|heif/i.test(file.type) || /\.hei[cf]$/i.test(file.name || '')) {
    throw new Error('outside_heic')
  }
  if (file.type && !supported.includes(file.type)) throw new Error('outside_photo_format')
  if (file.size > 40 * 1024 * 1024) throw new Error('outside_photo_source_large')
  const bytes = new Uint8Array(await file.arrayBuffer())
  const signature = new TextDecoder('latin1').decode(bytes.subarray(0, 32))
  const jpeg = bytes[0] === 255 && bytes[1] === 216 && bytes[2] === 255
  const webp = signature.startsWith('RIFF') && signature.slice(8, 12) === 'WEBP'
  const png = bytes[0] === 137 && signature.slice(1, 4) === 'PNG'
  if (!jpeg && !webp && !png) {
    throw new Error(signature.includes('ftyp') && /hei[cfxm]|mif1/.test(signature) ? 'outside_heic' : 'outside_photo_format')
  }
  let image
  try { image = await decode(file) } catch { throw new Error('outside_photo_format') }
  const { naturalWidth: width, naturalHeight: height } = image
  const scale = Math.min(1, maximumDimension / Math.max(width, height))
  if (scale === 1 && file.size <= maximumBytes && (jpeg || webp)) {
    // Re-encode metadata-bearing photos so orientation is rendered into the pixels.
    const content = new TextDecoder('latin1').decode(bytes)
    if (!content.includes('Exif\0\0') && !content.includes('EXIF') && !content.includes('http://ns.adobe.com/xap/')) {
      return file.slice(0, file.size, jpeg ? 'image/jpeg' : 'image/webp')
    }
  }

  const canvas = document.createElement('canvas')
  const context = canvas.getContext('2d', { alpha: false })
  if (!context) throw new Error('outside_compression_failed')
  for (const resolution of [1, .85, .7, .55, .4]) {
    canvas.width = Math.max(1, Math.round(width * scale * resolution))
    canvas.height = Math.max(1, Math.round(height * scale * resolution))
    context.fillStyle = '#fff'
    context.fillRect(0, 0, canvas.width, canvas.height)
    context.drawImage(image, 0, 0, canvas.width, canvas.height)
    for (const quality of [.9, .82, .74, .66, .58]) {
      const compressed = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality))
      if (compressed && compressed.size <= maximumBytes) return compressed
    }
  }
  throw new Error('outside_compression_failed')
}
