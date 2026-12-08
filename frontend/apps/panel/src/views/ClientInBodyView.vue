<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { imagePrepareErrorMessage, prepareUploadImage, toEnDigits, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'
import NoInbodyEstimate from '../components/NoInbodyEstimate.vue'

const route = useRoute()
const router = useRouter()
const toast = usePanelToastStore()
const clientId = Number(route.params.id)

const fileInput = ref<HTMLInputElement | null>(null)
const client = ref<any>(null)
const scan = ref<any>(null)
const scanning = ref(false)
const compressing = ref(false)
const confirming = ref(false)
const dragging = ref(false)
/** Mobile sheet focus: 0 upload, 1 composition, 2 scores */
const mobileStep = ref(0)
/** every visit starts with: does the client have an InBody sheet today? */
const mode = ref<'choose' | 'inbody' | 'manual'>(route.query.scan ? 'inbody' : route.query.mode === 'estimate' ? 'manual' : 'choose')
/** renewal / new visit of an existing client (vs. brand-new client) */
const isRevisit = computed(() => route.query.visit === 'new' || !!client.value?.active_program || (client.value?.programs || []).length > 0)
const MOBILE_STEPS = ['بارگذاری', 'ترکیب بدن', 'امتیاز و کنترل'] as const
const edited = reactive<Record<string, boolean>>({})

const form = reactive<Record<string, any>>({
  id_code: '',
  height_cm: '',
  age: '',
  gender: 'male',
  scan_datetime: '',
  tbw_l: '',
  protein_kg: '',
  minerals_kg: '',
  bfm_kg: '',
  weight_kg: '',
  smm_kg: '',
  bmi: '',
  pbf: '',
  inbody_score: '',
  target_weight_kg: '',
  weight_control_kg: '',
  fat_control_kg: '',
  muscle_control_kg: '',
  whr: '',
  visceral_level: '',
  ffm_kg: '',
  bmr_kcal: '',
  obesity_degree: '',
  smi: '',
  recommended_kcal: '',
  seg_lean_ra_kg: '',
  seg_lean_ra_pct: '',
  seg_lean_la_kg: '',
  seg_lean_la_pct: '',
  seg_lean_tr_kg: '',
  seg_lean_tr_pct: '',
  seg_lean_rl_kg: '',
  seg_lean_rl_pct: '',
  seg_lean_ll_kg: '',
  seg_lean_ll_pct: '',
  seg_fat_ra_kg: '',
  seg_fat_ra_pct: '',
  seg_fat_la_kg: '',
  seg_fat_la_pct: '',
  seg_fat_tr_kg: '',
  seg_fat_tr_pct: '',
  seg_fat_rl_kg: '',
  seg_fat_rl_pct: '',
  seg_fat_ll_kg: '',
  seg_fat_ll_pct: '',
})

const hasScan = computed(() => !!scan.value && !scanning.value)
const editsCount = computed(() => Object.values(edited).filter(Boolean).length)

function num(v: any): number {
  const n = Number(toEnDigits(String(v ?? '')).replace(/[^\d.-]/g, ''))
  return Number.isFinite(n) ? n : 0
}

function formatScanDateTime(dateRaw: unknown, timeRaw: unknown): string {
  const dateStr = String(dateRaw || '').trim()
  const timeStr = String(timeRaw || '').trim()
  // Avoid ISO/UTC dump like 2026-12-04T20:30:00.000000Z
  const dateOnly = dateStr.includes('T') ? dateStr.slice(0, 10) : dateStr.slice(0, 10)
  const timeOnly = timeStr.includes('T')
    ? timeStr.slice(11, 16)
    : timeStr.slice(0, 5)
  if (!dateOnly) return ''
  const prettyDate = dateOnly.replaceAll('-', '.')
  return timeOnly ? `${prettyDate} ${timeOnly}` : prettyDate
}

function isLow(key: string): boolean {
  const c = scan.value?.confidence?.[key]
  if (typeof c !== 'number') return false
  // Support both 0–1 ratios and 0–100 percentages from the model.
  const ratio = c > 1 ? c / 100 : c
  return ratio < 0.78
}

function fieldCls(key: string): string {
  return 'ev' + (edited[key] ? ' edited' : isLow(key) ? ' low' : '')
}

function markEdited(key: string) {
  edited[key] = true
}

function applyScan(s: any) {
  scan.value = s
  const vals = s.values || s.raw_values || {}
  const segLean = vals.segmental_lean || {}
  const segFat = vals.segmental_fat || {}

  form.id_code = client.value?.code || s.id || ''
  form.height_cm = vals.height_cm ?? s.height_cm ?? client.value?.height_cm ?? ''
  form.age = vals.age ?? s.age ?? client.value?.age ?? ''
  form.gender = (vals.gender ?? s.gender ?? client.value?.gender ?? 'female') === 'male' ? 'Male' : 'Female'
  form.scan_datetime = formatScanDateTime(vals.scan_date ?? s.scan_date, vals.scan_time ?? s.scan_time)
  form.tbw_l = vals.tbw_l ?? s.tbw_l ?? ''
  form.protein_kg = vals.protein_kg ?? s.protein_kg ?? ''
  form.minerals_kg = vals.minerals_kg ?? s.minerals_kg ?? ''
  form.bfm_kg = vals.bfm_kg ?? s.bfm_kg ?? ''
  form.weight_kg = vals.weight_kg ?? s.weight_kg ?? ''
  form.smm_kg = vals.smm_kg ?? s.smm_kg ?? ''
  form.bmi = vals.bmi ?? s.bmi ?? ''
  form.pbf = vals.pbf ?? s.pbf ?? ''
  form.inbody_score = vals.inbody_score ?? s.inbody_score ?? ''
  form.target_weight_kg = vals.target_weight_kg ?? s.target_weight_kg ?? ''
  form.weight_control_kg = vals.weight_control_kg ?? (form.target_weight_kg && form.weight_kg ? (num(form.target_weight_kg) - num(form.weight_kg)).toFixed(1) : '')
  form.fat_control_kg = vals.fat_control_kg ?? form.weight_control_kg
  form.muscle_control_kg = vals.muscle_control_kg ?? '0.0'
  form.whr = vals.whr ?? s.whr ?? ''
  form.visceral_level = vals.visceral_level ?? s.visceral_level ?? ''
  form.ffm_kg = vals.ffm_kg ?? s.ffm_kg ?? ''
  form.bmr_kcal = vals.bmr_kcal ?? s.bmr_kcal ?? ''
  form.obesity_degree = vals.obesity_degree ?? s.obesity_degree ?? ''
  form.smi = vals.smi ?? s.smi ?? ''
  form.recommended_kcal = vals.recommended_kcal ?? s.recommended_kcal ?? ''

  const regions = [
    ['ra', 'right_arm'],
    ['la', 'left_arm'],
    ['tr', 'trunk'],
    ['rl', 'right_leg'],
    ['ll', 'left_leg'],
  ] as const
  for (const [short, long] of regions) {
    form[`seg_lean_${short}_kg`] = s[`seg_lean_${short}_kg`] ?? segLean[long]?.kg ?? ''
    form[`seg_lean_${short}_pct`] = s[`seg_lean_${short}_pct`] ?? segLean[long]?.pct ?? ''
    form[`seg_fat_${short}_kg`] = s[`seg_fat_${short}_kg`] ?? segFat[long]?.kg ?? ''
    form[`seg_fat_${short}_pct`] = s[`seg_fat_${short}_pct`] ?? segFat[long]?.pct ?? ''
  }

  for (const k of Object.keys(edited)) delete edited[k]
}

async function loadClient() {
  try {
    const { data } = await panelApi.get(`/clients/${clientId}`)
    client.value = { ...data.client, body_profile: data.body_profile, body_estimate: data.body_estimate }
    const scans = data.client?.inbody_scans || []
    // ?scan=ID (gallery in the client file) opens that sheet; a new visit starts clean
    const wanted = Number(route.query.scan || 0)
    const target = wanted ? scans.find((x: any) => x.id === wanted) : null
    if (target) {
      const { data: scanRes } = await panelApi.get(`/inbody/${target.id}`)
      applyScan(scanRes.scan)
      mobileStep.value = 1
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

function triggerFilePick() {
  fileInput.value?.click()
}

async function handleFile(file: File | null | undefined) {
  if (!file) return
  const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')
  const nameLower = file.name.toLowerCase()
  const isImage =
    file.type.startsWith('image/') ||
    /\.(jpe?g|png|webp|gif|bmp|avif|heic|heif)$/i.test(nameLower)
  if (!isPdf && !isImage) {
    toast.error('فقط فایل PDF یا تصویر برگهٔ InBody مجاز است.')
    return
  }

  scanning.value = true
  try {
    const fd = new FormData()
    if (isImage) {
      compressing.value = true
      let prepared: File
      try {
        prepared = await prepareUploadImage(file, { preset: 'inbody' })
      } catch (err) {
        toast.error(imagePrepareErrorMessage(err))
        return
      } finally {
        compressing.value = false
      }
      fd.append('file', prepared, prepared.name || 'inbody.webp')
    } else {
      fd.append('file', file, file.name)
    }

    const { data } = await panelApi.post(`/clients/${clientId}/inbody`, fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    applyScan(data.scan)
    mobileStep.value = 1
    toast.ok('برگهٔ InBody با موفقیت استخراج شد. مقادیر را بررسی و تأیید کنید.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    scanning.value = false
    compressing.value = false
    if (fileInput.value) fileInput.value.value = ''
  }
}

function onInputChange(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  handleFile(f)
}

function onDrop(ev: DragEvent) {
  dragging.value = false
  const f = ev.dataTransfer?.files?.[0]
  handleFile(f)
}

async function rescanExisting() {
  if (!scan.value) {
    triggerFilePick()
    return
  }
  scanning.value = true
  try {
    const { data } = await panelApi.post(`/inbody/${scan.value.id}/reextract`)
    applyScan(data.scan)
    toast.ok('استخراج دوباره انجام شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    scanning.value = false
  }
}

function optionalNum(v: unknown): number | null {
  const n = num(v)
  return Number.isFinite(n) && String(v ?? '').trim() !== '' ? n : null
}

async function confirmAndContinue() {
  if (!scan.value) {
    toast.error('ابتدا فایل PDF یا عکس برگهٔ InBody را بارگذاری کنید.')
    return
  }
  const clientRouteId = String(route.params.id)
  confirming.value = true
  try {
    const payload: Record<string, any> = {
      weight_kg: num(form.weight_kg),
      smm_kg: optionalNum(form.smm_kg),
      bfm_kg: optionalNum(form.bfm_kg),
      pbf: optionalNum(form.pbf),
      bmi: optionalNum(form.bmi),
      ffm_kg: optionalNum(form.ffm_kg),
      bmr_kcal: optionalNum(form.bmr_kcal) !== null ? Math.round(num(form.bmr_kcal)) : null,
      recommended_kcal: optionalNum(form.recommended_kcal) !== null ? Math.round(num(form.recommended_kcal)) : null,
      visceral_level: optionalNum(form.visceral_level) !== null ? Math.round(num(form.visceral_level)) : null,
      inbody_score: optionalNum(form.inbody_score) !== null ? Math.round(num(form.inbody_score)) : null,
      whr: optionalNum(form.whr),
      target_weight_kg: optionalNum(form.target_weight_kg),
      weight_control_kg: optionalNum(form.weight_control_kg),
      fat_control_kg: optionalNum(form.fat_control_kg),
      muscle_control_kg: optionalNum(form.muscle_control_kg),
      height_cm: optionalNum(form.height_cm) !== null ? Math.round(num(form.height_cm)) : null,
      age: optionalNum(form.age) !== null ? Math.round(num(form.age)) : null,
      gender: String(form.gender).toLowerCase().startsWith('m') ? 'male' : 'female',
      tbw_l: optionalNum(form.tbw_l),
      protein_kg: optionalNum(form.protein_kg),
      minerals_kg: optionalNum(form.minerals_kg),
      obesity_degree: optionalNum(form.obesity_degree),
      smi: optionalNum(form.smi),
    }
    for (const short of ['ra', 'la', 'tr', 'rl', 'll']) {
      payload[`seg_lean_${short}_kg`] = optionalNum(form[`seg_lean_${short}_kg`])
      payload[`seg_lean_${short}_pct`] = optionalNum(form[`seg_lean_${short}_pct`])
      payload[`seg_fat_${short}_kg`] = optionalNum(form[`seg_fat_${short}_kg`])
      payload[`seg_fat_${short}_pct`] = optionalNum(form[`seg_fat_${short}_pct`])
    }
    await panelApi.post(`/inbody/${scan.value.id}/confirm`, payload)

    // Toast used to fire before navigation, and push was not awaited — a failed
    // lazy load / aborted route left the wizard on InBody with a success toast.
    try {
      await router.push({ name: 'client-activate', params: { id: clientRouteId }, query: { scan: String(scan.value.id) } })
    } catch {
      window.location.assign(`/clients/${clientRouteId}/activate`)
      return
    }
    window.scrollTo({ top: 0, left: 0, behavior: 'auto' })
    toast.ok('داده‌های InBody تأیید شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    confirming.value = false
  }
}

const compRows = computed(() => {
  const ranges = scan.value?.values?.normal_ranges || scan.value?.raw_values?.normal_ranges || {}
  return [
    { id: 'tbw_l', k: 'آب کل بدن', d: 'Total Body Water', u: 'لیتر', r: ranges.tbw_l || '30.5~49.5' },
    { id: 'protein_kg', k: 'پروتئین', d: 'Protein', u: 'کیلو', r: ranges.protein_kg || '8.2~13.3' },
    { id: 'minerals_kg', k: 'مواد معدنی', d: 'Minerals', u: 'کیلو', r: ranges.minerals_kg || '2.85~4.59' },
    { id: 'bfm_kg', k: 'تودهٔ چربی', d: 'Body Fat Mass', u: 'کیلو', r: ranges.bfm_kg || '8.7~17.3' },
    { id: 'weight_kg', k: 'وزن', d: 'Weight', u: 'کیلو', r: ranges.weight_kg || '55.0~82.9' },
  ]
})

function barWidth(val: number, min: number, max: number): number {
  if (!val) return 15
  return Math.max(12, Math.min(88, Math.round(((val - min) / (max - min)) * 75 + 12)))
}

const mfBars = computed(() => [
  { k: 'وزن (کیلو)', v: form.weight_kg || '—', w: barWidth(num(form.weight_kg), 40, 140) },
  { k: 'عضلهٔ اسکلتی', v: form.smm_kg || '—', w: barWidth(num(form.smm_kg), 15, 55) },
  { k: 'تودهٔ چربی', v: form.bfm_kg || '—', w: barWidth(num(form.bfm_kg), 5, 50) },
])

const obBars = computed(() => [
  { k: 'BMI', v: form.bmi || '—', w: barWidth(num(form.bmi), 15, 42) },
  { k: 'درصد چربی (PBF)', v: form.pbf || '—', w: barWidth(num(form.pbf), 8, 50) },
])

function segEval(pct: number, isFat = false): { label: string; color: string } {
  if (!pct) return { label: '—', color: '#6a776f' }
  if (isFat) {
    if (pct > 160) return { label: 'بالا', color: '#a4321f' }
    if (pct < 80) return { label: 'پایین', color: '#7a5410' }
    return { label: 'نرمال', color: '#14553f' }
  }
  if (pct > 110) return { label: 'بالا', color: '#14553f' }
  if (pct < 90) return { label: 'پایین', color: '#a4321f' }
  return { label: 'نرمال', color: '#14553f' }
}

const leanCells = computed(() => {
  const mk = (p: string, s: string) => {
    const pct = num(form[`seg_lean_${s}_pct`])
    const ev = segEval(pct, false)
    return { p, v: form[`seg_lean_${s}_kg`] ? toFaDigits(form[`seg_lean_${s}_kg`]) : '—', pct: pct ? `${pct}%` : '—', e: ev.label, c: ev.color, blank: false }
  }
  return [
    mk('دست راست', 'ra'),
    mk('تنه', 'tr'),
    mk('دست چپ', 'la'),
    mk('پای راست', 'rl'),
    { p: '', v: '', pct: '', e: '', c: '#14553f', blank: true },
    mk('پای چپ', 'll'),
  ]
})

const fatCells = computed(() => {
  const mk = (p: string, s: string) => {
    const pct = num(form[`seg_fat_${s}_pct`])
    const ev = segEval(pct, true)
    return { p, v: form[`seg_fat_${s}_kg`] ? toFaDigits(form[`seg_fat_${s}_kg`]) : '—', pct: pct ? `${pct}%` : '—', e: ev.label, c: ev.color, blank: false }
  }
  return [
    mk('دست راست', 'ra'),
    mk('تنه', 'tr'),
    mk('دست چپ', 'la'),
    mk('پای راست', 'rl'),
    { p: '', v: '', pct: '', e: '', c: '#a4321f', blank: true },
    mk('پای چپ', 'll'),
  ]
})

const bmiStatus = computed(() => {
  const b = num(form.bmi)
  if (!b) return { text: '—', fg: '#5d6a63', bg: 'rgb(13 42 33 / .08)' }
  if (b >= 25) return { text: 'بیش از حد (Over)', fg: '#a4321f', bg: 'rgb(200 65 47 / .1)' }
  if (b < 18.5) return { text: 'کمتر از حد (Under)', fg: '#7a5410', bg: 'rgb(210 154 30 / .14)' }
  return { text: 'نرمال (Normal)', fg: '#14553f', bg: 'rgb(27 110 82 / .1)' }
})

const pbfStatus = computed(() => {
  const p = num(form.pbf)
  const isMale = String(form.gender).toLowerCase().startsWith('m')
  const hi = isMale ? 20 : 28
  const lo = isMale ? 10 : 18
  if (!p) return { text: '—', fg: '#5d6a63', bg: 'rgb(13 42 33 / .08)' }
  if (p > hi) return { text: 'بیش از حد (Over)', fg: '#a4321f', bg: 'rgb(200 65 47 / .1)' }
  if (p < lo) return { text: 'کمتر از حد (Under)', fg: '#7a5410', bg: 'rgb(210 154 30 / .14)' }
  return { text: 'نرمال (Normal)', fg: '#14553f', bg: 'rgb(27 110 82 / .1)' }
})

const wcRows = [
  { id: 'target_weight_kg', k: 'وزن هدف' },
  { id: 'weight_control_kg', k: 'کنترل وزن' },
  { id: 'fat_control_kg', k: 'کنترل چربی' },
  { id: 'muscle_control_kg', k: 'کنترل عضله' },
]

const rpRows = [
  { id: 'ffm_kg', k: 'تودهٔ بدون چربی', r: '42.0~67.4' },
  { id: 'bmr_kcal', k: 'متابولیسم پایه (BMR)', r: 'kcal' },
  { id: 'obesity_degree', k: 'درجهٔ چاقی', r: '90~110%' },
  { id: 'smi', k: 'SMI', r: 'kg/m²' },
  { id: 'recommended_kcal', k: 'کالری پیشنهادی دستگاه', r: 'kcal' },
]

onMounted(loadClient)
</script>

<template>
  <div class="inbody-page" data-testid="panel-client-inbody">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان › {{ isRevisit ? 'مراجعهٔ جدید' : 'مراجع جدید' }} › {{ client?.full_name || '...' }}</span>
        <h1>{{ mode === 'choose' ? 'اندازه‌گیری بدن' : mode === 'manual' ? 'اطلاعات بدن (بدون دستگاه)' : 'فایل InBody' }}</h1>
      </div>
      <div class="steps flow-steps" aria-label="مراحل">
        <template v-if="!isRevisit"><span class="st done"><i>✓</i>اطلاعات</span><span class="sep"></span></template>
        <span class="st" :class="mode === 'choose' ? 'on' : 'done'"><i>{{ mode === 'choose' ? (isRevisit ? '۱' : '۲') : '✓' }}</i>دستگاه InBody</span><span class="sep"></span>
        <span class="st" :class="{ on: mode !== 'choose' }"><i>{{ isRevisit ? '۲' : '۳' }}</i>{{ mode === 'manual' ? 'محاسبه و تأیید' : 'برگهٔ InBody' }}</span><span class="sep"></span>
        <span class="st"><i>{{ isRevisit ? '۳' : '۴' }}</i>بسته و فعال‌سازی</span>
      </div>
    </header>

    <!-- step: InBody device or not -->
    <section v-if="mode === 'choose'" class="chooser up" data-testid="visit-chooser">
      <h2>امروز با دستگاه InBody اندازه‌گیری شد؟</h2>
      <p>اگر برگهٔ InBody داری، عکس یا PDF آن را بارگذاری کن. اگر نه، قد، وزن و تاریخ تولد را وارد کن تا کالری و درشت‌مغذی‌ها محاسبه شود.</p>
      <div class="ch-grid">
        <button type="button" class="ch-card" data-testid="choose-inbody" @click="mode = 'inbody'">
          <span class="ch-ic">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2.5" width="12" height="19" rx="3" /><path d="M9 6.5h6M9 10h6" /><circle cx="12" cy="15.5" r="2.4" /></svg>
          </span>
          <b>بله، با دستگاه InBody</b>
          <small>بارگذاری عکس یا PDF برگه؛ هوش مصنوعی همهٔ مقادیر را می‌خواند</small>
          <i aria-hidden="true">‹</i>
        </button>
        <button type="button" class="ch-card alt" data-testid="no-inbody-toggle" @click="mode = 'manual'">
          <span class="ch-ic">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h16" /><path d="M7 20V9M12 20V4M17 20v-7" /></svg>
          </span>
          <b>نه، بدون دستگاه</b>
          <small>ورود تاریخ تولد، قد، دور مچ و وزن؛ محاسبهٔ کالری پایه و برنامه</small>
          <i aria-hidden="true">‹</i>
        </button>
      </div>
      <div class="ch-foot">
        <router-link :to="`/clients/${clientId}`" class="btn gh">بازگشت به پروندهٔ مراجع</router-link>
      </div>
    </section>

    <NoInbodyEstimate v-else-if="mode === 'manual'" :client-id="clientId" :client="client" @cancel="mode = 'choose'" />

    <template v-else>
    <nav class="m-wiz" aria-label="مراحل InBody در موبایل">
      <button
        v-for="(label, i) in MOBILE_STEPS"
        :key="label"
        type="button"
        class="m-wiz-i"
        :class="{ on: mobileStep === i, done: mobileStep > i, off: i > 0 && !hasScan }"
        :disabled="i > 0 && !hasScan"
        @click="mobileStep = i"
      >
        <span class="m-wiz-n">{{ mobileStep > i ? '✓' : toFaDigits(i + 1) }}</span>
        <span class="m-wiz-t">{{ label }}</span>
      </button>
    </nav>

    <!-- upload -->
    <section class="card up upload-sec" :class="{ 'm-step-hide': mobileStep !== 0 }">
      <div
        class="dropzone"
        :class="{ dragging }"
        @dragover.prevent="dragging = true"
        @dragleave.prevent="dragging = false"
        @drop.prevent="onDrop"
      >
        <input
          ref="fileInput"
          type="file"
          accept="application/pdf,image/*,.heic,.heif"
          hidden
          data-testid="inbody-file-input"
          @change="onInputChange"
        />
        <span aria-hidden="true" class="up-ico">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 16V4M7 9l5-5 5 5" />
            <path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" />
          </svg>
        </span>
        <div class="up-txt">
          <b>فایل خروجی دستگاه را اینجا بکش یا انتخاب کن</b>
          <span class="sub">عکس برگهٔ InBody، PDF یا خروجی دستگاه · هوش مصنوعی همهٔ مقادیر را می‌خواند</span>
        </div>
        <button type="button" class="btn gh" :disabled="scanning" @click="triggerFilePick">انتخاب فایل</button>
        <span v-if="scanning" aria-hidden="true" class="scan-line" />
      </div>

      <div class="up-status">
        <div class="file-row">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6a776f" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 3h9l4 4v14H6z" />
          </svg>
          <span dir="ltr">{{ scan?.file_name || 'هنوز فایلی بارگذاری نشده' }}</span>
        </div>

        <span v-if="scanning" class="tag tag-scan">
          <span aria-hidden="true" class="spinner" />
          {{ compressing ? 'در حال فشرده‌سازی عکس…' : 'هوش مصنوعی در حال خواندن برگه…' }}
        </span>

        <template v-else-if="hasScan">
          <div class="tags-row">
            <span class="tag tag-ok">✓ {{ toFaDigits(scan.extracted_count || 28) }} مقدار استخراج شد</span>
            <span v-if="(scan.review_count || 0) > 0" class="tag tag-warn">{{ toFaDigits(scan.review_count) }} مورد را بررسی کن</span>
            <span v-if="editsCount > 0" class="tag tag-edit">{{ toFaDigits(editsCount) }} مورد ویرایش شد</span>
          </div>
          <span v-if="scan.name_on_sheet" class="sub" style="font-size: 11.5px">
            نام داخل فایل: <span dir="ltr">{{ scan.name_on_sheet }}</span> ·
            <strong v-if="scan.name_match === false" style="color: #c8412f">با مراجع «{{ client?.full_name }}» تطابق ندارد — لطفاً بررسی کن!</strong>
            <span v-else>با مراجع «{{ client?.full_name }}» تطابق دارد.</span>
          </span>
        </template>
      </div>
      <div v-if="hasScan" class="m-step-nav">
        <span />
        <button type="button" class="btn pri" @click="mobileStep = 1">بعدی · ترکیب بدن</button>
      </div>
    </section>

    <!-- extracted report sheet -->
    <section v-if="hasScan" class="sheet up" aria-label="گزارش استخراج‌شدهٔ InBody" style="animation-delay: 0.08s">
      <div v-if="scan?.is_simulated" class="sim-banner" role="status">
        حالت آزمایشی — این اعداد از فایل خوانده نشده‌اند
      </div>
      <div class="sheet-head" :class="{ 'm-step-hide': mobileStep === 0 }">
        <div class="sheet-brand">
          <b dir="ltr">InBody</b>
          <span class="sub" dir="ltr">[{{ scan.device_model || 'InBody270' }}]</span>
        </div>
        <span class="sub">مقادیر خط‌چین قابل ویرایش‌اند · زرد = اطمینان کم هوش مصنوعی</span>
      </div>

      <!-- header row (5 columns) -->
      <div class="head-grid" :class="{ 'm-step-hide': mobileStep !== 1 }">
        <div class="head-cell">
          <span class="sub" style="font-size: 11px">شناسه</span>
          <input v-model="form.id_code" :class="fieldCls('id_code')" style="width: 100%; text-align: right" dir="ltr" aria-label="شناسه" @input="markEdited('id_code')" />
        </div>
        <div class="head-cell">
          <span class="sub" style="font-size: 11px">قد</span>
          <input v-model="form.height_cm" :class="fieldCls('height_cm')" style="width: 100%; text-align: right" dir="ltr" aria-label="قد" data-testid="inbody-field-height_cm" @input="markEdited('height_cm')" />
        </div>
        <div class="head-cell">
          <span class="sub" style="font-size: 11px">سن</span>
          <input v-model="form.age" :class="fieldCls('age')" style="width: 100%; text-align: right" dir="ltr" aria-label="سن" @input="markEdited('age')" />
        </div>
        <div class="head-cell">
          <span class="sub" style="font-size: 11px">جنسیت</span>
          <input v-model="form.gender" :class="fieldCls('gender')" style="width: 100%; text-align: right" dir="ltr" aria-label="جنسیت" @input="markEdited('gender')" />
        </div>
        <div class="head-cell">
          <span class="sub" style="font-size: 11px">تاریخ و ساعت تست</span>
          <input v-model="form.scan_datetime" :class="fieldCls('scan_datetime')" style="width: 100%; text-align: right" dir="ltr" aria-label="تاریخ و ساعت تست" @input="markEdited('scan_datetime')" />
        </div>
      </div>

      <div class="sheet-cols">
        <!-- left (main) column -->
        <div class="col-main" :class="{ 'm-step-hide': mobileStep !== 1 }">
          <div>
            <h3 class="sec">تحلیل ترکیب بدن <span class="sub" dir="ltr">Body Composition Analysis</span></h3>
            <table class="rt">
              <tbody>
                <tr v-for="c in compRows" :key="c.id">
                  <td class="k">{{ c.k }}</td>
                  <td class="sub">{{ c.d }}</td>
                  <td style="text-align: center">
                    <input
                      v-model="form[c.id]"
                      :class="fieldCls(c.id)"
                      :aria-label="c.k"
                      :data-testid="`inbody-field-${c.id}`"
                      @input="markEdited(c.id)"
                    />
                    <span class="sub"> {{ c.u }}</span>
                  </td>
                  <td class="r">({{ c.r }})</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div>
            <h3 class="sec">تحلیل عضله و چربی <span class="sub" dir="ltr">Muscle-Fat Analysis</span></h3>
            <div v-for="m in mfBars" :key="m.k" class="scale">
              <b style="font-size: 13px">{{ m.k }}</b>
              <div class="track" dir="ltr">
                <div class="zones"><span>Under</span><span>Normal</span><span>Over</span></div>
                <span class="fill" :style="{ width: m.w + '%' }"><b>{{ m.v }}</b></span>
              </div>
            </div>
          </div>

          <div>
            <h3 class="sec">تحلیل چاقی <span class="sub" dir="ltr">Obesity Analysis</span></h3>
            <div v-for="m in obBars" :key="m.k" class="scale">
              <b style="font-size: 13px">{{ m.k }}</b>
              <div class="track" dir="ltr">
                <div class="zones"><span>Under</span><span>Normal</span><span>Over</span></div>
                <span class="fill" :style="{ width: m.w + '%' }"><b>{{ m.v }}</b></span>
              </div>
            </div>
          </div>

          <div class="seg-pair">
            <div style="flex: 1 1 260px">
              <h3 class="sec">تحلیل بخشی عضله</h3>
              <div class="seg">
                <div v-for="(s, idx) in leanCells" :key="idx" :style="{ visibility: s.blank ? 'hidden' : 'visible' }">
                  <span>{{ s.p }}</span>
                  <b>{{ s.v }}</b>
                  <span dir="ltr">{{ s.pct }}</span>
                  <em :style="{ color: s.c }">{{ s.e }}</em>
                </div>
              </div>
            </div>
            <div style="flex: 1 1 260px">
              <h3 class="sec">تحلیل بخشی چربی</h3>
              <div class="seg">
                <div v-for="(s, idx) in fatCells" :key="idx" :style="{ visibility: s.blank ? 'hidden' : 'visible' }">
                  <span>{{ s.p }}</span>
                  <b>{{ s.v }}</b>
                  <span dir="ltr">{{ s.pct }}</span>
                  <em :style="{ color: s.c }">{{ s.e }}</em>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- right column -->
        <div class="col-side" :class="{ 'm-step-hide': mobileStep !== 2 }">
          <div>
            <h3 class="sec">امتیاز InBody</h3>
            <div style="display: flex; align-items: baseline; gap: 6px">
              <input
                v-model="form.inbody_score"
                :class="fieldCls('inbody_score')"
                style="width: 70px; font-size: 32px; height: 44px"
                aria-label="امتیاز"
                data-testid="inbody-field-inbody_score"
                @input="markEdited('inbody_score')"
              />
              <span class="sub">از ۱۰۰</span>
            </div>
          </div>

          <div>
            <h3 class="sec">کنترل وزن</h3>
            <div v-for="k in wcRows" :key="k.id" class="kv">
              <span>{{ k.k }}</span>
              <input
                v-model="form[k.id]"
                :class="fieldCls(k.id)"
                :aria-label="k.k"
                :data-testid="`inbody-field-${k.id}`"
                @input="markEdited(k.id)"
              />
            </div>
          </div>

          <div>
            <h3 class="sec">ارزیابی چاقی</h3>
            <div class="kv">
              <span>BMI</span>
              <span class="tag" :style="{ color: bmiStatus.fg, background: bmiStatus.bg }">{{ bmiStatus.text }}</span>
            </div>
            <div class="kv">
              <span>PBF</span>
              <span class="tag" :style="{ color: pbfStatus.fg, background: pbfStatus.bg }">{{ pbfStatus.text }}</span>
            </div>
            <div class="kv">
              <span>نسبت دور کمر به باسن</span>
              <input v-model="form.whr" :class="fieldCls('whr')" aria-label="نسبت دور کمر به باسن" @input="markEdited('whr')" />
            </div>
            <div class="kv">
              <span>چربی احشایی</span>
              <input v-model="form.visceral_level" :class="fieldCls('visceral_level')" aria-label="سطح چربی احشایی" data-testid="inbody-field-visceral_level" @input="markEdited('visceral_level')" />
            </div>
          </div>

          <div>
            <h3 class="sec">پارامترهای تحقیقاتی</h3>
            <div v-for="k in rpRows" :key="k.id" class="kv">
              <span>{{ k.k }}</span>
              <span style="display: flex; align-items: center; gap: 6px">
                <input
                  v-model="form[k.id]"
                  :class="fieldCls(k.id)"
                  :aria-label="k.k"
                  :data-testid="`inbody-field-${k.id}`"
                  @input="markEdited(k.id)"
                />
                <small>{{ k.r }}</small>
              </span>
            </div>
          </div>
        </div>
      </div>
      <div v-if="hasScan" class="m-step-nav sheet-nav">
        <button v-if="mobileStep === 1" type="button" class="btn gh" @click="mobileStep = 0">قبلی</button>
        <button v-if="mobileStep === 1" type="button" class="btn pri" @click="mobileStep = 2">بعدی · امتیاز و کنترل</button>
        <button v-if="mobileStep === 2" type="button" class="btn gh" @click="mobileStep = 1">قبلی</button>
        <span v-if="mobileStep === 2" class="sub" style="align-self: center">آمادهٔ تأیید؟ از نوار پایین ادامه بده.</span>
      </div>
    </section>

    <div class="up footer-bar">
      <button type="button" class="btn gh" @click="mode = 'choose'">مرحلهٔ قبل</button>
      <div class="footer-acts">
        <button type="button" class="btn gh" :disabled="scanning" @click="rescanExisting">استخراج دوباره</button>
        <button
          type="button"
          class="btn pri"
          :disabled="confirming || !hasScan"
          data-testid="inbody-confirm-btn"
          @click="confirmAndContinue"
        >
          {{ confirming ? 'در حال ثبت…' : 'تأیید داده‌ها و ادامه' }}
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M19 12H5M11 6l-6 6 6 6" />
          </svg>
        </button>
      </div>
    </div>
  </template>
  </div>
</template>

<style scoped>
.chooser {
  border-radius: 18px;
  padding: 24px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.82), rgb(255 255 255 / 0.56));
  border: 1px solid rgb(255 255 255 / 0.8);
  box-shadow: 0 18px 40px -26px rgb(13 42 33 / 0.35);
}
.chooser h2 { margin: 0; font-size: 20px; font-weight: 900; color: #0d2a21; }
.chooser > p { margin: 6px 0 18px; font-size: 13px; line-height: 1.9; color: #5d6a63; }
.ch-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; }
.ch-card {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  text-align: start;
  padding: 20px 20px 18px;
  border-radius: 18px;
  border: 1.5px solid rgb(27 110 82 / 0.25);
  background: #fff;
  font: inherit;
  cursor: pointer;
  transition: transform 0.15s, box-shadow 0.15s, border-color 0.15s;
}
.ch-card:hover { transform: translateY(-2px); border-color: #1b6e52; box-shadow: 0 16px 30px -18px rgb(15 74 55 / 0.6); }
.ch-card b { font-size: 16px; font-weight: 900; color: #0d2a21; }
.ch-card small { font-size: 12.5px; line-height: 1.8; color: #5d6a63; }
.ch-card > i { position: absolute; left: 18px; top: 50%; margin-top: -14px; font-style: normal; font-size: 26px; color: #1b6e52; }
.ch-ic { width: 52px; height: 52px; border-radius: 15px; display: grid; place-items: center; color: #fff; background: linear-gradient(150deg, #1b6e52, #0f4a37); margin-bottom: 6px; }
.ch-card.alt { border-color: rgb(201 162 90 / 0.4); }
.ch-card.alt:hover { border-color: #b08a45; }
.ch-card.alt .ch-ic { background: linear-gradient(150deg, #d4ad62, #a8813a); }
.ch-foot { margin-top: 16px; display: flex; }
.inbody-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding-bottom: 16px;
  border-bottom: 1px solid rgb(13 42 33 / 0.08);
}
.top h1 {
  margin: 2px 0 0;
  font-size: 24px;
  font-weight: 900;
}
.crumb {
  font-size: 12px;
  font-weight: 600;
  color: #6a776f;
}
.card {
  position: relative;
  border-radius: 14px;
  padding: 18px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5));
  backdrop-filter: blur(22px) saturate(170%);
  -webkit-backdrop-filter: blur(22px) saturate(170%);
  border: 1px solid rgb(255 255 255 / 0.75);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35);
  min-width: 0;
}
.sub {
  font-size: 12px;
  font-weight: 600;
  color: #5d6a63;
}
.btn {
  min-height: 40px;
  padding: 0 16px;
  border-radius: 9px;
  border: 0;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font: 800 13px/1 Vazirmatn, sans-serif;
  text-decoration: none;
}
.btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.btn.pri {
  color: #fff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 10px 22px -12px rgb(15 74 55 / 0.8);
}
.btn.gh {
  color: #0d2a21;
  background: rgb(255 255 255 / 0.75);
  border: 1px solid rgb(13 42 33 / 0.1);
}
.steps {
  display: flex;
  align-items: center;
  gap: 10px;
}
.st {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  font-weight: 800;
  color: #8a968f;
  white-space: nowrap;
}
.st i {
  width: 26px;
  height: 26px;
  border-radius: 7px;
  display: grid;
  place-items: center;
  font-style: normal;
  font-size: 12px;
  background: rgb(13 42 33 / 0.07);
  color: #6a776f;
}
.st.on {
  color: #0d2a21;
}
.st.on i {
  background: #0f4a37;
  color: #fff;
}
.st.done i {
  background: #c9a25a;
  color: #fff;
}
.sep {
  width: 40px;
  height: 2px;
  background: rgb(13 42 33 / 0.12);
  border-radius: 2px;
}
.upload-sec {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
}
.dropzone {
  flex: 1 1 360px;
  position: relative;
  overflow: hidden;
  border-radius: 12px;
  border: 1.5px dashed rgb(27 110 82 / 0.4);
  background: rgb(255 255 255 / 0.55);
  padding: 18px;
  display: flex;
  align-items: center;
  gap: 14px;
  transition: background 0.15s, border-color 0.15s;
}
.dropzone.dragging {
  background: rgb(27 110 82 / 0.08);
  border-color: #1b6e52;
}
.up-ico {
  width: 48px;
  height: 48px;
  border-radius: 10px;
  display: grid;
  place-items: center;
  color: #14553f;
  background: rgb(27 110 82 / 0.1);
  flex: 0 0 auto;
}
.up-txt {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 3px;
}
.up-txt b {
  font-size: 14px;
}
.scan-line {
  position: absolute;
  left: 0;
  right: 0;
  height: 2px;
  background: linear-gradient(90deg, transparent, #c9a25a, transparent);
  animation: scanl 1.2s linear infinite;
}
.up-status {
  flex: 1 1 320px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.file-row {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 13px;
  font-weight: 700;
}
.tags-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 11.5px;
  font-weight: 800;
  padding: 4px 9px;
  border-radius: 6px;
}
.tag-scan {
  color: #14553f;
  background: rgb(27 110 82 / 0.1);
}
.tag-ok {
  color: #14553f;
  background: rgb(27 110 82 / 0.1);
}
.tag-warn {
  color: #7a5410;
  background: rgb(210 154 30 / 0.16);
}
.tag-edit {
  color: #7a5a22;
  background: rgb(201 162 90 / 0.18);
}
.spinner {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  border: 2px solid rgb(27 110 82 / 0.3);
  border-top-color: #1b6e52;
  animation: spin 0.8s linear infinite;
}
/* report sheet */
.sheet {
  border-radius: 10px;
  background: #ffffff;
  box-shadow: 0 0 0 1px rgb(13 42 33 / 0.08), 0 24px 50px -30px rgb(13 42 33 / 0.4);
  padding: 22px 26px;
  font-size: 13px;
  color: #1f2a25;
}
.sim-banner {
  margin: 0 0 12px;
  padding: 10px 12px;
  border-radius: 12px;
  background: rgb(210 154 30 / 0.16);
  color: #7a5410;
  font-size: 12.5px;
  font-weight: 800;
  border: 1px solid rgb(210 154 30 / 0.35);
}
.sheet-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 10px;
  border-bottom: 3px solid #0f4a37;
  padding-bottom: 10px;
  margin-bottom: 14px;
}
.sheet-brand {
  display: flex;
  align-items: center;
  gap: 10px;
}
.sheet-brand b {
  font-size: 26px;
  font-weight: 900;
  color: #0f4a37;
  letter-spacing: -0.02em;
}
.head-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 10px;
  padding-bottom: 12px;
  margin-bottom: 14px;
  border-bottom: 1px solid #e3e7e4;
}
.head-cell {
  display: flex;
  flex-direction: column;
  gap: 4px;
  border-right: 2px solid #dfe4e0;
  padding-right: 10px;
}
.sheet-cols {
  display: flex;
  flex-wrap: wrap;
  gap: 24px;
}
.col-main {
  flex: 2 1 560px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.col-side {
  flex: 1 1 280px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 16px;
  border-right: 1px solid #e3e7e4;
  padding-right: 20px;
}
.sec {
  margin: 0 0 8px;
  font-size: 15px;
  font-weight: 900;
  color: #3a4a43;
  border-bottom: 1px solid #d7dcd8;
  padding-bottom: 6px;
}
.ev {
  width: 64px;
  height: 28px;
  border: 0;
  border-bottom: 1.5px dashed rgb(13 42 33 / 0.25);
  background: transparent;
  font: 800 14px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
  text-align: center;
  outline: none;
  padding: 0;
}
.ev:focus {
  border-bottom-color: #1b6e52;
  background: rgb(27 110 82 / 0.06);
}
.ev.edited {
  border-bottom-color: #c9a25a;
  background: rgb(201 162 90 / 0.12);
}
.ev.low {
  background: rgb(210 154 30 / 0.14);
  border-bottom-color: #d29a1e;
}
.rt {
  width: 100%;
  border-collapse: collapse;
}
.rt td {
  padding: 7px 8px;
  border-bottom: 1px solid #eef0ee;
}
.rt td.k {
  font-weight: 700;
  color: #3a4a43;
}
.rt td.r {
  font-size: 11.5px;
  color: #6a776f;
  direction: ltr;
  text-align: left;
  white-space: nowrap;
}
.scale {
  display: grid;
  grid-template-columns: 110px 1fr;
  align-items: center;
  gap: 10px;
  padding: 7px 0;
  border-bottom: 1px solid #eef0ee;
}
.track {
  position: relative;
  height: 30px;
}
.zones {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  display: grid;
  grid-template-columns: 1fr 1fr 3fr;
  font-size: 10px;
  font-weight: 700;
  color: #8a968f;
  text-align: center;
}
.zones span:nth-child(2) {
  background: rgb(27 110 82 / 0.08);
  border-radius: 3px;
}
.fill {
  position: absolute;
  bottom: 4px;
  left: 0;
  height: 9px;
  border-radius: 2px;
  background: linear-gradient(90deg, #3a4a43, #0d2a21);
}
.fill b {
  position: absolute;
  left: calc(100% + 6px);
  top: -5px;
  font-size: 13px;
  font-weight: 900;
  color: #0d2a21;
  white-space: nowrap;
}
.seg-pair {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
}
.seg {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 6px;
  text-align: center;
}
.seg div {
  border-radius: 8px;
  background: #f4f6f4;
  padding: 8px 4px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.seg b {
  font-size: 14px;
  font-weight: 900;
}
.seg span {
  font-size: 11px;
  color: #6a776f;
}
.seg em {
  font-style: normal;
  font-size: 11px;
  font-weight: 800;
}
.kv {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 6px 0;
  border-bottom: 1px solid #eef0ee;
  gap: 8px;
}
.kv span {
  font-weight: 700;
  color: #3a4a43;
}
.kv small {
  font-size: 11px;
  color: #6a776f;
  direction: ltr;
}
.footer-bar {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
}
@keyframes up {
  from { opacity: 0; transform: translateY(12px); }
  to { opacity: 1; transform: none; }
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
@keyframes scanl {
  0% { top: 0; }
  100% { top: 100%; }
}
.up {
  animation: up 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.m-wiz, .m-step-nav { display: none; }
.footer-acts { display: flex; gap: 8px; flex-wrap: wrap; }
@media (max-width: 900px) {
  .flow-steps {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }
  .flow-steps .sep { display: none; }
  .flow-steps .st {
    flex-direction: column;
    gap: 6px;
    text-align: center;
    white-space: normal;
    font-size: 11px;
    line-height: 1.35;
    padding: 8px 4px;
    border-radius: 10px;
    background: rgb(13 42 33 / 0.04);
  }
  .flow-steps .st.on { background: rgb(27 110 82 / 0.1); }
  .m-wiz {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }
  .m-wiz-i {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 10px 4px;
    border-radius: 12px;
    border: 1px solid rgb(13 42 33 / 0.08);
    background: rgb(255 255 255 / 0.7);
    cursor: pointer;
    font-family: Vazirmatn, sans-serif;
    color: #4f5d56;
  }
  .m-wiz-i.on {
    border-color: #1b6e52;
    background: rgb(27 110 82 / 0.1);
    color: #0d2a21;
  }
  .m-wiz-i.done .m-wiz-n { background: #1b6e52; color: #fff; }
  .m-wiz-i.off { opacity: 0.45; cursor: not-allowed; }
  .m-wiz-n {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 12px;
    font-weight: 900;
    background: rgb(13 42 33 / 0.08);
  }
  .m-wiz-i.on .m-wiz-n { background: #0f4a37; color: #fff; }
  .m-wiz-t { font-size: 11px; font-weight: 800; text-align: center; line-height: 1.3; }
  .m-step-hide { display: none !important; }
  .m-step-nav {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    width: 100%;
    padding-top: 8px;
  }
  .m-step-nav .btn { flex: 1; min-height: 44px; }
  .sheet-nav { margin-top: 12px; padding-top: 12px; border-top: 1px solid rgb(13 42 33 / 0.08); }
  .head-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .head-cell { border-right: 0; padding-right: 0; border-bottom: 1px solid #e3e7e4; padding-bottom: 8px; }
  .sheet-cols { flex-direction: column; gap: 16px; }
  .col-main, .col-side { flex: 1 1 auto; width: 100%; border: 0; padding: 0; }
  .scale { grid-template-columns: 1fr; gap: 6px; }
  .seg { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .ev { font-size: 16px; height: 36px; width: 72px; }
  .footer-bar { flex-direction: column; align-items: stretch; }
  .footer-acts { width: 100%; flex-direction: column; }
  .footer-bar .btn { width: 100%; min-height: 48px; }
  .sheet-brand b { font-size: 20px; }
  .rt { display: block; width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
  .upload-sec { flex-direction: column; align-items: stretch; }
}
@media (max-width: 430px) {
  .head-grid { grid-template-columns: 1fr; }
  .seg { grid-template-columns: 1fr 1fr; }
}
</style>
