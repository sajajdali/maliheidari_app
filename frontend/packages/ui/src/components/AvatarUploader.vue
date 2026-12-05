<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import ClientAvatar from './ClientAvatar.vue'
import { imagePrepareErrorMessage, isLikelyImageFile, prepareUploadImage } from '../utils/image'

const props = withDefaults(
  defineProps<{
    src?: string | null
    name?: string | null
    size?: number
    /** Uploads the cropped square image; call onProgress(0..100) while sending. */
    uploader: (blob: Blob, onProgress: (pct: number) => void) => Promise<void>
    remover?: (() => Promise<void>) | null
    editable?: boolean
    label?: string
  }>(),
  { src: null, name: '', size: 112, remover: null, editable: true, label: 'عکس پروفایل' }
)

const emit = defineEmits<{ error: [message: string]; done: [] }>()

const STAGE = 280
const OUT = 640

const input = ref<HTMLInputElement | null>(null)
const dragOver = ref(false)
const cropping = ref(false)
const menuOpen = ref(false)
const uploading = ref(false)
const preparing = ref(false)
const progress = ref(0)
const justSaved = ref(false)
const errorMsg = ref('')
const localPreview = ref<string | null>(null)

// crop state
const srcUrl = ref<string | null>(null)
const natW = ref(0)
const natH = ref(0)
const zoom = ref(1)
const offX = ref(0)
const offY = ref(0)
let imgEl: HTMLImageElement | null = null
let drag: { id: number; x: number; y: number; ox: number; oy: number } | null = null

const shown = computed(() => localPreview.value || props.src)
const baseScale = computed(() => (natW.value && natH.value ? STAGE / Math.min(natW.value, natH.value) : 1))
const scale = computed(() => baseScale.value * zoom.value)
const imgStyle = computed(() => {
  const w = natW.value * scale.value
  const h = natH.value * scale.value
  return {
    width: `${w}px`,
    height: `${h}px`,
    left: `${STAGE / 2 + offX.value - w / 2}px`,
    top: `${STAGE / 2 + offY.value - h / 2}px`,
  }
})
const ringDash = computed(() => {
  const c = 2 * Math.PI * 48
  return `${((progress.value / 100) * c).toFixed(1)} ${c.toFixed(1)}`
})

function clamp() {
  const mx = Math.max(0, (natW.value * scale.value - STAGE) / 2)
  const my = Math.max(0, (natH.value * scale.value - STAGE) / 2)
  offX.value = Math.min(mx, Math.max(-mx, offX.value))
  offY.value = Math.min(my, Math.max(-my, offY.value))
}

function pick() {
  if (!props.editable || uploading.value || preparing.value) return
  menuOpen.value = false
  input.value?.click()
}

function onAvatarClick() {
  if (!props.editable || uploading.value || preparing.value) return
  if (shown.value) menuOpen.value = !menuOpen.value
  else pick()
}

function onFile(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  ;(ev.target as HTMLInputElement).value = ''
  if (f) openCropper(f)
}

function onDrop(ev: DragEvent) {
  dragOver.value = false
  if (!props.editable) return
  const f = ev.dataTransfer?.files?.[0]
  if (f) openCropper(f)
}

async function openCropper(file: File) {
  errorMsg.value = ''
  if (!isLikelyImageFile(file)) {
    fail('فقط فایل عکس قابل انتخاب است.')
    return
  }
  if (file.size > 25 * 1024 * 1024) {
    fail('حجم عکس بیشتر از ۲۵ مگابایت است.')
    return
  }
  preparing.value = true
  try {
    // HEIC + EXIF fix before crop; keep enough resolution for a clean 640px square.
    const ready = await prepareUploadImage(file, { preset: 'avatar', maxLongEdge: 1600, quality: 0.9 })
    const url = URL.createObjectURL(ready)
    const img = new Image()
    await new Promise<void>((resolve, reject) => {
      img.onload = () => resolve()
      img.onerror = () => reject(new Error('decode'))
      img.src = url
    })
    imgEl = img
    natW.value = img.naturalWidth
    natH.value = img.naturalHeight
    zoom.value = 1
    offX.value = 0
    offY.value = 0
    if (srcUrl.value) URL.revokeObjectURL(srcUrl.value)
    srcUrl.value = url
    cropping.value = true
    await nextTick()
    document.getElementById('hc-crop-stage')?.focus()
  } catch (err) {
    fail(imagePrepareErrorMessage(err))
  } finally {
    preparing.value = false
  }
}

function rotate() {
  if (!imgEl) return
  const c = document.createElement('canvas')
  c.width = imgEl.naturalHeight
  c.height = imgEl.naturalWidth
  const ctx = c.getContext('2d')
  if (!ctx) return
  ctx.translate(c.width / 2, c.height / 2)
  ctx.rotate(Math.PI / 2)
  ctx.drawImage(imgEl, -imgEl.naturalWidth / 2, -imgEl.naturalHeight / 2)
  c.toBlob((b) => {
    if (!b) return
    const url = URL.createObjectURL(b)
    const img = new Image()
    img.onload = () => {
      imgEl = img
      natW.value = img.naturalWidth
      natH.value = img.naturalHeight
      offX.value = 0
      offY.value = 0
      if (srcUrl.value) URL.revokeObjectURL(srcUrl.value)
      srcUrl.value = url
    }
    img.src = url
  }, 'image/png')
}

function onPointerDown(ev: PointerEvent) {
  ;(ev.currentTarget as HTMLElement).setPointerCapture(ev.pointerId)
  drag = { id: ev.pointerId, x: ev.clientX, y: ev.clientY, ox: offX.value, oy: offY.value }
}
function onPointerMove(ev: PointerEvent) {
  if (!drag || drag.id !== ev.pointerId) return
  offX.value = drag.ox + (ev.clientX - drag.x)
  offY.value = drag.oy + (ev.clientY - drag.y)
  clamp()
}
function onPointerUp() {
  drag = null
}
function onWheel(ev: WheelEvent) {
  ev.preventDefault()
  setZoom(zoom.value + (ev.deltaY < 0 ? 0.08 : -0.08))
}
function setZoom(z: number) {
  zoom.value = Math.min(4, Math.max(1, +z.toFixed(2)))
  clamp()
}
function onStageKey(ev: KeyboardEvent) {
  const step = ev.shiftKey ? 20 : 6
  if (ev.key === 'ArrowLeft') offX.value -= step
  else if (ev.key === 'ArrowRight') offX.value += step
  else if (ev.key === 'ArrowUp') offY.value -= step
  else if (ev.key === 'ArrowDown') offY.value += step
  else if (ev.key === '+' || ev.key === '=') return setZoom(zoom.value + 0.1)
  else if (ev.key === '-') return setZoom(zoom.value - 0.1)
  else if (ev.key === 'Enter') return save()
  else if (ev.key === 'Escape') return cancel()
  else return
  ev.preventDefault()
  clamp()
}

function cancel() {
  cropping.value = false
  if (srcUrl.value) URL.revokeObjectURL(srcUrl.value)
  srcUrl.value = null
  imgEl = null
}

function renderCrop(): Promise<Blob | null> {
  return new Promise((resolve) => {
    if (!imgEl) return resolve(null)
    const c = document.createElement('canvas')
    c.width = OUT
    c.height = OUT
    const ctx = c.getContext('2d')
    if (!ctx) return resolve(null)
    const k = OUT / STAGE
    const w = natW.value * scale.value
    const h = natH.value * scale.value
    ctx.imageSmoothingQuality = 'high'
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, OUT, OUT)
    ctx.drawImage(imgEl, (STAGE / 2 + offX.value - w / 2) * k, (STAGE / 2 + offY.value - h / 2) * k, w * k, h * k)
    c.toBlob(
      (b) => {
        if (b && b.type === 'image/webp') return resolve(b)
        c.toBlob((j) => resolve(j), 'image/jpeg', 0.9)
      },
      'image/webp',
      0.9
    )
  })
}

async function save() {
  const blob = await renderCrop()
  if (!blob) return fail('برش عکس انجام نشد.')
  const preview = URL.createObjectURL(blob)
  cancel()
  if (localPreview.value) URL.revokeObjectURL(localPreview.value)
  localPreview.value = preview
  uploading.value = true
  progress.value = 2
  try {
    await props.uploader(blob, (p) => {
      progress.value = Math.max(progress.value, Math.min(99, Math.round(p)))
    })
    progress.value = 100
    justSaved.value = true
    emit('done')
    setTimeout(() => (justSaved.value = false), 1800)
  } catch (e: any) {
    URL.revokeObjectURL(preview)
    localPreview.value = null
    fail(e?.response?.data?.message || 'آپلود عکس انجام نشد. دوباره تلاش کنید.')
  } finally {
    setTimeout(() => {
      uploading.value = false
      progress.value = 0
    }, 350)
  }
}

async function removePhoto() {
  menuOpen.value = false
  if (!props.remover) return
  uploading.value = true
  try {
    await props.remover()
    if (localPreview.value) URL.revokeObjectURL(localPreview.value)
    localPreview.value = null
    emit('done')
  } catch (e: any) {
    fail(e?.response?.data?.message || 'حذف عکس انجام نشد.')
  } finally {
    uploading.value = false
  }
}

function fail(msg: string) {
  errorMsg.value = msg
  emit('error', msg)
  setTimeout(() => {
    if (errorMsg.value === msg) errorMsg.value = ''
  }, 5000)
}

const root = ref<HTMLElement | null>(null)
function onDocClick(ev: MouseEvent) {
  if (menuOpen.value && root.value && !root.value.contains(ev.target as Node)) menuOpen.value = false
}
onMounted(() => document.addEventListener('click', onDocClick))

onBeforeUnmount(() => {
  document.removeEventListener('click', onDocClick)
  if (srcUrl.value) URL.revokeObjectURL(srcUrl.value)
  if (localPreview.value) URL.revokeObjectURL(localPreview.value)
})
</script>

<template>
  <div ref="root" class="hc-up" :style="{ '--sz': size + 'px' }">
    <div
      class="hc-up-av"
      :class="{ drag: dragOver, busy: uploading || preparing, saved: justSaved, editable }"
      @dragover.prevent="editable && (dragOver = true)"
      @dragleave="dragOver = false"
      @drop.prevent="onDrop"
    >
      <button
        type="button"
        class="hc-up-btn"
        :disabled="!editable || uploading || preparing"
        :aria-label="shown ? `تغییر ${label}` : `افزودن ${label}`"
        :aria-expanded="shown ? menuOpen : undefined"
        @click="onAvatarClick"
      >
        <ClientAvatar :src="shown" :name="name" :size="size" />
        <span v-if="editable && !uploading && !preparing" class="hc-up-hover" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.5" /></svg>
          {{ shown ? 'تغییر عکس' : 'افزودن عکس' }}
        </span>
      </button>

      <svg v-if="uploading" class="hc-up-ring" viewBox="0 0 104 104" aria-hidden="true">
        <circle cx="52" cy="52" r="48" fill="none" stroke="rgb(255 255 255 / 0.6)" stroke-width="4" />
        <circle cx="52" cy="52" r="48" fill="none" stroke="#c9a25a" stroke-width="4" stroke-linecap="round" :stroke-dasharray="ringDash" transform="rotate(-90 52 52)" />
      </svg>
      <span v-if="preparing" class="hc-up-pct" role="status">…</span>
      <span v-else-if="uploading" class="hc-up-pct" role="status">{{ progress < 100 ? `${progress.toLocaleString('fa-IR')}٪` : '' }}</span>

      <span v-if="editable && !uploading" class="hc-up-badge" :class="{ ok: justSaved }" aria-hidden="true">
        <svg v-if="justSaved" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
        <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.2" /></svg>
      </span>

      <div v-if="menuOpen" class="hc-up-menu" role="menu">
        <button type="button" role="menuitem" @click="pick">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.5" /></svg>
          انتخاب عکس جدید
        </button>
        <button v-if="remover && shown" type="button" role="menuitem" class="danger" @click="removePhoto">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3" /></svg>
          حذف عکس
        </button>
      </div>
    </div>

    <p v-if="preparing" class="hc-up-err" role="status" style="color: #14553f">در حال فشرده‌سازی عکس…</p>
    <p v-else-if="errorMsg" class="hc-up-err" role="alert">{{ errorMsg }}</p>
    <input ref="input" type="file" accept="image/*,.heic,.heif" class="hc-up-input" tabindex="-1" aria-hidden="true" @change="onFile" />

    <Teleport to="body">
      <div v-if="cropping" class="hc-crop-back" dir="rtl" @click.self="cancel">
        <div class="hc-crop" role="dialog" aria-modal="true" aria-labelledby="hc-crop-title">
          <header class="hc-crop-hd">
            <h2 id="hc-crop-title">تنظیم {{ label }}</h2>
            <button type="button" class="hc-x" aria-label="بستن" @click="cancel">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
            </button>
          </header>
          <p class="hc-crop-hint">عکس را بکشید تا صورت وسط دایره بیفتد؛ با نوار پایین بزرگ‌نمایی کنید.</p>

          <div
            id="hc-crop-stage"
            class="hc-stage"
            dir="ltr"
            tabindex="0"
            role="group"
            aria-label="محدودهٔ برش عکس؛ با کلیدهای جهت جابه‌جا کنید"
            :style="{ width: STAGE + 'px', height: STAGE + 'px' }"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
            @wheel="onWheel"
            @keydown="onStageKey"
          >
            <img v-if="srcUrl" :src="srcUrl" alt="" draggable="false" :style="imgStyle" />
            <span class="hc-mask" aria-hidden="true" />
            <span class="hc-grid" aria-hidden="true" />
          </div>

          <div class="hc-tools">
            <button type="button" class="hc-ico" aria-label="کوچک‌نمایی" @click="setZoom(zoom - 0.2)">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M5 12h14" /></svg>
            </button>
            <label class="hc-zoom">
              <span class="sr">بزرگ‌نمایی</span>
              <input type="range" min="1" max="4" step="0.01" :value="zoom" dir="ltr" @input="setZoom(+($event.target as HTMLInputElement).value)" />
            </label>
            <button type="button" class="hc-ico" aria-label="بزرگ‌نمایی" @click="setZoom(zoom + 0.2)">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
            </button>
            <button type="button" class="hc-ico" aria-label="چرخاندن ۹۰ درجه" @click="rotate">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 11a8 8 0 1 0-2.3 5.7" /><path d="M20 4v7h-7" /></svg>
            </button>
          </div>

          <footer class="hc-crop-ft">
            <button type="button" class="hc-b ghost" @click="cancel">انصراف</button>
            <button type="button" class="hc-b pri" @click="save">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
              ذخیرهٔ عکس
            </button>
          </footer>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.hc-up { position: relative; display: inline-flex; flex-direction: column; align-items: center; gap: 6px; }
.hc-up-av { position: relative; width: var(--sz); height: var(--sz); border-radius: 50%; }
.hc-up-av::before { content: ''; position: absolute; inset: -5px; border-radius: 50%; background: conic-gradient(from 200deg, #f3dfaa, #c9a25a, #8a6a32, #f3dfaa); z-index: 0; }
.hc-up-av::after { content: ''; position: absolute; inset: -2px; border-radius: 50%; background: #ffffff; z-index: 0; }
.hc-up-btn { position: relative; z-index: 1; width: 100%; height: 100%; padding: 0; border: 0; border-radius: 50%; overflow: hidden; background: none; cursor: pointer; display: block; }
.hc-up-btn:disabled { cursor: default; }
.hc-up-btn:focus-visible { outline: 3px solid #1b6e52; outline-offset: 5px; }
.hc-up-hover { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; color: #ffffff; font: 800 11.5px/1 Vazirmatn, sans-serif; background: rgb(13 42 33 / 0.55); opacity: 0; transition: opacity 0.2s; border-radius: 50%; }
.editable .hc-up-btn:hover .hc-up-hover, .hc-up-av.drag .hc-up-hover { opacity: 1; }
.hc-up-av.drag::before { background: conic-gradient(#1b6e52, #6fcf9f, #1b6e52); }
.hc-up-av.busy .hc-up-btn { filter: saturate(0.6) brightness(0.85); }
.hc-up-ring { position: absolute; inset: -7px; width: calc(100% + 14px); height: calc(100% + 14px); z-index: 2; pointer-events: none; }
.hc-up-ring circle:last-child { transition: stroke-dasharray 0.25s; }
.hc-up-pct { position: absolute; inset: 0; z-index: 3; display: grid; place-items: center; color: #ffffff; font: 900 15px/1 Vazirmatn, sans-serif; text-shadow: 0 1px 6px rgb(0 0 0 / 0.4); pointer-events: none; }
.hc-up-badge { position: absolute; z-index: 3; bottom: 2px; left: 2px; width: 32px; height: 32px; border-radius: 50%; display: grid; place-items: center; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 0 0 3px #ffffff, 0 8px 16px -6px rgb(15 74 55 / 0.7); pointer-events: none; transition: transform 0.25s; }
.hc-up-badge.ok { background: #1f8a5f; transform: scale(1.12); }
.hc-up-av.saved .hc-up-btn { animation: hc-pop 0.5s ease; }
@keyframes hc-pop { 50% { transform: scale(1.05); } }
.hc-up-menu { position: absolute; z-index: 20; top: calc(100% + 10px); right: 50%; transform: translateX(50%); min-width: 170px; padding: 6px; border-radius: 12px; background: #ffffff; box-shadow: 0 18px 40px -14px rgb(13 42 33 / 0.45), 0 0 0 1px rgb(13 42 33 / 0.06); display: flex; flex-direction: column; }
.hc-up-menu button { display: flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 12px; border: 0; border-radius: 8px; background: none; cursor: pointer; font: 700 13px/1 Vazirmatn, sans-serif; color: #0d2a21; text-align: right; }
.hc-up-menu button:hover { background: rgb(13 42 33 / 0.05); }
.hc-up-menu button.danger { color: #b0321f; }
.hc-up-err { margin: 4px 0 0; max-width: 240px; text-align: center; font: 700 12px/1.6 Vazirmatn, sans-serif; color: #b0321f; }
.hc-up-input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }

.hc-crop-back { position: fixed; inset: 0; z-index: 1000; display: grid; place-items: center; padding: 16px; background: rgb(8 24 19 / 0.55); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); animation: hc-fade 0.2s ease; }
.hc-crop { width: min(100%, 360px); border-radius: 22px; padding: 18px; background: linear-gradient(160deg, #ffffff, #f6f3ec); box-shadow: 0 40px 80px -30px rgb(0 0 0 / 0.5); display: flex; flex-direction: column; align-items: center; gap: 12px; font-family: Vazirmatn, sans-serif; color: #0d2a21; animation: hc-rise 0.3s cubic-bezier(0.2, 0.9, 0.3, 1.1); }
@keyframes hc-fade { from { opacity: 0; } }
@keyframes hc-rise { from { opacity: 0; transform: translateY(16px) scale(0.97); } }
.hc-crop-hd { width: 100%; display: flex; align-items: center; justify-content: space-between; }
.hc-crop-hd h2 { margin: 0; font-size: 16px; font-weight: 900; }
.hc-x { width: 36px; height: 36px; border-radius: 10px; border: 0; background: rgb(13 42 33 / 0.06); color: #0d2a21; display: grid; place-items: center; cursor: pointer; }
.hc-crop-hint { margin: 0; font-size: 12px; font-weight: 600; color: #5d6a63; text-align: center; line-height: 1.7; }
.hc-stage { position: relative; overflow: hidden; border-radius: 18px; background: #1a1f1c; cursor: grab; touch-action: none; user-select: none; max-width: 100%; }
.hc-stage:active { cursor: grabbing; }
.hc-stage:focus-visible { outline: 3px solid #c9a25a; outline-offset: 3px; }
.hc-stage img { position: absolute; max-width: none; pointer-events: none; user-select: none; }
.hc-mask { position: absolute; inset: 0; border-radius: 50%; box-shadow: 0 0 0 999px rgb(10 16 13 / 0.58); pointer-events: none; outline: 2px solid rgb(255 255 255 / 0.85); outline-offset: -2px; }
.hc-grid { position: absolute; inset: 0; border-radius: 50%; pointer-events: none; background:
  linear-gradient(rgb(255 255 255 / 0.18), rgb(255 255 255 / 0.18)) 33.33% 0 / 1px 100% no-repeat,
  linear-gradient(rgb(255 255 255 / 0.18), rgb(255 255 255 / 0.18)) 66.66% 0 / 1px 100% no-repeat,
  linear-gradient(rgb(255 255 255 / 0.18), rgb(255 255 255 / 0.18)) 0 33.33% / 100% 1px no-repeat,
  linear-gradient(rgb(255 255 255 / 0.18), rgb(255 255 255 / 0.18)) 0 66.66% / 100% 1px no-repeat; opacity: 0; transition: opacity 0.2s; }
.hc-stage:active .hc-grid { opacity: 1; }
.hc-tools { width: 100%; display: flex; align-items: center; gap: 8px; }
.hc-ico { width: 38px; height: 38px; flex: 0 0 auto; border-radius: 10px; border: 1px solid rgb(13 42 33 / 0.1); background: #ffffff; color: #0d2a21; display: grid; place-items: center; cursor: pointer; }
.hc-zoom { flex: 1 1 auto; display: flex; }
.hc-zoom input { width: 100%; accent-color: #1b6e52; height: 28px; }
.sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
.hc-crop-ft { width: 100%; display: flex; gap: 8px; }
.hc-b { flex: 1; min-height: 46px; border-radius: 12px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 14px/1 Vazirmatn, sans-serif; }
.hc-b.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 12px 24px -12px rgb(15 74 55 / 0.8); flex: 1.6; }
.hc-b.ghost { color: #0d2a21; background: rgb(13 42 33 / 0.06); }
</style>
