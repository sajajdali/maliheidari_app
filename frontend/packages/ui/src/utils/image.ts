/**
 * Browser-side image prepare for FormData uploads (food / InBody AI, chat, avatars, covers).
 * Decodes common formats + HEIC/HEIF, fixes EXIF orientation, downscales, encodes WebP (JPEG fallback).
 */

export type ImageUploadPreset = 'food' | 'inbody' | 'chat' | 'avatar' | 'progress' | 'cover'

export interface ImageUploadPresetConfig {
  /** Max length of the longer edge in pixels. */
  maxLongEdge: number
  /** WebP quality 0–1. */
  quality: number
  /** JPEG fallback quality 0–1. */
  jpegQuality: number
}

/** Sensible defaults: ~1600 for AI/food/InBody/progress/cover; ~800 for chat/avatars. */
export const IMAGE_UPLOAD_PRESETS: Record<ImageUploadPreset, ImageUploadPresetConfig> = {
  food: { maxLongEdge: 1600, quality: 0.8, jpegQuality: 0.85 },
  inbody: { maxLongEdge: 1600, quality: 0.8, jpegQuality: 0.85 },
  progress: { maxLongEdge: 1600, quality: 0.8, jpegQuality: 0.85 },
  cover: { maxLongEdge: 1600, quality: 0.8, jpegQuality: 0.85 },
  chat: { maxLongEdge: 800, quality: 0.8, jpegQuality: 0.85 },
  avatar: { maxLongEdge: 800, quality: 0.8, jpegQuality: 0.85 },
}

export type ImagePrepareErrorCode = 'timeout' | 'decode' | 'encode' | 'unsupported' | 'heic' | 'empty'

export class ImagePrepareError extends Error {
  readonly code: ImagePrepareErrorCode

  constructor(code: ImagePrepareErrorCode, message: string) {
    super(message)
    this.name = 'ImagePrepareError'
    this.code = code
  }
}

export interface PrepareUploadImageOptions {
  /** Named preset; overridden by maxLongEdge / quality when set. */
  preset?: ImageUploadPreset
  maxLongEdge?: number
  quality?: number
  jpegQuality?: number
  /** Abort if decode+encode exceeds this (default 25s). */
  timeoutMs?: number
  /** Optional progress hook: 'heic' | 'decode' | 'encode' | 'done'. */
  onProgress?: (stage: PrepareUploadStage) => void
}

export type PrepareUploadStage = 'heic' | 'decode' | 'encode' | 'done'

const DEFAULT_TIMEOUT_MS = 25_000
const HEIC_RE = /\.(heic|heif|hif)$/i
const IMAGE_EXT_RE = /\.(jpe?g|png|webp|gif|bmp|avif|heic|heif|hif)$/i

const FA = {
  empty: 'فایلی انتخاب نشده است.',
  unsupported: 'این نوع فایل تصویر نیست. لطفاً عکس انتخاب کنید.',
  heic: 'تبدیل عکس آیفون (HEIC) ممکن نشد. لطفاً از تنظیمات گوشی فرمت JPG را فعال کنید یا عکس را به‌صورت JPG ذخیره کنید.',
  decode: 'باز کردن عکس ممکن نشد. لطفاً فایل دیگری انتخاب کنید.',
  encode: 'فشرده‌سازی عکس ممکن نشد. لطفاً دوباره تلاش کنید.',
  timeout: 'فشرده‌سازی عکس بیش از حد طول کشید. لطفاً عکس کوچک‌تری انتخاب کنید یا دوباره تلاش کنید.',
} as const

export function isLikelyImageFile(file: File | Blob, nameHint = ''): boolean {
  const type = (file.type || '').toLowerCase()
  if (type.startsWith('image/')) return true
  if (type === 'application/octet-stream' || type === '') {
    const name = (file instanceof File ? file.name : nameHint) || ''
    return IMAGE_EXT_RE.test(name)
  }
  return false
}

export function isHeicLike(file: File | Blob, nameHint = ''): boolean {
  const type = (file.type || '').toLowerCase()
  if (type.includes('heic') || type.includes('heif')) return true
  const name = (file instanceof File ? file.name : nameHint) || ''
  return HEIC_RE.test(name)
}

export function imagePrepareErrorMessage(err: unknown): string {
  if (err instanceof ImagePrepareError) return err.message
  if (err instanceof Error && err.message) return err.message
  return FA.encode
}

function resolveConfig(options: PrepareUploadImageOptions = {}): Required<
  Pick<ImageUploadPresetConfig, 'maxLongEdge' | 'quality' | 'jpegQuality'>
> & { timeoutMs: number } {
  const base = IMAGE_UPLOAD_PRESETS[options.preset || 'food']
  return {
    maxLongEdge: options.maxLongEdge ?? base.maxLongEdge,
    quality: options.quality ?? base.quality,
    jpegQuality: options.jpegQuality ?? base.jpegQuality,
    timeoutMs: options.timeoutMs ?? DEFAULT_TIMEOUT_MS,
  }
}

function withTimeout<T>(promise: Promise<T>, ms: number): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const timer = window.setTimeout(() => {
      reject(new ImagePrepareError('timeout', FA.timeout))
    }, ms)
    promise.then(
      (v) => {
        window.clearTimeout(timer)
        resolve(v)
      },
      (e) => {
        window.clearTimeout(timer)
        reject(e)
      }
    )
  })
}

async function decodeHeic(file: Blob): Promise<Blob> {
  try {
    const mod = await import('heic2any')
    const heic2any = (mod as unknown as { default?: (o: { blob: Blob; toType?: string; quality?: number }) => Promise<Blob | Blob[]> })
      .default
    if (typeof heic2any !== 'function') throw new Error('missing heic2any')
    const result = await heic2any({ blob: file, toType: 'image/jpeg', quality: 0.92 })
    const out = Array.isArray(result) ? result[0] : result
    if (!(out instanceof Blob)) throw new Error('empty')
    return out
  } catch (err) {
    if (err instanceof ImagePrepareError) throw err
    throw new ImagePrepareError('heic', FA.heic)
  }
}

async function bitmapFromBlob(blob: Blob): Promise<ImageBitmap> {
  if (typeof createImageBitmap === 'function') {
    try {
      // imageOrientation: from-image applies EXIF rotation (esp. iPhone).
      return await createImageBitmap(blob, { imageOrientation: 'from-image' } as ImageBitmapOptions)
    } catch {
      try {
        return await createImageBitmap(blob)
      } catch {
        /* fall through to <img> */
      }
    }
  }
  return loadViaImageElement(blob)
}

function loadViaImageElement(blob: Blob): Promise<ImageBitmap> {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(blob)
    const img = new Image()
    img.onload = async () => {
      try {
        if (typeof createImageBitmap === 'function') {
          resolve(await createImageBitmap(img))
          return
        }
        // Extremely old environments without createImageBitmap: synthesize a bitmap-like object.
        const w = img.naturalWidth || img.width
        const h = img.naturalHeight || img.height
        const fake = {
          width: w,
          height: h,
          close() {},
          // used only by drawImage
          __img: img,
        } as unknown as ImageBitmap
        resolve(fake)
      } catch (e) {
        reject(e instanceof ImagePrepareError ? e : new ImagePrepareError('decode', FA.decode))
      } finally {
        URL.revokeObjectURL(url)
      }
    }
    img.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new ImagePrepareError('decode', FA.decode))
    }
    img.src = url
  })
}

function scaledSize(width: number, height: number, maxLongEdge: number): { width: number; height: number } {
  const long = Math.max(width, height)
  if (long <= maxLongEdge || long <= 0) return { width, height }
  const scale = maxLongEdge / long
  return {
    width: Math.max(1, Math.round(width * scale)),
    height: Math.max(1, Math.round(height * scale)),
  }
}

function canvasToBlob(canvas: HTMLCanvasElement, type: string, quality: number): Promise<Blob | null> {
  return new Promise((resolve) => {
    canvas.toBlob((b) => resolve(b), type, quality)
  })
}

async function encodeCanvas(
  canvas: HTMLCanvasElement,
  quality: number,
  jpegQuality: number
): Promise<{ blob: Blob; ext: '.webp' | '.jpg'; mime: 'image/webp' | 'image/jpeg' }> {
  let blob = await canvasToBlob(canvas, 'image/webp', quality)
  if (blob && blob.type === 'image/webp' && blob.size > 0) {
    return { blob, ext: '.webp', mime: 'image/webp' }
  }
  blob = await canvasToBlob(canvas, 'image/jpeg', jpegQuality)
  if (blob && blob.size > 0) {
    return { blob, ext: '.jpg', mime: 'image/jpeg' }
  }
  throw new ImagePrepareError('encode', FA.encode)
}

function outputName(source: File | Blob, ext: '.webp' | '.jpg'): string {
  const base =
    source instanceof File && source.name
      ? source.name.replace(/\.[^./\\]+$/, '') || 'photo'
      : 'photo'
  return `${base}${ext}`
}

async function prepareUploadImageInner(
  file: File | Blob,
  options: PrepareUploadImageOptions
): Promise<File> {
  if (!file || (file instanceof Blob && file.size === 0)) {
    throw new ImagePrepareError('empty', FA.empty)
  }
  if (typeof document === 'undefined') {
    if (file instanceof File) return file
    return new File([file], 'photo.bin', { type: file.type || 'application/octet-stream' })
  }

  const nameHint = file instanceof File ? file.name : ''
  if (!isLikelyImageFile(file, nameHint)) {
    throw new ImagePrepareError('unsupported', FA.unsupported)
  }

  const cfg = resolveConfig(options)
  const report = (stage: PrepareUploadStage) => options.onProgress?.(stage)

  let working: Blob = file
  if (isHeicLike(file, nameHint)) {
    report('heic')
    working = await decodeHeic(file)
  }

  report('decode')
  const bitmap = await bitmapFromBlob(working)
  try {
    const { width, height } = scaledSize(bitmap.width, bitmap.height, cfg.maxLongEdge)
    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    const ctx = canvas.getContext('2d')
    if (!ctx) throw new ImagePrepareError('encode', FA.encode)
    ctx.imageSmoothingEnabled = true
    ctx.imageSmoothingQuality = 'high'
    const source = ((bitmap as unknown as { __img?: CanvasImageSource }).__img || bitmap) as CanvasImageSource
    ctx.drawImage(source, 0, 0, width, height)

    report('encode')
    const encoded = await encodeCanvas(canvas, cfg.quality, cfg.jpegQuality)
    const name = outputName(file, encoded.ext)
    report('done')
    return new File([encoded.blob], name, { type: encoded.mime, lastModified: Date.now() })
  } finally {
    bitmap.close?.()
  }
}

/**
 * Decode → EXIF-orient → downscale → WebP (JPEG fallback). Throws ImagePrepareError with Persian message.
 */
export async function prepareUploadImage(
  file: File | Blob,
  options: PrepareUploadImageOptions = {}
): Promise<File> {
  const { timeoutMs } = resolveConfig(options)
  try {
    return await withTimeout(prepareUploadImageInner(file, options), timeoutMs)
  } catch (err) {
    if (err instanceof ImagePrepareError) throw err
    throw new ImagePrepareError('decode', FA.decode)
  }
}

/**
 * Back-compat wrapper used by chat / InBody call sites.
 * Prefer `prepareUploadImage` with a `preset` for new code.
 */
export async function compressImage(
  file: File,
  maxDimension = 1440,
  quality = 0.82
): Promise<File> {
  try {
    return await prepareUploadImage(file, {
      maxLongEdge: maxDimension,
      quality,
      jpegQuality: 0.85,
      preset: maxDimension <= 900 ? 'chat' : 'food',
    })
  } catch {
    // Legacy callers often swallowed errors by returning the original file.
    return file
  }
}
