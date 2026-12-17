<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import {
  buildJalaliMonthGrid,
  formatJalaliShort,
  formatJalaliWeekdayShort,
  formatNumber,
  formatTimeFa,
  gregorianToJalali,
  ImagePrepareError,
  imagePrepareErrorMessage,
  LatestOtpCard,
  AvatarUploader,
  prepareUploadImage,
  toFaDigits,
} from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'
import ClientPushCard from '../components/ClientPushCard.vue'
import ClientCareCard from '../components/ClientCareCard.vue'

const route = useRoute()
const toast = usePanelToastStore()
const clientId = computed(() => Number(route.params.id))

const data = ref<any>(null)
const selectedPeriodIdx = ref(0)
const logView = ref<'week' | 'month'>('week')
const selectedDayIso = ref('')
const commTab = ref<'chat' | 'sms' | 'app'>('chat')
const noteDraft = ref('')
const savingNote = ref(false)
const photoInput = ref<HTMLInputElement | null>(null)
const progressCompressing = ref(false)
const quickMsgModal = ref<'app' | 'sms' | null>(null)
const quickMsgBody = ref('')
const sendingQuick = ref(false)
let otpPoll: number | null = null

// ---------- InBody sheets: full-size viewer + delete ----------
const sheetView = ref<any>(null)
const deletingSheet = ref<number | null>(null)
async function deleteSheet(sh: any) {
  const when = sh.scan_date ? formatJalaliShort(sh.scan_date) : formatJalaliShort(sh.created_at)
  if (!window.confirm(`برگهٔ InBody تاریخ ${when} حذف شود؟ فایل و وزن ثبت‌شده از آن هم پاک می‌شود و قابل برگشت نیست.`)) return
  deletingSheet.value = sh.id
  try {
    await panelApi.delete(`/inbody/${sh.id}`)
    sheetView.value = null
    toast.ok('برگهٔ InBody حذف شد.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    deletingSheet.value = null
  }
}

async function load() {
  try {
    const res = await panelApi.get(`/clients/${clientId.value}`)
    data.value = res.data
    const progs = res.data.client?.programs || res.data.programs || []
    selectedPeriodIdx.value = Math.max(0, progs.length - 1)
    const days = res.data.summaries_30d || res.data.recent_days || []
    selectedDayIso.value = days[days.length - 1]?.day || new Date().toISOString().slice(0, 10)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function refreshOtp() {
  if (!clientId.value) return
  try {
    const { data: res } = await panelApi.get(`/clients/${clientId.value}/latest-otp`)
    if (data.value) data.value.latest_otp = res.latest_otp
  } catch {
    // silent — profile already loaded
  }
}

onMounted(() => {
  load()
  otpPoll = window.setInterval(refreshOtp, 4000)
})

onUnmounted(() => {
  if (otpPoll) window.clearInterval(otpPoll)
})

const client = computed(() => data.value?.client || {})

async function uploadAvatar(blob: Blob, onProgress: (p: number) => void) {
  const fd = new FormData()
  fd.append('photo', blob, 'avatar.webp')
  const { data: res } = await panelApi.post(`/clients/${clientId.value}/avatar`, fd, {
    onUploadProgress: (e) => e.total && onProgress((e.loaded / e.total) * 100),
  })
  if (data.value?.client) data.value.client.avatar_url = res.avatar_url
  toast.ok('عکس مراجع ذخیره شد')
}

async function removeAvatar() {
  await panelApi.delete(`/clients/${clientId.value}/avatar`)
  if (data.value?.client) data.value.client.avatar_url = null
  toast.ok('عکس مراجع حذف شد')
}
const programs = computed(() => data.value?.client?.programs || data.value?.programs || [])
const activeProgram = computed(() => programs.value[selectedPeriodIdx.value] || data.value?.active_program || null)
const inbodyScans = computed(() => data.value?.client?.inbody_scans || data.value?.inbody_scans || [])
const latestScan = computed(() => inbodyScans.value[0] || null)
const latestOtp = computed(() => data.value?.latest_otp || null)

// Weight series across all periods
const weightSeries = computed(() => data.value?.weight_summary?.series || data.value?.weight_series || [])
const weightStats = computed(() => {
  const s = weightSeries.value
  const first = s[0]?.weight_kg ?? latestScan.value?.weight_kg ?? null
  const last = s[s.length - 1]?.weight_kg ?? latestScan.value?.weight_kg ?? null
  const totalDelta = first != null && last != null ? +(last - first).toFixed(1) : null
  const target = latestScan.value?.target_weight_kg ?? null
  const toGoal = last != null && target != null ? +Math.max(0, last - target).toFixed(1) : null
  return { first, last, totalDelta, target, toGoal }
})

const chartGeometry = computed(() => {
  const s = weightSeries.value
  if (!s.length) return { pts: '', dots: [], minW: 60, midW: 75, maxW: 90 }
  const ws = s.map((x: any) => Number(x.weight_kg))
  const minW = Math.floor(Math.min(...ws) - 2)
  const maxW = Math.ceil(Math.max(...ws) + 2)
  const span = Math.max(4, maxW - minW)
  const X0 = 44
  const X1 = 748
  const step = s.length > 1 ? (X1 - X0) / (s.length - 1) : 0
  const dots = s.map((pt: any, i: number) => {
    const x = s.length > 1 ? X0 + i * step : (X0 + X1) / 2
    const y = 14 + ((maxW - Number(pt.weight_kg)) / span) * 172
    return { x: x.toFixed(1), y: y.toFixed(1), w: pt.weight_kg, d: formatJalaliShort(pt.day) }
  })
  return {
    pts: dots.map((d: any) => `${d.x},${d.y}`).join(' '),
    dots,
    minW,
    midW: Math.round((minW + maxW) / 2),
    maxW,
  }
})

// Daily logs week + month
const recentDays = computed(() => data.value?.summaries_30d || data.value?.recent_days || [])
const recentLogs = computed(() => data.value?.recent_logs || [])
const dailyCap = computed(() => Number(activeProgram.value?.daily_kcal || 1400))

const weekBars = computed(() => {
  const list = recentDays.value.slice(-7)
  const C: Record<string, string> = { ok: '#1f8a5f', over: '#c8412f', partial: '#d29a1e', near: '#d29a1e', none: '#b9c2bd' }
  return list.map((d: any) => {
    const k = Math.round(Number(d.kcal_consumed || 0))
    const st = d.status || (k > 0 ? 'ok' : 'none')
    return {
      iso: d.day,
      wd: formatJalaliWeekdayShort(d.day),
      date: formatJalaliShort(d.day),
      k: k ? formatNumber(k) : '—',
      kColor: st === 'over' ? '#a4321f' : '#0d2a21',
      h: Math.min(130, Math.round((k / Math.max(dailyCap.value * 1.25, 1)) * 130)),
      c: C[st] || '#b9c2bd',
      st,
      meals: d.meals || [],
      kcal_consumed: k,
    }
  })
})

const selectedDayObj = computed(() => {
  return recentDays.value.find((d: any) => d.day === selectedDayIso.value) || weekBars.value[weekBars.value.length - 1] || null
})

const monthGrid = computed(() => {
  const now = new Date()
  const j = gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate())
  const g = buildJalaliMonthGrid(j.jy, j.jm)
  const map: Record<string, any> = {}
  for (const d of recentDays.value) map[d.day] = d
  const C: Record<string, string> = { ok: '#1f8a5f', over: '#c8412f', partial: '#d29a1e', near: '#d29a1e' }
  return {
    title: `${g.monthName} ${toFaDigits(g.jy)}`,
    cells: g.cells.map((c, i) => {
      if (c.blank || !c.iso) return { key: `b-${i}`, t: '', fg: '', bg: 'transparent', iso: '' }
      const st = map[c.iso]?.status || 'none'
      return {
        key: c.iso,
        iso: c.iso,
        t: toFaDigits(c.jDay),
        fg: C[st] ? '#ffffff' : '#6a776f',
        bg: C[st] || 'rgb(13 42 33 / 0.06)',
      }
    }),
  }
})

const comms = computed(() => {
  const c = data.value?.communications || {}
  if (commTab.value === 'chat') return c.chat || []
  if (commTab.value === 'sms') return c.sms || []
  return c.app || []
})

async function toggleChat() {
  try {
    const nextClosed = !client.value.chat_closed
    await panelApi.post(`/clients/${clientId.value}/chat-toggle`, { chat_enabled: !nextClosed })
    data.value.client.chat_closed = nextClosed
    toast.ok(nextClosed ? 'چت مراجع بسته شد.' : 'چت مراجع باز شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function addNote() {
  if (!noteDraft.value.trim() || savingNote.value) return
  savingNote.value = true
  try {
    const res = await panelApi.post(`/clients/${clientId.value}/notes`, { body: noteDraft.value.trim() })
    data.value.notes = [res.data.note || { id: Date.now(), body: noteDraft.value.trim(), created_at: new Date().toISOString() }, ...(data.value.notes || [])]
    noteDraft.value = ''
    toast.ok('یادداشت ذخیره شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    savingNote.value = false
  }
}

async function uploadProgressPhoto(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  if (!f) return
  progressCompressing.value = true
  try {
    const prepared = await prepareUploadImage(f, { preset: 'progress' })
    const fd = new FormData()
    fd.append('photo', prepared, prepared.name)
    await panelApi.post(`/clients/${clientId.value}/progress-photos`, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    toast.ok('عکس پیشرفت آپلود شد.')
    await load()
  } catch (err) {
    toast.error(err instanceof ImagePrepareError ? imagePrepareErrorMessage(err) : extractErrorMessage(err))
  } finally {
    progressCompressing.value = false
    if (photoInput.value) photoInput.value.value = ''
  }
}

async function sendQuickMessage() {
  if (!quickMsgBody.value.trim() || !quickMsgModal.value) return
  sendingQuick.value = true
  try {
    await panelApi.post('/broadcasts', {
      title: 'پیام از Heidari Diet',
      body: quickMsgBody.value.trim(),
      audience: 'selected',
      client_ids: [clientId.value],
      channel: quickMsgModal.value === 'sms' ? 'sms' : 'app',
    })
    toast.ok(quickMsgModal.value === 'sms' ? 'پیامک ارسال شد.' : 'پیغام داخل اپ ارسال شد.')
    quickMsgBody.value = ''
    quickMsgModal.value = null
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sendingQuick.value = false
  }
}
</script>

<template>
  <div class="prof-wrap">
    <input ref="photoInput" type="file" accept="image/*,.heic,.heif" class="sr" @change="uploadProgressPhoto" />

    <!-- header -->
    <header class="card up prof-hdr">
      <div class="hdr-l">
        <AvatarUploader
          :src="client.avatar_url"
          :name="client.full_name"
          :size="76"
          label="عکس مراجع"
          :uploader="uploadAvatar"
          :remover="removeAvatar"
          data-testid="client-avatar-uploader"
        />
        <div class="hdr-txt">
          <span class="crumb">مراجعان › پرونده</span>
          <h1>{{ client.full_name || 'در حال بارگذاری…' }}</h1>
          <span class="sub">
            <span dir="ltr">{{ client.code }}</span> · <span dir="ltr">{{ client.mobile }}</span>
            <template v-if="latestScan?.height_cm"> · قد {{ toFaDigits(latestScan.height_cm) }}</template>
          </span>
        </div>
      </div>
      <LatestOtpCard class="up otp-in-hdr" :otp="latestOtp" />
      <div class="hdr-r">
        <span v-if="activeProgram" class="pill green">
          برنامهٔ فعال · {{ toFaDigits(activeProgram.days_remaining ?? 0) }} روز مانده
        </span>
        <span v-else class="pill red">بدون برنامهٔ فعال</span>
        <router-link :to="`/clients/${clientId}/food-logs`" class="btn gh" data-testid="profile-food-logs">غذاهای ثبت‌شده</router-link>
        <router-link :to="{ path: '/chat', query: { client: String(clientId) } }" class="btn gh">چت</router-link>
        <button type="button" class="btn gh" @click="quickMsgModal = 'app'">پیغام داخل اپ</button>
        <button type="button" class="btn gold" @click="quickMsgModal = 'sms'">پیامک</button>
        <router-link :to="{ path: `/clients/${clientId}/inbody`, query: { visit: 'new' } }" class="btn pri" data-testid="profile-new-visit">مراجعهٔ جدید / تمدید</router-link>
      </div>
    </header>

    <!-- period selector -->
    <div v-if="programs.length" class="period-bar up">
      <div class="tabs" role="tablist">
        <button
          v-for="(p, idx) in programs"
          :key="p.id"
          type="button"
          :class="{ on: selectedPeriodIdx === idx }"
          @click="selectedPeriodIdx = idx"
        >
          دورهٔ {{ toFaDigits(idx + 1) }} {{ p.status === 'active' ? '(فعال)' : '' }} · {{ formatJalaliShort(p.starts_on) }} تا {{ formatJalaliShort(p.ends_on) }}
        </button>
      </div>
      <span v-if="activeProgram" class="sub">سقف روزانه: {{ formatNumber(activeProgram.daily_kcal) }} کالری</span>
    </div>

    <div class="cols">
      <!-- main column -->
      <div class="col-main">
        <!-- weight chart -->
        <section class="card up">
          <div class="row-between">
            <h2 class="h2">تغییر وزن</h2>
            <span class="sub">روند وزنی در تمام دوره‌ها</span>
          </div>
          <div class="w-stats">
            <div class="stat dark-stat">
              <span class="stat-k">کل کاهش وزن</span>
              <b dir="ltr">{{ weightStats.totalDelta != null ? `${weightStats.totalDelta > 0 ? '+' : ''}${weightStats.totalDelta} kg` : '—' }}</b>
            </div>
            <div class="stat">
              <span class="sub">وزن شروع</span>
              <b>{{ weightStats.first != null ? `${toFaDigits(weightStats.first)} کیلو` : '—' }}</b>
            </div>
            <div class="stat">
              <span class="sub">وزن فعلی</span>
              <b>{{ weightStats.last != null ? `${toFaDigits(weightStats.last)} کیلو` : '—' }}</b>
            </div>
            <div class="stat">
              <span class="sub">تا وزن هدف{{ weightStats.target ? ` (${toFaDigits(weightStats.target)})` : '' }}</span>
              <b>{{ weightStats.toGoal != null ? `${toFaDigits(weightStats.toGoal)} کیلو` : '—' }}</b>
            </div>
          </div>

          <svg v-if="chartGeometry.dots.length" viewBox="0 0 760 210" class="w-svg">
            <line x1="44" y1="14" x2="750" y2="14" stroke="rgb(13 42 33 / 0.06)" />
            <line x1="44" y1="100" x2="750" y2="100" stroke="rgb(13 42 33 / 0.06)" />
            <line x1="44" y1="186" x2="750" y2="186" stroke="rgb(13 42 33 / 0.14)" />
            <text x="34" y="18" text-anchor="end" font-size="11" fill="#8a968f" font-family="Vazirmatn">{{ toFaDigits(chartGeometry.maxW) }}</text>
            <text x="34" y="104" text-anchor="end" font-size="11" fill="#8a968f" font-family="Vazirmatn">{{ toFaDigits(chartGeometry.midW) }}</text>
            <text x="34" y="190" text-anchor="end" font-size="11" fill="#8a968f" font-family="Vazirmatn">{{ toFaDigits(chartGeometry.minW) }}</text>
            <polyline :points="chartGeometry.pts" fill="none" stroke="#1b6e52" stroke-width="2.2" stroke-linejoin="round" />
            <circle v-for="(d, i) in chartGeometry.dots" :key="i" :cx="d.x" :cy="d.y" r="4.5" fill="#ffffff" stroke="#1b6e52" stroke-width="2" />
          </svg>
          <p v-else class="sub">هنوز وزن‌کشی یا InBody برای این مراجع ثبت نشده است.</p>
        </section>

        <!-- follow-up: sessions, sizes, automatic messages -->
        <ClientCareCard :client-id="clientId" :first-name="client.first_name" />

        <!-- daily logs -->
        <section class="card up">
          <div class="row-between">
            <h2 class="h2">ثبت‌های روزانه</h2>
            <router-link :to="`/clients/${clientId}/food-logs`" class="btn gh sm" style="margin-inline-start: auto; margin-inline-end: 8px">همهٔ غذاها و جزئیات روز</router-link>
            <div class="tabs">
              <button type="button" :class="{ on: logView === 'week' }" @click="logView = 'week'">هفته</button>
              <button type="button" :class="{ on: logView === 'month' }" @click="logView = 'month'">ماه</button>
            </div>
          </div>

          <div v-if="logView === 'week'" class="week-bars">
            <button
              v-for="d in weekBars"
              :key="d.iso"
              type="button"
              class="day"
              :class="{ on: selectedDayIso === d.iso }"
              @click="selectedDayIso = d.iso"
            >
              <span class="dk" :style="{ color: d.kColor }">{{ d.k }}</span>
              <span class="bar"><span class="capline" style="bottom: 93px" /><span :style="{ height: d.h + 'px', background: d.c }" /></span>
              <span class="dw">{{ d.wd }}</span>
              <span class="sub" style="font-size: 10.5px">{{ d.date }}</span>
            </button>
          </div>

          <div v-else class="cal">
            <span v-for="w in ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج']" :key="w" class="cal-w">{{ w }}</span>
            <button
              v-for="m in monthGrid.cells"
              :key="m.key"
              type="button"
              class="cal-c"
              :style="{ color: m.fg, background: m.bg }"
              :disabled="!m.iso"
              @click="m.iso && (selectedDayIso = m.iso)"
            >
              {{ m.t }}
            </button>
          </div>

          <div v-if="selectedDayObj" class="day-detail">
            <div class="row-between">
              <b>{{ formatJalaliShort(selectedDayObj.day || selectedDayIso) }}</b>
              <span class="pill green">{{ formatNumber(selectedDayObj.kcal_consumed || 0) }} از {{ formatNumber(dailyCap) }} کالری</span>
            </div>
            <div class="meals-grid">
              <div v-for="m in selectedDayObj.meals || []" :key="m.id || m.name" class="meal">
                <div class="row-between">
                  <b>{{ m.name }}</b>
                  <span class="mk">{{ m.kcal ? `${formatNumber(m.kcal)} کالری` : '' }}</span>
                </div>
                <div v-for="l in m.logs || []" :key="l.id" class="food">
                  <span class="f-txt"><b>{{ l.title }}</b><span class="sub">{{ formatNumber(l.total_kcal) }} کالری</span></span>
                  <span class="src">{{ l.source === 'photo' ? 'عکس' : 'نوشتن' }}</span>
                </div>
                <span v-if="!(m.logs || []).length" class="empty-meal">ثبت نشده</span>
              </div>
            </div>
          </div>
        </section>

        <!-- communications -->
        <section class="card up">
          <div class="row-between">
            <h2 class="h2">ارتباط‌ها</h2>
            <div class="tabs">
              <button type="button" :class="{ on: commTab === 'chat' }" @click="commTab = 'chat'">چت</button>
              <button type="button" :class="{ on: commTab === 'sms' }" @click="commTab = 'sms'">پیامک‌ها</button>
              <button type="button" :class="{ on: commTab === 'app' }" @click="commTab = 'app'">پیغام‌های داخل اپ</button>
            </div>
          </div>
          <div v-if="!comms.length" class="sub" style="padding: 8px 0">موردی در این تب ثبت نشده است.</div>
          <div v-for="(m, i) in comms" :key="i" class="msg">
            <i :style="{ background: commTab === 'sms' ? 'rgb(201 162 90 / 0.2)' : 'rgb(27 110 82 / 0.12)', color: commTab === 'sms' ? '#7a5a22' : '#14553f' }">
              {{ commTab === 'sms' ? 'پ' : commTab === 'app' ? 'خ' : m.sender_type === 'client' ? 'م' : 'ک' }}
            </i>
            <div class="msg-in">
              <span>{{ m.body || m.text || m.template }}</span>
              <span class="sub" style="font-size: 11px">{{ m.created_at ? `${formatJalaliShort(m.created_at)} · ${formatTimeFa(m.created_at)}` : '' }}</span>
            </div>
          </div>
        </section>
      </div>

      <!-- right side column (NO OpenAI/SMS cost card per report) -->
      <div class="col-side">
        <section class="card up visits-card" data-testid="client-visits">
          <div class="row-between">
            <h2 class="h2">مراجعه‌ها</h2>
            <router-link :to="{ path: `/clients/${clientId}/inbody`, query: { visit: 'new' } }" class="btn gh sm">+ مراجعهٔ جدید</router-link>
          </div>
          <div class="v-stats">
            <div class="vs all"><b>{{ toFaDigits(data?.visit_counts?.total || 0) }}</b><span>کل مراجعه‌ها</span></div>
            <div class="vs ib"><b>{{ toFaDigits(data?.visit_counts?.inbody || 0) }}</b><span>با دستگاه InBody</span></div>
            <div class="vs mn"><b>{{ toFaDigits(data?.visit_counts?.manual || 0) }}</b><span>بدون دستگاه</span></div>
          </div>
          <ol v-if="(data?.visits || []).length" class="v-list">
            <li v-for="(v, i) in data.visits" :key="v.id">
              <span class="v-n">{{ toFaDigits(data.visits.length - i) }}</span>
              <span class="v-kind" :class="v.kind">{{ v.kind === 'inbody' ? 'InBody' : 'بدون دستگاه' }}</span>
              <b class="v-date">{{ formatJalaliShort(v.visited_on) }}</b>
              <span class="sub v-meta">
                <template v-if="v.weight_kg">{{ toFaDigits(v.weight_kg) }} کیلو</template>
                <template v-if="v.daily_kcal"> · {{ formatNumber(v.daily_kcal) }} کالری</template>
                <template v-else-if="v.bmr_kcal"> · BMR {{ formatNumber(v.bmr_kcal) }}</template>
                <template v-if="v.edited"> · ویرایش‌شده</template>
              </span>
              <router-link v-if="v.inbody_scan_id" :to="{ path: `/clients/${clientId}/inbody`, query: { scan: String(v.inbody_scan_id) } }" class="v-open">برگه</router-link>
            </li>
          </ol>
          <span v-else class="sub">هنوز مراجعه‌ای ثبت نشده است.</span>
        </section>

        <section class="card up" data-testid="inbody-sheets">
          <div class="row-between">
            <h2 class="h2">برگه‌های InBody <small class="sub">({{ toFaDigits((data?.inbody_sheets || []).length) }})</small></h2>
            <router-link :to="`/clients/${clientId}/inbody`" class="btn gh sm">+ بارگذاری</router-link>
          </div>
          <div v-if="(data?.inbody_sheets || []).length" class="ib-grid">
            <div v-for="sh in data.inbody_sheets" :key="sh.id" class="ib-item">
              <button type="button" class="ib-thumb" :title="'دیدن فایل در اندازهٔ بزرگ'" data-testid="inbody-sheet-open" @click="sheetView = sh">
                <img v-if="sh.url && !sh.is_pdf" :src="sh.url" alt="برگهٔ InBody" loading="lazy" />
                <span v-else class="ib-pdf">PDF</span>
                <span v-if="sh.status !== 'confirmed'" class="ib-badge">تأیید نشده</span>
                <span class="ib-open">بزرگ‌نمایی</span>
              </button>
              <b>{{ sh.scan_date ? formatJalaliShort(sh.scan_date) : formatJalaliShort(sh.created_at) }}</b>
              <span class="sub ib-meta">
                <template v-if="sh.weight_kg">{{ toFaDigits(sh.weight_kg) }} کیلو</template>
                <template v-if="sh.pbf"> · چربی {{ toFaDigits(sh.pbf) }}٪</template>
              </span>
              <span class="ib-acts">
                <router-link :to="{ path: `/clients/${clientId}/inbody`, query: { scan: String(sh.id) } }" class="ib-a">تحلیل</router-link>
                <button type="button" class="ib-a del" :disabled="deletingSheet === sh.id" data-testid="inbody-sheet-delete" @click="deleteSheet(sh)">{{ deletingSheet === sh.id ? '…' : 'حذف' }}</button>
              </span>
            </div>
          </div>
          <span v-else class="sub">هنوز برگهٔ InBody برای این مراجع بارگذاری نشده است.</span>
        </section>

        <section class="card up">
          <div class="row-between">
            <h2 class="h2">عکس‌های پیشرفت</h2>
            <button type="button" class="btn gh sm" :disabled="progressCompressing" @click="photoInput?.click()">
              {{ progressCompressing ? 'فشرده‌سازی…' : '+ آپلود' }}
            </button>
          </div>
          <div v-if="(data?.progress_photos || []).length" class="photo-grid">
            <div v-for="p in data.progress_photos" :key="p.id" class="p-item">
              <img :src="p.url" alt="عکس پیشرفت" class="p-img" />
              <span class="sub" style="font-size: 10.5px">{{ formatJalaliShort(p.taken_on || p.created_at) }}</span>
            </div>
          </div>
          <span v-else class="sub">هنوز عکس پیشرفتی آپلود نشده است.</span>
        </section>

        <section v-if="activeProgram" class="card up">
          <h2 class="h2">برنامهٔ این دوره</h2>
          <div class="kv-list">
            <div><span class="sub">هدف</span><b>{{ activeProgram.goal === 'loss' ? 'کاهش وزن' : activeProgram.goal === 'gain' ? 'افزایش وزن' : 'تثبیت وزن' }}</b></div>
            <div><span class="sub">سقف کالری</span><b>{{ formatNumber(activeProgram.daily_kcal) }}</b></div>
            <div><span class="sub">کربو / پروتئین / چربی / فیبر</span><b>{{ toFaDigits(activeProgram.carbs_g) }} / {{ toFaDigits(activeProgram.protein_g) }} / {{ toFaDigits(activeProgram.fat_g) }} / {{ toFaDigits(activeProgram.fiber_g) }}</b></div>
          </div>
          <div class="row-btns">
            <router-link :to="`/clients/${clientId}/inbody`" class="btn gh" style="flex: 1">InBody ها ({{ toFaDigits(inbodyScans.length) }})</router-link>
            <router-link :to="`/clients/${clientId}/activate`" class="btn gh" style="flex: 1">تنظیم برنامه</router-link>
          </div>
        </section>

        <ClientPushCard :client-id="clientId" :first-name="client.first_name" />

        <section class="card up">
          <h2 class="h2">چت آنلاین</h2>
          <button type="button" class="toggle" @click="toggleChat">
            <span class="sw" :class="{ on: client.chat_closed }" />
            {{ client.chat_closed ? 'چت این مراجع بسته است' : 'بستن چت این مراجع' }}
          </button>
          <span class="sub" style="font-size: 11.5px">وقتی بسته باشد، مراجع پیام‌های قبلی را می‌بیند ولی نمی‌تواند پیام جدید بفرستد.</span>
        </section>

        <section class="card up">
          <div class="row-between">
            <h2 class="h2">یادداشت مدیر</h2>
            <span class="pill gold">فقط برای مدیر</span>
          </div>
          <textarea v-model="noteDraft" placeholder="یادداشت خصوصی دربارهٔ این مراجع…" />
          <button type="button" class="btn pri" :disabled="savingNote || !noteDraft.trim()" @click="addNote">ذخیرهٔ یادداشت</button>
          <div v-for="n in data?.notes || []" :key="n.id" class="note">
            <span>{{ n.body }}</span>
            <div class="sub" style="font-size: 10.5px">{{ n.author_name || 'مدیر کلینیک' }} · {{ formatJalaliShort(n.created_at) }}</div>
          </div>
        </section>
      </div>
    </div>

    <!-- quick message / sms modal -->
    <div v-if="quickMsgModal" class="modal-bg" @click.self="quickMsgModal = null">
      <div class="card modal-box">
        <h3 class="h2">{{ quickMsgModal === 'sms' ? 'ارسال پیامک به مراجع' : 'ارسال پیغام داخل اپ (+ اعلان گوشی)' }}</h3>
        <textarea v-model="quickMsgBody" placeholder="متن پیام را بنویسید…" />
        <div class="row-btns">
          <button type="button" class="btn gh" @click="quickMsgModal = null">انصراف</button>
          <button type="button" class="btn pri" :disabled="sendingQuick || !quickMsgBody.trim()" @click="sendQuickMessage">ارسال</button>
        </div>
      </div>
    </div>
    <div v-if="sheetView" class="sv-root" role="dialog" aria-modal="true" aria-label="برگهٔ InBody" data-testid="inbody-viewer" @keydown.esc="sheetView = null">
    <button type="button" class="sv-scrim" aria-label="بستن" @click="sheetView = null" />
    <div class="sv-box">
      <header class="sv-hdr">
        <b>برگهٔ InBody · {{ sheetView.scan_date ? formatJalaliShort(sheetView.scan_date) : formatJalaliShort(sheetView.created_at) }}</b>
        <span class="sub" dir="ltr">{{ sheetView.file_name }}</span>
        <span class="sv-acts">
          <a v-if="sheetView.url" :href="sheetView.url" target="_blank" rel="noopener" class="btn gh sm">باز کردن در تب جدید</a>
          <router-link :to="{ path: `/clients/${clientId}/inbody`, query: { scan: String(sheetView.id) } }" class="btn gh sm">تحلیل</router-link>
          <button type="button" class="btn gh sm sv-del" :disabled="deletingSheet === sheetView.id" @click="deleteSheet(sheetView)">حذف</button>
          <button type="button" class="sv-x" aria-label="بستن" @click="sheetView = null">✕</button>
        </span>
      </header>
      <div class="sv-body">
        <iframe v-if="sheetView.is_pdf && sheetView.url" :src="sheetView.url" title="فایل PDF برگهٔ InBody" class="sv-pdf" />
        <img v-else-if="sheetView.url" :src="sheetView.url" alt="برگهٔ InBody" class="sv-img" />
        <span v-else class="sub">فایل این برگه در دسترس نیست.</span>
      </div>
    </div>
  </div>
</div>
</template>

<style scoped>
.prof-wrap { display: flex; flex-direction: column; gap: 16px; }
.otp-in-hdr {
  flex: 1 1 260px;
  max-width: 340px;
  min-width: 220px;
  margin: 0;
  align-self: stretch;
}
.sr { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); display: flex; flex-direction: column; gap: 12px; }
.prof-hdr { flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; }
.hdr-l { display: flex; align-items: center; gap: 14px; flex: 1 1 220px; min-width: 0; }
.big-av { width: 64px; height: 64px; border-radius: 14px; display: grid; place-items: center; font-size: 26px; font-weight: 900; color: #ffffff; background: linear-gradient(160deg, #1f8a5f, #0f4a37); }
.hdr-txt { display: flex; flex-direction: column; gap: 3px; }
.hdr-txt h1 { margin: 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.hdr-r { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; flex: 1 1 280px; justify-content: flex-end; }
.period-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.row-between { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 34px; padding: 0 12px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.pill { display: inline-flex; align-items: center; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; white-space: nowrap; }
.pill.green { color: #14553f; background: rgb(27 110 82 / 0.1); }
.pill.red { color: #a4321f; background: rgb(200 65 47 / 0.1); }
.pill.gold { color: #7a5a22; background: rgb(201 162 90 / 0.18); }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.sm { min-height: 32px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.gold { color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.cols { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.col-main { flex: 2 1 600px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.col-side { flex: 1 1 320px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.w-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; }
.stat { display: flex; flex-direction: column; gap: 2px; padding: 12px; border-radius: 10px; background: rgb(255 255 255 / 0.6); border: 1px solid rgb(13 42 33 / 0.06); }
.stat b { font-size: 20px; font-weight: 900; }
.dark-stat { background: linear-gradient(160deg, #0f4a37, #0b3a2b); color: #ffffff; border: 0; }
.stat-k { font-size: 12px; font-weight: 700; color: rgb(255 255 255 / 0.75); }
.w-svg { width: 100%; height: auto; display: block; overflow: visible; }
.week-bars { display: flex; gap: 4px; align-items: flex-end; }
.day { border: 0; cursor: pointer; font-family: Vazirmatn, sans-serif; flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 8px 4px; border-radius: 10px; background: transparent; }
.day.on { background: #ffffff; box-shadow: 0 0 0 1.5px #1b6e52; }
.dk { font-size: 11.5px; font-weight: 900; }
.dw { font-size: 11px; font-weight: 800; }
.bar { width: 26px; height: 130px; border-radius: 4px; background: rgb(13 42 33 / 0.05); position: relative; display: flex; align-items: flex-end; }
.bar > span:last-child { display: block; width: 100%; border-radius: 4px 4px 2px 2px; }
.capline { position: absolute; left: -6px; right: -6px; border-top: 1.5px dashed #6a776f; }
.cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px; }
.cal-w { height: 22px; display: grid; place-items: center; font-size: 11px; font-weight: 700; color: #6a776f; }
.cal-c { height: 34px; border: 0; border-radius: 6px; display: grid; place-items: center; font: 800 11.5px/1 Vazirmatn, sans-serif; cursor: pointer; }
.day-detail { border-top: 1px solid rgb(13 42 33 / 0.08); padding-top: 14px; display: flex; flex-direction: column; gap: 10px; }
.meals-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px; }
.meal { border-radius: 10px; padding: 12px; background: rgb(255 255 255 / 0.65); border: 1px solid rgb(13 42 33 / 0.06); display: flex; flex-direction: column; gap: 8px; }
.mk { font-size: 12.5px; font-weight: 900; }
.food { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 12.5px; }
.f-txt { display: flex; flex-direction: column; gap: 2px; }
.src { font-size: 10.5px; font-weight: 800; padding: 2px 7px; border-radius: 5px; background: rgb(13 42 33 / 0.06); color: #4f5d56; }
.empty-meal { font-size: 12px; font-weight: 700; color: #a4321f; }
.msg { display: flex; gap: 10px; padding: 10px 0; border-bottom: 1px solid rgb(13 42 33 / 0.06); font-size: 12.5px; }
.msg:last-child { border-bottom: 0; }
.msg i { font-style: normal; width: 30px; height: 30px; border-radius: 8px; display: grid; place-items: center; flex: 0 0 auto; font-size: 11px; font-weight: 900; }
.msg-in { flex: 1; display: flex; flex-direction: column; gap: 2px; }
.v-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 12px 0; }
.vs { border-radius: 12px; padding: 10px; text-align: center; display: flex; flex-direction: column; gap: 2px; background: rgb(13 42 33 / 0.05); }
.vs b { font-size: 22px; font-weight: 900; color: #0d2a21; }
.vs span { font-size: 11px; font-weight: 700; color: #5d6a63; }
.vs.ib { background: rgb(27 110 82 / 0.09); }
.vs.ib b { color: #1b6e52; }
.vs.mn { background: rgb(201 162 90 / 0.13); }
.vs.mn b { color: #8a6a32; }
.v-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; max-height: 300px; overflow: auto; }
.v-list li { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 10px; background: rgb(255 255 255 / 0.7); border: 1px solid rgb(13 42 33 / 0.06); }
.v-n { width: 24px; height: 24px; flex: 0 0 auto; border-radius: 8px; display: grid; place-items: center; font-size: 11.5px; font-weight: 900; background: #0f4a37; color: #fff; }
.v-kind { flex: 0 0 auto; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 800; }
.v-kind.inbody { background: rgb(27 110 82 / 0.12); color: #1b6e52; }
.v-kind.manual { background: rgb(201 162 90 / 0.18); color: #8a6a32; }
.v-date { font-size: 12.5px; font-weight: 900; }
.v-meta { font-size: 11.5px; flex: 1; min-width: 0; }
.v-open { font-size: 11.5px; font-weight: 800; color: #1b6e52; }
.ib-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 10px; }
.ib-item { display: flex; flex-direction: column; gap: 4px; text-decoration: none; color: inherit; }
button.ib-thumb { padding: 0; cursor: zoom-in; font: inherit; width: 100%; }
.ib-acts { display: flex; gap: 6px; }
.ib-a { flex: 1; text-align: center; padding: 4px 0; border-radius: 8px; border: 1px solid rgb(13 42 33 / 0.12); background: #fff; font: inherit; font-size: 11px; font-weight: 800; color: #1b6e52; cursor: pointer; text-decoration: none; }
.ib-a.del { color: #a4321f; border-color: rgb(200 65 47 / 0.25); }
.sv-root { position: fixed; inset: 0; z-index: 90; display: grid; place-items: center; padding: 20px; }
.sv-scrim { position: absolute; inset: 0; border: 0; background: rgb(8 30 23 / 0.7); cursor: zoom-out; }
.sv-box { position: relative; width: min(1000px, 100%); height: min(92vh, 1200px); display: flex; flex-direction: column; border-radius: 18px; overflow: hidden; background: #fbfaf7; box-shadow: 0 30px 70px -20px rgb(0 0 0 / 0.6); }
.sv-hdr { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 14px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.sv-hdr > b { font-size: 14px; }
.sv-acts { margin-inline-start: auto; display: flex; align-items: center; gap: 6px; }
.sv-del { color: #a4321f !important; }
.sv-x { width: 34px; height: 34px; border: 0; border-radius: 10px; background: rgb(13 42 33 / 0.07); cursor: pointer; font-size: 14px; }
.sv-body { flex: 1; min-height: 0; overflow: auto; display: grid; place-items: start center; background: #e9ece9; }
.sv-img { max-width: 100%; height: auto; display: block; }
.sv-pdf { width: 100%; height: 100%; border: 0; }
.ib-item b { font-size: 12.5px; font-weight: 900; color: #16342a; }
.ib-meta { font-size: 11px; }
.ib-thumb { position: relative; display: block; aspect-ratio: 3/4; border-radius: 12px; overflow: hidden; background: #eef2ef; border: 1px solid rgb(13 42 33 / 0.1); transition: transform 0.15s, box-shadow 0.15s; }
.ib-thumb img { width: 100%; height: 100%; object-fit: cover; object-position: top; }
.ib-pdf { position: absolute; inset: 0; display: grid; place-items: center; font-weight: 900; color: #c8412f; font-size: 18px; }
.ib-badge { position: absolute; top: 6px; inset-inline-start: 6px; padding: 2px 7px; border-radius: 999px; background: #fff4e5; color: #8a5a12; font-size: 10px; font-weight: 800; }
.ib-open { position: absolute; inset-inline: 0; bottom: 0; padding: 18px 6px 7px; text-align: center; font-size: 11px; font-weight: 900; color: #fff; background: linear-gradient(transparent, rgb(11 55 41 / 0.85)); opacity: 0; transition: opacity 0.15s; }
.ib-item:hover .ib-thumb { transform: translateY(-2px); box-shadow: 0 12px 24px -14px rgb(13 42 33 / 0.5); }
.ib-item:hover .ib-open, .ib-item:focus-visible .ib-open { opacity: 1; }
@media (hover: none) { .ib-open { opacity: 1; } }
.photo-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.p-item { display: flex; flex-direction: column; gap: 4px; text-align: center; }
.p-img { width: 100%; aspect-ratio: 3/4; object-fit: cover; border-radius: 8px; }
.kv-list { display: flex; flex-direction: column; gap: 8px; }
.kv-list > div { display: flex; justify-content: space-between; font-size: 13px; }
.row-btns { display: flex; gap: 8px; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 700 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; flex: 0 0 auto; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #c8412f; }
.sw.on::after { right: 19px; }
textarea { width: 100%; min-height: 80px; resize: vertical; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 10px 12px; font: 500 13px/1.8 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.note { border-radius: 10px; padding: 10px 12px; background: rgb(201 162 90 / 0.1); border: 1px solid rgb(201 162 90 / 0.25); font-size: 12.5px; line-height: 1.9; }
.modal-bg { position: fixed; inset: 0; z-index: 60; background: rgb(13 42 33 / 0.4); backdrop-filter: blur(4px); display: grid; place-items: center; padding: 20px; }
.modal-box { width: 100%; max-width: 440px; background: #ffffff; }
@media (max-width: 900px) {
  .otp-in-hdr { flex: 1 1 100%; max-width: none; min-width: 0; }
  .hdr-txt h1 { font-size: 20px; }
  .hdr-r { flex: 1 1 100%; justify-content: stretch; }
  .hdr-r .btn, .hdr-r .toggle { flex: 1 1 auto; min-height: 44px; justify-content: center; }
  .col-main, .col-side { flex: 1 1 100%; }
  .photo-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .meals-grid { grid-template-columns: 1fr; }
  .bar { width: 100%; max-width: 36px; }
  .week-bars { gap: 2px; overflow-x: auto; -webkit-overflow-scrolling: touch; }
  .day { min-width: 44px; }
  textarea { font-size: 16px; }
  .btn { min-height: 44px; }
  .card { padding: 14px; }
}
</style>
