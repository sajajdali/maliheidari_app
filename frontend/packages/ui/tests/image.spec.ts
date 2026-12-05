import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  IMAGE_UPLOAD_PRESETS,
  ImagePrepareError,
  compressImage,
  imagePrepareErrorMessage,
  isHeicLike,
  isLikelyImageFile,
  prepareUploadImage,
} from '../src/utils/image'

function installCanvasMocks(opts: {
  width: number
  height: number
  webpOk?: boolean
}) {
  const webpOk = opts.webpOk !== false
  const canvases: Array<{ width: number; height: number }> = []

  vi.stubGlobal(
    'createImageBitmap',
    vi.fn(async () => ({
      width: opts.width,
      height: opts.height,
      close: vi.fn(),
    }))
  )

  const original = Document.prototype.createElement
  vi.spyOn(document, 'createElement').mockImplementation(function (this: Document, tagName: string, options?: any) {
    if (String(tagName).toLowerCase() === 'canvas') {
      const canvas = {
        width: 0,
        height: 0,
        getContext: () => ({
          imageSmoothingEnabled: true,
          imageSmoothingQuality: 'high',
          drawImage: vi.fn(),
        }),
        toBlob: (cb: BlobCallback, type?: string, _q?: number) => {
          if (type === 'image/webp') {
            cb(webpOk ? new Blob(['w'], { type: 'image/webp' }) : null)
            return
          }
          cb(new Blob(['j'], { type: 'image/jpeg' }))
        },
      }
      canvases.push(canvas)
      return canvas as unknown as HTMLCanvasElement
    }
    return original.call(this, tagName as any, options)
  })

  return { canvases }
}

describe('image prepare helpers', () => {
  it('detects image / HEIC by mime or extension', () => {
    expect(isLikelyImageFile(new File(['x'], 'a.jpg', { type: 'image/jpeg' }))).toBe(true)
    expect(isLikelyImageFile(new File(['x'], 'a.heic', { type: '' }))).toBe(true)
    expect(isLikelyImageFile(new File(['x'], 'a.pdf', { type: 'application/pdf' }))).toBe(false)
    expect(isHeicLike(new File(['x'], 'IMG.HEIC', { type: '' }))).toBe(true)
    expect(isHeicLike(new File(['x'], 'a.jpg', { type: 'image/jpeg' }))).toBe(false)
  })

  it('exposes presets for food/AI (~1600) and chat/avatar (~800)', () => {
    expect(IMAGE_UPLOAD_PRESETS.food.maxLongEdge).toBe(1600)
    expect(IMAGE_UPLOAD_PRESETS.inbody.maxLongEdge).toBe(1600)
    expect(IMAGE_UPLOAD_PRESETS.chat.maxLongEdge).toBe(800)
    expect(IMAGE_UPLOAD_PRESETS.avatar.maxLongEdge).toBe(800)
    expect(IMAGE_UPLOAD_PRESETS.food.quality).toBe(0.8)
  })
})

describe('prepareUploadImage', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('downscales long edge and encodes WebP (.webp name)', async () => {
    const { canvases } = installCanvasMocks({ width: 4000, height: 3000 })
    const out = await prepareUploadImage(new File([new Uint8Array([1])], 'lunch.JPG', { type: 'image/jpeg' }), {
      preset: 'food',
    })
    expect(out.type).toBe('image/webp')
    expect(out.name).toBe('lunch.webp')
    expect(canvases[0]?.width).toBe(1600)
    expect(canvases[0]?.height).toBe(1200)
  })

  it('uses chat preset max edge ~800', async () => {
    const { canvases } = installCanvasMocks({ width: 2400, height: 1200 })
    await prepareUploadImage(new File(['x'], 'chat.png', { type: 'image/png' }), { preset: 'chat' })
    expect(canvases[0]?.width).toBe(800)
    expect(canvases[0]?.height).toBe(400)
  })

  it('falls back to JPEG when WebP encode returns null', async () => {
    installCanvasMocks({ width: 1000, height: 800, webpOk: false })
    const out = await prepareUploadImage(new File(['x'], 'a.png', { type: 'image/png' }), { preset: 'chat' })
    expect(out.type).toBe('image/jpeg')
    expect(out.name).toBe('a.jpg')
  })

  it('times out with Persian ImagePrepareError', async () => {
    vi.stubGlobal(
      'createImageBitmap',
      vi.fn(() => new Promise(() => {}))
    )
    await expect(
      prepareUploadImage(new File(['x'], 'slow.jpg', { type: 'image/jpeg' }), { timeoutMs: 40 })
    ).rejects.toBeInstanceOf(ImagePrepareError)

    try {
      await prepareUploadImage(new File(['x'], 'slow.jpg', { type: 'image/jpeg' }), { timeoutMs: 40 })
    } catch (e) {
      expect((e as ImagePrepareError).code).toBe('timeout')
      expect(imagePrepareErrorMessage(e)).toMatch(/فشرده‌سازی/)
    }
  })

  it('rejects non-images', async () => {
    await expect(
      prepareUploadImage(new File(['%PDF'], 'scan.pdf', { type: 'application/pdf' }))
    ).rejects.toMatchObject({ code: 'unsupported' })
  })

  it('compressImage remains a non-throwing wrapper', async () => {
    installCanvasMocks({ width: 500, height: 400 })
    const out = await compressImage(new File(['x'], 'c.jpg', { type: 'image/jpeg' }), 800, 0.8)
    expect(out.type).toMatch(/image\/(webp|jpeg)/)
  })
})
