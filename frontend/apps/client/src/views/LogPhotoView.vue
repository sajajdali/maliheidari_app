<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { ConfirmModal, formatNumber, imagePrepareErrorMessage, prepareUploadImage, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import PastDayConfirmModal from '../components/PastDayConfirmModal.vue'
import { evaluateLogDay, isPastLogDay, pastDayConfirmCopy } from '../utils/programDay'
import { beginMediaCapture, endMediaCapture, goAppBack, isMediaCaptureActive } from '../utils/navigation'
import {
  clearLogPhotoDraft,
  isLogPhotoDraftDirty,
  loadLogPhotoDraft,
  saveLogPhotoDraft,
  type LogPhotoPhase,
} from '../utils/logPhotoDraft'

interface EditableItem {
  name: string
  unit: string
  recommended_qty: number
  seen_qty: number
  qty: number
  kcal_per_unit: number
  protein_per_unit: number
  carbs_per_unit: number
  fat_per_unit: number
  fiber_per_unit: number
  free?: boolean
}

const route = useRoute()
const router = useRouter()
const toast = useClientToastStore()

const phase = ref<LogPhotoPhase>('name')
const mealSlotId = ref<number | null>(route.query.meal ? Number(route.query.meal) : null)
const mealName = ref('ناهار')
const day = ref(String(route.query.day || ''))
const today = ref('')
const remainingBefore = ref(640)

const draft = ref('')
const quickFoods = ['قیمه', 'قورمه‌سبزی', 'چلو مرغ', 'ماکارونی']
const selectedFile = ref<File | null>(null)
const previewUrl = ref<string | null>(null)
const flash = ref(false)
const compressing = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const cameraInput = ref<HTMLInputElement | null>(null)

const logId = ref<number | null>(null)
const detectedTitle = ref('')
const seenKcal = ref(0)
const items = ref<EditableItem[]>([])
const fixed = ref(false)
const isSimulated = ref(false)
const realName = ref('')
const note = ref('')
const pastDayPrompt = ref<{ title: string; body: string } | null>(null)
const pastDayAcked = ref(false)
const saving = ref(false)
const leavePromptOpen = ref(false)
const allowLeave = ref(false)
let pendingPastAction: (() => void) | null = null
let pendingLeaveConfirm: ((ok: boolean) => void) | null = null
let persistTimer: ReturnType<typeof setTimeout> | null = null
let restoredDraft = false

const isDirty = computed(() =>
  isLogPhotoDraftDirty({
    phase: phase.value,
    draft: draft.value,
    hasFile: Boolean(selectedFile.value),
  })
)

const isBusyUpload = computed(() => phase.value === 'scan' || compressing.value || saving.value)

function revokePreview() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = null
  }
}

function snapshotMeta() {
  return {
    phase: phase.value === 'scan' ? ('cam' as LogPhotoPhase) : phase.value,
    draft: draft.value,
    mealSlotId: mealSlotId.value,
    mealName: mealName.value,
    day: day.value,
    remainingBefore: remainingBefore.value,
    realName: realName.value,
    note: note.value,
    logId: logId.value,
    detectedTitle: detectedTitle.value,
    seenKcal: seenKcal.value,
    items: items.value,
    fixed: fixed.value,
    isSimulated: isSimulated.value,
    pastDayAcked: pastDayAcked.value,
  }
}

async function persistDraft() {
  if (!isDirty.value && !selectedFile.value) return
  await saveLogPhotoDraft(snapshotMeta(), selectedFile.value)
}

function schedulePersist() {
  if (persistTimer) clearTimeout(persistTimer)
  persistTimer = setTimeout(() => {
    void persistDraft()
  }, 280)
}

watch(
  [phase, draft, realName, note, items, logId, detectedTitle, selectedFile],
  () => schedulePersist(),
  { deep: true }
)

function onVisibilityPersist() {
  // Persist only — never navigate or clear draft on visibility/pagehide.
  // iOS fires these when opening the camera/gallery sheet.
  if (document.visibilityState === 'hidden') {
    void persistDraft()
    return
  }
  // Returning from camera/gallery: keep capture grace so late popstate cannot soft-land away.
  if (isMediaCaptureActive()) {
    endMediaCapture({ graceMs: 1500 })
  }
}

function onPageHide() {
  void persistDraft()
}

function onPageShow() {
  if (isMediaCaptureActive()) {
    endMediaCapture({ graceMs: 1500 })
  }
}

function onWindowFocus() {
  if (isMediaCaptureActive()) {
    endMediaCapture({ graceMs: 1200 })
  }
}

function onBeforeUnload(ev: BeforeUnloadEvent) {
  if (!isDirty.value && !isBusyUpload.value) return
  void persistDraft()
  ev.preventDefault()
  ev.returnValue = ''
}

function askLeaveConfirm(): Promise<boolean> {
  if (allowLeave.value) return Promise.resolve(true)
  if (isMediaCaptureActive()) return Promise.resolve(false)
  if (!isDirty.value && !isBusyUpload.value) return Promise.resolve(true)
  leavePromptOpen.value = true
  return new Promise((resolve) => {
    pendingLeaveConfirm = resolve
  })
}

function acceptLeave() {
  if (isMediaCaptureActive()) {
    cancelLeave()
    return
  }
  leavePromptOpen.value = false
  allowLeave.value = true
  pendingLeaveConfirm?.(true)
  pendingLeaveConfirm = null
}

function cancelLeave() {
  leavePromptOpen.value = false
  pendingLeaveConfirm?.(false)
  pendingLeaveConfirm = null
}

onBeforeRouteLeave(async () => {
  // Hard-block while OS camera/gallery is open (iOS history pop / PWA soft-land).
  if (isMediaCaptureActive()) {
    void persistDraft()
    return false
  }
  if (allowLeave.value) return true
  if (isBusyUpload.value) {
    const ok = await askLeaveConfirm()
    if (!ok) return false
  } else if (isDirty.value) {
    const ok = await askLeaveConfirm()
    if (!ok) return false
  }
  await persistDraft()
  return true
})

async function exitFlow() {
  const ok = await askLeaveConfirm()
  if (!ok) return
  await persistDraft()
  allowLeave.value = true
  goAppBack(router, '/log')
}

function goBackStep() {
  if (phase.value === 'cam') {
    phase.value = 'name'
    return
  }
  if (phase.value === 'result' || phase.value === 'fix') {
    phase.value = selectedFile.value ? 'cam' : 'name'
    return
  }
  if (phase.value === 'scan') {
    // Don't abort an in-flight upload with a casual back — confirm first.
    void exitFlow()
    return
  }
  void exitFlow()
}

onMounted(async () => {
  window.addEventListener('pagehide', onPageHide)
  window.addEventListener('pageshow', onPageShow)
  window.addEventListener('focus', onWindowFocus)
  document.addEventListener('visibilitychange', onVisibilityPersist)
  window.addEventListener('beforeunload', onBeforeUnload)

  try {
    const saved = await loadLogPhotoDraft()
    if (saved?.meta) {
      const m = saved.meta
      restoredDraft = true
      phase.value = m.phase === 'scan' ? 'cam' : m.phase
      draft.value = m.draft || ''
      if (m.mealSlotId != null) mealSlotId.value = m.mealSlotId
      if (m.mealName) mealName.value = m.mealName
      if (m.day) day.value = m.day
      remainingBefore.value = m.remainingBefore || remainingBefore.value
      realName.value = m.realName || ''
      note.value = m.note || ''
      logId.value = m.logId
      detectedTitle.value = m.detectedTitle || ''
      seenKcal.value = m.seenKcal || 0
      items.value = m.items || []
      fixed.value = Boolean(m.fixed)
      isSimulated.value = Boolean(m.isSimulated)
      pastDayAcked.value = Boolean(m.pastDayAcked)
      if (saved.file) {
        selectedFile.value = saved.file
        revokePreview()
        previewUrl.value = URL.createObjectURL(saved.file)
      }
      toast.ok('پیش‌نویس ثبت عکس بازیابی شد.')
    }
  } catch {}

  try {
    const { data } = await clientApi.get('/home/today', { params: day.value ? { day: day.value } : {} })
    day.value = data.day || day.value
    today.value = data.today || data.day || ''
    remainingBefore.value = Math.max(0, Number(data.summary?.kcal_remaining ?? remainingBefore.value))
    const meals = data.meals || []
    const matched = meals.find((m: any) => m.id === mealSlotId.value) || meals.find((m: any) => m.state === 'due' || m.state === 'missed') || meals[0]
    if (matched) {
      mealSlotId.value = matched.id
      if (!restoredDraft || !mealName.value) mealName.value = matched.name
    }
    const gate = evaluateLogDay({
      day: data.day || day.value,
      today: data.today || data.day,
      startsOn: data.program?.starts_on,
      endsOn: data.program?.ends_on,
    })
    if (!gate.canLog) {
      // Only eject when the program window truly blocks logging — keep draft if we already restored mid-flow.
      toast.error(gate.title)
      if (!restoredDraft && !isDirty.value) {
        allowLeave.value = true
        await clearLogPhotoDraft()
        router.replace('/home')
      }
    }
  } catch {
    // Network blip on mount must not kick the user off the camera screen.
  }
})

onBeforeUnmount(() => {
  if (persistTimer) clearTimeout(persistTimer)
  window.removeEventListener('pagehide', onPageHide)
  window.removeEventListener('pageshow', onPageShow)
  window.removeEventListener('focus', onWindowFocus)
  document.removeEventListener('visibilitychange', onVisibilityPersist)
  window.removeEventListener('beforeunload', onBeforeUnload)
  endMediaCapture({ graceMs: 0 })
  void persistDraft()
  // Keep object URL until next visit restores from IDB; revoke only if leaving without file draft need
  revokePreview()
})

function withPastDayConfirm(action: () => void) {
  if (!isPastLogDay(day.value, today.value) || pastDayAcked.value) {
    action()
    return
  }
  pastDayPrompt.value = pastDayConfirmCopy(day.value)
  pendingPastAction = action
}

function acceptPastDay() {
  pastDayAcked.value = true
  pastDayPrompt.value = null
  const next = pendingPastAction
  pendingPastAction = null
  next?.()
}

function cancelPastDay() {
  pastDayPrompt.value = null
  pendingPastAction = null
}

const lightStep = computed(() => (phase.value === 'name' ? 1 : 3))

function goCam() {
  if (!draft.value.trim()) return
  phase.value = 'cam'
}

function triggerFile(camera = false) {
  // Arm before click so iOS pagehide/popstate cannot soft-land away from /log/photo.
  beginMediaCapture()
  void persistDraft()
  try {
    if (camera) cameraInput.value?.click()
    else fileInput.value?.click()
  } catch {
    endMediaCapture({ graceMs: 800 })
    toast.error('باز کردن دوربین یا گالری ممکن نشد. دوباره تلاش کنید.')
  }
}

async function onFileChange(ev: Event) {
  const input = ev.target as HTMLInputElement
  const f = input.files?.[0]
  input.value = ''
  // Cancelled picker: stay on cam, keep draft, brief grace for late history events.
  if (!f) {
    endMediaCapture({ graceMs: 1500 })
    phase.value = phase.value === 'scan' ? 'cam' : phase.value
    return
  }
  endMediaCapture({ graceMs: 800 })
  compressing.value = true
  phase.value = 'scan'
  try {
    const prepared = await prepareUploadImage(f, { preset: 'food' })
    selectedFile.value = prepared
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = URL.createObjectURL(prepared)
    flash.value = true
    window.setTimeout(() => {
      flash.value = false
      runAnalysis(draft.value.trim(), false)
    }, 260)
  } catch (err) {
    // HEIC/webp/decode failures must toast and stay on camera — never blank-exit the route.
    toast.error(imagePrepareErrorMessage(err))
    phase.value = 'cam'
    void persistDraft()
  } finally {
    compressing.value = false
  }
}

function mapItems(rawItems: any[]): EditableItem[] {
  return (rawItems || []).map((it: any) => {
    const qty = Math.max(0.5, Number(it.amount ?? it.quantity ?? it.qty ?? 1))
    const rec = Math.max(0.5, Number(it.recommended_qty ?? qty))
    const seen = Math.max(0.5, Number(it.seen_qty ?? Math.max(qty, rec)))
    const kcal = Number(it.kcal ?? 120)
    return {
      name: String(it.name || it.name_fa || 'غذا'),
      unit: String(it.unit || it.unit_fa || 'کفگیر'),
      recommended_qty: rec,
      seen_qty: seen,
      qty: rec,
      kcal_per_unit: qty > 0 ? kcal / qty : kcal,
      protein_per_unit: qty > 0 ? Number(it.protein_g || 0) / qty : 0,
      carbs_per_unit: qty > 0 ? Number(it.carbs_g || 0) / qty : 0,
      fat_per_unit: qty > 0 ? Number(it.fat_g || 0) / qty : 0,
      fiber_per_unit: qty > 0 ? Number(it.fiber_g || 0) / qty : 0,
      free: Boolean(it.free),
    }
  })
}

async function runAnalysis(hintText: string, isFixed: boolean) {
  if (!selectedFile.value) {
    toast.error('ابتدا عکس غذا را انتخاب کنید.')
    phase.value = 'cam'
    return
  }
  withPastDayConfirm(() => {
    void doRunAnalysis(hintText, isFixed)
  })
}

async function doRunAnalysis(hintText: string, isFixed: boolean) {
  if (!selectedFile.value) {
    toast.error('ابتدا عکس غذا را انتخاب کنید.')
    phase.value = 'cam'
    return
  }
  phase.value = 'scan'
  fixed.value = false
  try {
    const fd = new FormData()
    fd.append('photo', selectedFile.value)
    if (mealSlotId.value) fd.append('program_meal_id', String(mealSlotId.value))
    if (day.value) fd.append('day', day.value)
    if (hintText) fd.append('caption', hintText)

    const { data } = await clientApi.post('/food-logs/photo', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    const log = data.log || data.food_log || data
    logId.value = log.id
    detectedTitle.value = log.title || hintText
    const mapped = mapItems(log.items || [])
    items.value = mapped
    seenKcal.value = mapped.reduce((s, it) => s + Math.round(it.kcal_per_unit * it.seen_qty), 0) || Math.round(Number(log.total_kcal || 0))
    isSimulated.value = Boolean(log.is_simulated)
    analysisFailed.value = log.status === 'failed' || !mapped.length
    fixed.value = isFixed
    phase.value = 'result'
  } catch (err) {
    toast.error(extractErrorMessage(err))
    phase.value = 'cam'
  }
}

function adjustQty(idx: number, delta: number) {
  const it = items.value[idx]
  if (!it) return
  it.qty = Math.max(0, Math.round((it.qty + delta) * 2) / 2)
}

const totalKcal = computed(() => items.value.reduce((s, it) => s + Math.round(it.kcal_per_unit * it.qty), 0))
const leftAfter = computed(() => remainingBefore.value - totalKcal.value)

async function confirmLog() {
  if (!logId.value) return
  withPastDayConfirm(() => {
    void runConfirmLog()
  })
}

async function runConfirmLog() {
  if (!logId.value) return
  saving.value = true
  try {
    const payloadItems = items.value
      .filter((it) => it.qty > 0)
      .map((it) => ({
        name: it.name,
        amount: it.qty,
        unit: it.unit,
        kcal: Math.round(it.kcal_per_unit * it.qty),
        protein_g: Math.round(it.protein_per_unit * it.qty * 10) / 10,
        carbs_g: Math.round(it.carbs_per_unit * it.qty * 10) / 10,
        fat_g: Math.round(it.fat_per_unit * it.qty * 10) / 10,
        fiber_g: Math.round(it.fiber_per_unit * it.qty * 10) / 10,
      }))
    await clientApi.post(`/food-logs/${logId.value}/confirm`, {
      title: detectedTitle.value,
      items: payloadItems,
    })
    toast.ok('وعده با موفقیت ثبت شد.')
    await clearLogPhotoDraft()
    allowLeave.value = true
    router.replace('/home')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

/** analysis failed or came back with 0 calories → same photo, analyse again */
const analysisFailed = ref(false)
const zeroKcal = computed(() => !analysisFailed.value && items.value.length > 0 && items.value.every((it) => it.kcal_per_unit <= 0))
function retryAnalysis() {
  const hint = [realName.value.trim() || draft.value.trim() || detectedTitle.value.trim(), note.value.trim()].filter(Boolean).join(' — ')
  runAnalysis(hint, false)
}

function reanalyze() {
  const hint = [realName.value.trim() || draft.value.trim(), note.value.trim()].filter(Boolean).join(' — ')
  if (!hint) return
  runAnalysis(hint, true)
}

// each step of this page starts at the top
watch(phase, () => window.scrollTo({ top: 0, behavior: 'smooth' }))
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <input ref="fileInput" type="file" accept="image/*,.heic,.heif" class="sr-input" data-testid="photo-file-input" @change="onFileChange" />
      <input ref="cameraInput" type="file" accept="image/*,.heic,.heif" capture="environment" class="sr-input" @change="onFileChange" />

      <!-- STEP 2: camera (dark) -->
      <div v-if="phase === 'cam'" class="cam-screen dark">
        <header class="cam-hdr">
          <div class="cam-bar">
            <button type="button" class="icon-btn dark" aria-label="بازگشت به مرحلهٔ قبل" @click="goBackStep">
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 6l6 6-6 6" />
              </svg>
            </button>
            <span class="cam-pill">{{ draft.trim() || 'غذای شما' }}</span>
            <span style="width: 44px" />
          </div>
          <div class="steps">
            <span class="st done"><i>✓</i>اسم غذا</span><span class="sep" />
            <span class="st on"><i>۲</i>عکس</span><span class="sep" />
            <span class="st"><i>۳</i>نتیجه</span>
          </div>
        </header>

        <div role="img" aria-label="پیش‌نمایش دوربین" class="viewfinder">
          <span class="corner c-tr" />
          <span class="corner c-tl" />
          <span class="corner c-br" />
          <span class="corner c-bl" />
          <div class="plate-ring">
            <span>بشقاب را وسط کادر بگیر</span>
          </div>
        </div>

        <div class="cam-foot">
          <span class="cam-tip">از بالا و در نور کافی عکس بگیر</span>
          <div class="cam-controls">
            <button type="button" class="gal-btn" @click="triggerFile(false)">
              <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="16" rx="3" />
                <circle cx="8.5" cy="9.5" r="1.5" />
                <path d="M21 15l-5-5L5 20" />
              </svg>
              <span>گالری</span>
            </button>
            <button type="button" class="shutter" aria-label="گرفتن عکس" data-testid="photo-shutter" @click="triggerFile(false)">
              <span />
            </button>
            <button type="button" class="gal-btn" @click="triggerFile(true)">
              <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
                <circle cx="12" cy="13" r="3.5" />
              </svg>
              <span>دوربین</span>
            </button>
          </div>
        </div>

        <span v-if="flash" aria-hidden="true" class="flash-fx" />
      </div>

      <!-- LIGHT STEPS -->
      <div v-else class="light-wrap">
        <header class="light-hdr">
          <div class="top-row">
            <button type="button" class="icon-btn" aria-label="بازگشت" @click="goBackStep">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                <path d="M6 6l12 12M18 6 6 18" />
              </svg>
            </button>
            <h1>ثبت {{ mealName }} با عکس</h1>
            <span style="width: 44px" />
          </div>
          <div class="steps">
            <span :class="lightStep === 1 ? 'st on' : 'st done'"><i>{{ lightStep === 1 ? '۱' : '✓' }}</i>اسم غذا</span><span class="sep" />
            <span :class="lightStep === 1 ? 'st' : 'st done'"><i>{{ lightStep === 1 ? '۲' : '✓' }}</i>عکس</span><span class="sep" />
            <span :class="lightStep === 3 ? 'st on' : 'st'"><i>۳</i>نتیجه</span>
          </div>
        </header>

        <!-- STEP 1: name -->
        <form v-if="phase === 'name'" class="step-form" @submit.prevent="goCam">
          <div class="step-intro">
            <label for="fname">اسم غذا رو بنویس</label>
            <p>خیلی از غذاها در عکس شبیه هم‌اند؛ با اسمش تشخیص دقیق‌تر می‌شود.</p>
          </div>
          <input id="fname" v-model="draft" class="big-in" placeholder="مثلاً قیمه با برنج" data-testid="photo-food-name" />
          <div class="quick-chips">
            <button v-for="q in quickFoods" :key="q" type="button" class="chip" @click="draft = q">{{ q }}</button>
          </div>
          <button type="submit" class="btn-primary" style="margin-top: auto" :disabled="!draft.trim()" data-testid="photo-next-cam">
            بعدی: عکس گرفتن
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M19 12H5M11 6l-6 6 6 6" />
            </svg>
          </button>
        </form>

        <!-- STEP 3a: analyzing -->
        <div v-if="phase === 'scan'" class="scan-wrap">
          <div class="scan-preview">
            <img v-if="previewUrl" :src="previewUrl" alt="عکس غذای شما" class="scan-img" />
            <span v-else class="scan-ph">عکس غذای شما</span>
            <span aria-hidden="true" class="scan-line" />
          </div>
          <div class="card scan-card">
            <div class="scan-status">
              <span aria-hidden="true" class="spinner" />
              <span>{{
                compressing
                  ? 'در حال فشرده‌سازی عکس…'
                  : note || realName
                    ? 'تحلیل دوباره با توضیح تو…'
                    : 'در حال تشخیص غذا و مقدار…'
              }}</span>
            </div>
            <div class="skel" style="width: 70%" />
            <div class="skel" style="width: 90%" />
            <div class="skel" style="width: 55%" />
          </div>
        </div>

        <!-- STEP 3b: result -->
        <div v-if="phase === 'result'" class="res-wrap">
          <div class="res-scroll">
            <div v-if="fixed" class="fixed-banner">با توضیح تو دوباره تحلیل شد.</div>
            <div v-if="isSimulated" class="sim-banner" role="status">حالت آزمایشی — این اعداد از فایل خوانده نشده‌اند</div>

            <section v-if="analysisFailed || zeroKcal" class="card retry-card" role="alert" data-testid="photo-retry-card">
              <span class="rt-ic" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7" /><path d="M21 4v5h-5" /></svg>
              </span>
              <div class="rt-t">
                <b>{{ analysisFailed ? 'تحلیل این عکس کامل نشد' : 'کالری صفر تشخیص داده شد' }}</b>
                <span>{{ analysisFailed ? 'ارتباط با سرویس تحلیل لحظه‌ای قطع شد. یک بار دیگر امتحان کن.' : 'اگه این غذا کالری دارد، دوباره تحلیلش کن.' }}</span>
              </div>
              <button type="button" class="rt-btn" data-testid="photo-retry" @click="retryAnalysis">تحلیل مجدد</button>
            </section>

            <section class="card det-card" aria-labelledby="det-title">
              <div class="det-thumb">
                <img v-if="previewUrl" :src="previewUrl" alt="" class="det-img" />
                <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
                  <circle cx="12" cy="13" r="3.5" />
                </svg>
              </div>
              <div class="det-info">
                <span id="det-title" class="lbl">غذایی که تشخیص دادیم</span>
                <span class="det-name">{{ detectedTitle }}</span>
                <span class="det-seen">کل بشقاب در عکس حدود {{ formatNumber(seenKcal) }} کالری</span>
              </div>
            </section>

            <section class="card rec-card" aria-labelledby="rec-title" style="animation-delay: 0.1s">
              <span id="rec-title" class="lbl" style="color: #14553f">
                <svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
                  <path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z" />
                </svg>
                پیشنهاد ما: از این بشقاب این‌قدر بخور
              </span>
              <div v-for="(it, idx) in items" :key="idx" class="row">
                <div class="row-txt">
                  <span class="r-name">{{ it.name }}</span>
                  <span class="r-rec">
                    {{
                      it.free
                        ? 'آزاد؛ هرچقدر خواستی'
                        : `پیشنهاد ما: ${toFaDigits(it.recommended_qty)} ${it.unit} (≈ ${formatNumber(Math.round(it.kcal_per_unit * it.recommended_qty))} کالری)`
                    }}
                  </span>
                  <span class="r-seen">در عکس حدود {{ toFaDigits(it.seen_qty) }} {{ it.unit }} دیدیم · الان: {{ toFaDigits(it.qty) }} {{ it.unit }}</span>
                </div>
                <div class="step" :aria-label="`مقدار ${it.name}`">
                  <button type="button" aria-label="بیشتر" @click="adjustQty(idx, 0.5)">
                    <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
                  </button>
                  <output>{{ toFaDigits(it.qty) }}</output>
                  <button type="button" aria-label="کمتر" @click="adjustQty(idx, -0.5)">
                    <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M5 12h14" /></svg>
                  </button>
                </div>
              </div>
            </section>

            <div
              class="verdict-box"
              :style="{
                background: leftAfter < 0 ? 'rgb(196 109 85 / 0.12)' : 'rgb(27 110 82 / 0.09)',
                color: leftAfter < 0 ? '#8f3f2a' : '#14553f',
              }"
            >
              با این مقدار <b>{{ formatNumber(totalKcal) }}</b> کالری می‌خوری؛
              {{ leftAfter < 0 ? `${formatNumber(-leftAfter)} کالری از سقف امروز بیشتر می‌شود.` : `بعدش ${formatNumber(leftAfter)} کالری تا سقف امروز جا داری.` }}
            </div>
          </div>

          <button v-if="analysisFailed" type="button" class="btn-primary" data-testid="photo-retry-main" @click="retryAnalysis">
            تحلیل مجدد
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7" /><path d="M21 4v5h-5" /></svg>
          </button>
          <button v-else type="button" class="btn-primary" :disabled="saving" data-testid="photo-confirm" @click="confirmLog">
            {{ saving ? 'در حال ثبت…' : 'تأیید و ثبت' }}
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 12.5l4.5 4.5L19 7.5" />
            </svg>
          </button>
          <button type="button" class="btn-warn" @click="phase = 'fix'; realName = ''">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 9v4M12 17h.01" />
              <path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
            </svg>
            غذا اشتباه تشخیص داده شده
          </button>
        </div>

        <!-- STEP 3c: fix -->
        <form v-if="phase === 'fix'" class="step-form" @submit.prevent="reanalyze">
          <div class="step-intro">
            <h2>اشتباه تشخیص دادیم؟</h2>
            <p>ما فکر کردیم <b>«{{ detectedTitle }}»</b> است. بگو در واقع چیست تا دوباره تحلیل کنیم.</p>
          </div>
          <label for="real" class="sub-lbl">این غذا در واقع:</label>
          <input id="real" v-model="realName" class="big-in" placeholder="مثلاً قورمه‌سبزی با کته" />
          <label for="note" class="sub-lbl">توضیح بیشتر (اختیاری)</label>
          <textarea id="note" v-model="note" placeholder="مثلاً برنجش کمتر بود، سالاد نداشت…" />
          <button type="submit" class="btn-primary" style="margin-top: auto" :disabled="!realName.trim() && !note.trim()">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7" />
            </svg>
            تحلیل دوباره
          </button>
          <button type="button" class="btn-ghost" @click="phase = 'result'">انصراف</button>
        </form>
      </div>

      <PastDayConfirmModal
        v-if="pastDayPrompt"
        :title="pastDayPrompt.title"
        :body="pastDayPrompt.body"
        @confirm="acceptPastDay"
        @cancel="cancelPastDay"
      />

      <ConfirmModal
        :open="leavePromptOpen"
        title="خروج از ثبت عکس؟"
        message="پیش‌نویس غذا و عکس نگه داشته می‌شود تا برگردی؛ مطمئنی می‌خواهی الان خارج شوی؟"
        confirm-text="خروج"
        cancel-text="ماندن"
        :danger="true"
        @confirm="acceptLeave"
        @cancel="cancelLeave"
      />
    </div>
  </div>
</template>

<style scoped>
.phone-bg {
  min-height: 100dvh;
  background: #efece5;
  display: flex;
  justify-content: center;
}
.screen {
  position: relative;
  width: 100%;
  max-width: 420px;
  min-height: 100dvh;
  overflow: hidden;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  display: flex;
  flex-direction: column;
}
.sr-input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  cursor: pointer;
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
  text-decoration: none;
}
.icon-btn.dark {
  color: #ffffff;
  border-color: rgb(255 255 255 / 0.2);
  background: rgb(255 255 255 / 0.1);
}
.steps {
  display: flex;
  align-items: center;
  gap: 6px;
}
.st {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 11.5px;
  font-weight: 800;
  color: #8a968f;
  white-space: nowrap;
}
.st i {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-style: normal;
  font-size: 11px;
  font-weight: 900;
  background: rgb(13 42 33 / 0.08);
  color: #6a776f;
}
.st.on { color: #0d2a21; }
.st.on i { background: #0f4a37; color: #ffffff; box-shadow: 0 0 0 4px rgb(27 110 82 / 0.15); }
.st.done i { background: #c9a25a; color: #ffffff; }
.st.done { color: #4f5d56; }
.dark .st { color: rgb(255 255 255 / 0.5); }
.dark .st i { background: rgb(255 255 255 / 0.12); color: rgb(255 255 255 / 0.7); }
.dark .st.on { color: #ffffff; }
.dark .st.on i { background: #e3c88a; color: #2a1f0c; box-shadow: 0 0 0 4px rgb(227 200 138 / 0.2); }
.dark .st.done { color: rgb(255 255 255 / 0.75); }
.sep { flex: 1; height: 2px; border-radius: 2px; background: rgb(13 42 33 / 0.1); min-width: 10px; }
.dark .sep { background: rgb(255 255 255 / 0.15); }
/* camera screen */
.cam-screen {
  flex: 1;
  position: relative;
  min-height: 100dvh;
  background: radial-gradient(90% 60% at 50% 40%, #1c4536 0%, #0b1a15 75%);
  color: #ffffff;
  padding: 20px 20px 36px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
}
.cam-hdr { display: flex; flex-direction: column; gap: 16px; }
.cam-bar { display: flex; align-items: center; justify-content: space-between; }
.cam-pill {
  font-size: 13px;
  font-weight: 800;
  padding: 7px 14px;
  border-radius: 999px;
  background: rgb(255 255 255 / 0.12);
  border: 1px solid rgb(255 255 255 / 0.18);
}
.viewfinder {
  position: relative;
  align-self: center;
  width: 290px;
  height: 290px;
}
.corner {
  position: absolute;
  width: 34px;
  height: 34px;
  border-color: #e3c88a;
  border-style: solid;
  border-width: 0;
}
.c-tr { top: 0; right: 0; border-top-width: 3px; border-right-width: 3px; border-top-right-radius: 18px; }
.c-tl { top: 0; left: 0; border-top-width: 3px; border-left-width: 3px; border-top-left-radius: 18px; }
.c-br { bottom: 0; right: 0; border-bottom-width: 3px; border-right-width: 3px; border-bottom-right-radius: 18px; }
.c-bl { bottom: 0; left: 0; border-bottom-width: 3px; border-left-width: 3px; border-bottom-left-radius: 18px; }
.plate-ring {
  position: absolute;
  inset: 40px;
  border-radius: 50%;
  border: 1.5px dashed rgb(255 255 255 / 0.25);
  display: grid;
  place-items: center;
  animation: breathe 3s ease-in-out infinite;
}
.plate-ring span { font-size: 12px; font-weight: 600; color: rgb(255 255 255 / 0.55); }
.cam-foot { display: flex; flex-direction: column; align-items: center; gap: 16px; }
.cam-tip { font-size: 12.5px; font-weight: 600; color: rgb(255 255 255 / 0.7); }
.cam-controls { display: flex; align-items: center; gap: 28px; }
.gal-btn {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  border: 1px solid rgb(255 255 255 / 0.2);
  background: rgb(255 255 255 / 0.1);
  color: #ffffff;
  border-radius: 16px;
  padding: 10px 14px;
  cursor: pointer;
  font: 700 11px/1 Vazirmatn, sans-serif;
}
.shutter {
  width: 78px;
  height: 78px;
  border-radius: 50%;
  border: 4px solid #ffffff;
  cursor: pointer;
  background: transparent;
  display: grid;
  place-items: center;
  padding: 0;
}
.shutter span {
  width: 60px;
  height: 60px;
  border-radius: 50%;
  background: #ffffff;
  transition: transform 0.15s;
}
.shutter:active span { transform: scale(0.88); }
.flash-fx { position: absolute; inset: 0; background: #ffffff; animation: flash 0.5s ease-out both; pointer-events: none; }
/* light screen */
.light-wrap {
  flex: 1;
  padding: 20px 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.light-hdr { display: flex; flex-direction: column; gap: 16px; }
.top-row { display: flex; align-items: center; justify-content: space-between; }
.top-row h1 { margin: 0; font-size: 16px; font-weight: 900; }
.step-form { flex: 1; display: flex; flex-direction: column; gap: 14px; animation: up 0.45s ease both; }
.step-intro { display: flex; flex-direction: column; gap: 6px; margin-top: 8px; }
.step-intro label, .step-intro h2 { margin: 0; font-size: 24px; font-weight: 900; }
.step-intro p { margin: 0; font-size: 13px; line-height: 1.85; font-weight: 500; color: #4f5d56; }
.sub-lbl { font-size: 12.5px; font-weight: 800; color: #34433c; }
.big-in {
  width: 100%;
  height: 60px;
  border-radius: 18px;
  border: 1px solid rgb(13 42 33 / 0.1);
  background: #ffffff;
  padding: 0 18px;
  font: 800 17px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
  outline: none;
}
.big-in::placeholder { color: #8a968f; font-weight: 500; }
.big-in:focus { border-color: #1b6e52; box-shadow: 0 0 0 4px rgb(27 110 82 / 0.12); }
textarea {
  width: 100%;
  min-height: 84px;
  resize: none;
  border-radius: 16px;
  border: 1px solid rgb(13 42 33 / 0.1);
  background: #ffffff;
  padding: 12px 14px;
  font: 500 13px/1.8 Vazirmatn, sans-serif;
  color: #0d2a21;
  outline: none;
}
.quick-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chip {
  min-height: 38px;
  padding: 0 14px;
  border-radius: 12px;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
  cursor: pointer;
  font: 700 12.5px/1 Vazirmatn, sans-serif;
  color: #34433c;
}
.chip:hover { background: #ffffff; }
.btn-primary {
  width: 100%;
  height: 56px;
  border: 0;
  border-radius: 18px;
  cursor: pointer;
  font: 800 15.5px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52 0%, #0f4a37 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 14px 28px -10px rgb(15 74 55 / 0.7);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
}
.btn-primary:disabled { opacity: 0.4; cursor: not-allowed; }
.btn-warn {
  width: 100%;
  height: 48px;
  border: 1px solid rgb(196 109 85 / 0.3);
  border-radius: 16px;
  cursor: pointer;
  font: 800 13.5px/1 Vazirmatn, sans-serif;
  color: #8f3f2a;
  background: rgb(196 109 85 / 0.07);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}
.btn-ghost {
  width: 100%;
  height: 46px;
  border: 0;
  border-radius: 14px;
  cursor: pointer;
  font: 700 13px/1 Vazirmatn, sans-serif;
  color: #4f5d56;
  background: transparent;
}
.card {
  border-radius: 24px;
  padding: 14px;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.92), rgb(255 255 255 / 0.7));
  box-shadow: 0 1px 0 #ffffff inset, 0 20px 40px -26px rgb(40 34 20 / 0.4), 0 0 0 1px rgb(13 42 33 / 0.05);
  animation: up 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.scan-wrap { flex: 1; display: flex; flex-direction: column; gap: 14px; }
.scan-preview {
  position: relative;
  height: 190px;
  border-radius: 24px;
  overflow: hidden;
  background: radial-gradient(90% 80% at 50% 40%, #1c4536, #0b1a15);
  display: grid;
  place-items: center;
}
.scan-img { width: 100%; height: 100%; object-fit: cover; opacity: 0.75; }
.scan-ph { font-size: 12px; font-weight: 600; color: rgb(255 255 255 / 0.5); }
.scan-line {
  position: absolute;
  left: 14px;
  right: 14px;
  height: 2px;
  background: linear-gradient(90deg, transparent, #e3c88a, transparent);
  box-shadow: 0 0 18px 4px rgb(227 200 138 / 0.45);
  animation: scan 2s ease-in-out infinite;
}
.scan-card { display: flex; flex-direction: column; gap: 14px; }
.scan-status { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 800; }
.spinner {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  border: 2.5px solid rgb(27 110 82 / 0.2);
  border-top-color: #1b6e52;
  animation: spin 0.9s linear infinite;
}
.skel {
  height: 14px;
  border-radius: 7px;
  background: linear-gradient(90deg, rgb(13 42 33 / 0.06), rgb(13 42 33 / 0.12), rgb(13 42 33 / 0.06));
  background-size: 200% 100%;
  animation: skel 1.2s linear infinite;
}
.res-wrap { flex: 1; display: flex; flex-direction: column; gap: 10px; }
.res-scroll { flex: 1; display: flex; flex-direction: column; gap: 10px; }
.fixed-banner {
  border-radius: 14px;
  padding: 9px 12px;
  font-size: 12px;
  font-weight: 800;
  color: #14553f;
  background: rgb(27 110 82 / 0.1);
}
.sim-banner {
  border-radius: 14px;
  padding: 9px 12px;
  font-size: 12px;
  font-weight: 800;
  color: #7a5410;
  background: rgb(210 154 30 / 0.16);
  border: 1px solid rgb(210 154 30 / 0.35);
}
.det-card { display: flex; gap: 12px; align-items: center; }
.det-thumb {
  width: 64px;
  height: 64px;
  border-radius: 18px;
  overflow: hidden;
  flex: 0 0 auto;
  background: radial-gradient(90% 80% at 50% 40%, #1c4536, #0b1a15);
  display: grid;
  place-items: center;
  color: #e3c88a;
}
.det-img { width: 100%; height: 100%; object-fit: cover; }
.det-info { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.lbl { font-size: 11.5px; font-weight: 800; color: #6a776f; display: flex; align-items: center; gap: 6px; }
.det-name { font-size: 17px; font-weight: 900; line-height: 1.5; }
.det-seen { font-size: 11.5px; font-weight: 600; color: #5d6a63; }
.rec-card { display: flex; flex-direction: column; gap: 2px; }
.row { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-top: 1px solid rgb(13 42 33 / 0.06); }
.row-txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.r-name { font-size: 14px; font-weight: 900; color: #0d2a21; }
.r-seen { font-size: 10.5px; font-weight: 600; color: #6a776f; }
.r-rec { font-size: 12px; font-weight: 800; color: #14553f; }
.step { display: flex; align-items: center; gap: 2px; background: rgb(13 42 33 / 0.05); border-radius: 12px; padding: 3px; flex: 0 0 auto; }
.step button { width: 30px; height: 30px; border: 0; border-radius: 9px; background: #ffffff; cursor: pointer; display: grid; place-items: center; color: #0d2a21; box-shadow: 0 1px 2px rgb(13 42 33 / 0.1); }
.step output { min-width: 30px; text-align: center; font: 900 13px/1 Vazirmatn, sans-serif; color: #0d2a21; }
.verdict-box { border-radius: 16px; padding: 11px 14px; font-size: 12.5px; font-weight: 700; line-height: 1.7; }
@keyframes up { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
@keyframes skel { from { background-position: 200% 0; } to { background-position: 0 0; } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes scan { 0% { top: 6%; } 50% { top: 90%; } 100% { top: 6%; } }
@keyframes breathe { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.04); } }
@keyframes flash { 0% { opacity: 0; } 20% { opacity: 0.95; } 100% { opacity: 0; } }
.retry-card { display: flex; align-items: center; gap: 10px; padding: 14px; border: 1.5px solid rgb(201 150 42 / 0.45); background: #fff8ea; }
.rt-ic { width: 40px; height: 40px; flex: 0 0 auto; border-radius: 13px; display: grid; place-items: center; color: #9c6e0e; background: rgb(201 150 42 / 0.16); }
.rt-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.rt-t b { font-size: 13.5px; font-weight: 900; color: #5c3f06; }
.rt-t span { font-size: 11.5px; line-height: 1.8; color: #7a5a1c; }
.rt-btn { flex: 0 0 auto; border: 0; padding: 9px 13px; border-radius: 12px; background: #c9962a; color: #fff; font: inherit; font-size: 12.5px; font-weight: 900; cursor: pointer; }
</style>
