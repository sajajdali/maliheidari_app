<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliFull, formatJalaliInputValue, parseJalaliToIso, toEnDigits, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import { goAppBack } from '../utils/navigation'
import ClientTabBar from '../components/ClientTabBar.vue'

/**
 * «جلسات من»
 *  - live countdown to the next clinic session (or «هنوز تعیین نشده»)
 *  - numbered timeline of every session with the weight at that session and its change
 *  - the client can request a session (one open request; the clinic sees it in the client file + chat)
 *  - fixed aftercare instructions
 */
type Ses = {
  id: number; number: number | null; treatment: string; area: string | null; scheduled_at: string; date: string; time: string
  status: 'scheduled' | 'done' | 'cancelled' | 'missed'; note: string | null; weight_kg: number | null; weight_delta: number | null; is_next: boolean
}
type Req = { id: number; treatment: string | null; when: string; when_text: string; preferred_date: string | null; time_pref: string; time_text: string; note: string | null; created_at: string }

const router = useRouter()
const route = useRoute()
const toast = useClientToastStore()
const loading = ref(true)
const data = ref<any>(null)
const careOpen = ref(false)

async function load() {
  try {
    const { data: d } = await clientApi.get('/care/sessions')
    data.value = d
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

// ---- live clock (1s) ----
const now = ref(Date.now())
let tick: number | undefined
onMounted(async () => {
  await load()
  // «درخواست نوبت تحلیل InBody» from the progress page
  if (route.query.request === 'inbody') {
    openSheet()
    form.treatment = treatments.value.find((t) => /inbody/i.test(t)) || 'ارزیابی و InBody'
    router.replace({ path: '/sessions' })
  }
  tick = window.setInterval(() => (now.value = Date.now()), 1000)
})
onBeforeUnmount(() => window.clearInterval(tick))

const next = computed<Ses | null>(() => data.value?.next || null)
const sessions = computed<Ses[]>(() => data.value?.sessions || [])
const request = computed<Req | null>(() => data.value?.request || null)
const treatments = computed<string[]>(() => data.value?.treatments || [])

const left = computed(() => {
  if (!next.value) return null
  const ms = Math.max(0, new Date(next.value.scheduled_at).getTime() - now.value)
  const d = Math.floor(ms / 86400000)
  const h = Math.floor((ms % 86400000) / 3600000)
  const m = Math.floor((ms % 3600000) / 60000)
  const s = Math.floor((ms % 60000) / 1000)
  return { ms, d, h, m, s }
})
const pad = (n: number) => toFaDigits(String(n).padStart(2, '0'))

/** how much of the wait has passed (ring fill), from the last session / program start */
const waitPct = computed(() => {
  if (!next.value || !data.value?.count_from) return 0
  const from = new Date(data.value.count_from).getTime()
  const to = new Date(next.value.scheduled_at).getTime()
  if (to <= from) return 1
  return Math.min(1, Math.max(0.02, (now.value - from) / (to - from)))
})
const RING = 2 * Math.PI * 70
const ticks = Array.from({ length: 60 }, (_, i) => {
  const a = (i * 6 * Math.PI) / 180
  return { x: 80 + 58 * Math.sin(a), y: 80 - 58 * Math.cos(a), r: i % 5 === 0 ? 1.3 : 0.6 }
})

const isToday = computed(() => {
  if (!next.value) return false
  return new Date(next.value.scheduled_at).toDateString() === new Date(now.value).toDateString()
})
const isTomorrow = computed(() => {
  if (!next.value) return false
  return new Date(next.value.scheduled_at).toDateString() === new Date(now.value + 86400000).toDateString()
})
const headline = computed(() => {
  const l = left.value
  if (!l) return ''
  if (l.ms <= 0) return 'همین الان'
  if (isToday.value) return 'امروز'
  if (isTomorrow.value) return 'فردا'
  return ''
})
/** calendar days left (not 24h blocks) for the big number */
const daysLeft = computed(() => {
  if (!next.value) return 0
  const a = new Date(now.value); a.setHours(0, 0, 0, 0)
  const b = new Date(next.value.scheduled_at); b.setHours(0, 0, 0, 0)
  return Math.round((b.getTime() - a.getTime()) / 86400000)
})

const dateNoYear = (iso: string) => formatJalaliFull(iso).replace(/\s[۰-۹]{4}$/, '')
const fullDate = (iso: string) => formatJalaliFull(iso)
const kg = (v: number) => toFaDigits(Math.round(v * 10) / 10)
const careLines = computed(() => String(data.value?.aftercare?.body || '').split('\n').filter(Boolean))

const doneCount = computed(() => Number(data.value?.done_count || 0))
const weighed = computed(() => sessions.value.filter((s) => s.weight_kg != null).slice().reverse())
const lastWeight = computed(() => (weighed.value.length ? weighed.value[weighed.value.length - 1].weight_kg : null))
const totalChange = computed(() => (weighed.value.length >= 2 ? Math.round((weighed.value[weighed.value.length - 1].weight_kg! - weighed.value[0].weight_kg!) * 10) / 10 : null))

const STATUS: Record<string, { t: string; ic: string }> = {
  scheduled: { t: 'در انتظار', ic: '⏳' },
  done: { t: 'انجام شد', ic: '✓' },
  missed: { t: 'غیبت', ic: '!' },
  cancelled: { t: 'لغو شد', ic: '×' },
}

// ---- request a session (bottom sheet) ----
const sheet = ref(false)
const sending = ref(false)
const form = reactive({ treatment: '', when: 'asap', date: '', time_pref: 'any', note: '' })
const WHEN = [
  { k: 'asap', t: 'هرچه زودتر' },
  { k: 'this_week', t: 'همین هفته' },
  { k: 'next_week', t: 'هفتهٔ بعد' },
  { k: 'date', t: 'تاریخ مشخص' },
]
const TIMES = [
  { k: 'morning', t: 'صبح', ic: '🌤' },
  { k: 'noon', t: 'ظهر', ic: '☀️' },
  { k: 'evening', t: 'عصر', ic: '🌇' },
  { k: 'any', t: 'فرقی نمی‌کند', ic: '🕘' },
]
function openSheet() {
  const r = request.value
  form.treatment = r?.treatment || ''
  form.when = r?.when || 'asap'
  form.date = r?.preferred_date ? formatJalaliInputValue(new Date(r.preferred_date + 'T12:00:00')) : formatJalaliInputValue(new Date(Date.now() + 3 * 86400000))
  form.time_pref = r?.time_pref || 'any'
  form.note = r?.note || ''
  sheet.value = true
}
async function sendRequest() {
  let preferred: string | null = null
  if (form.when === 'date') {
    preferred = parseJalaliToIso(toEnDigits(form.date.trim()))
    if (!preferred) return toast.error('تاریخ را مثل ۱۴۰۵/۰۹/۲۵ بنویس.')
  }
  sending.value = true
  try {
    await clientApi.post('/care/session-requests', {
      treatment: form.treatment || null,
      when: form.when,
      preferred_date: preferred,
      time_pref: form.time_pref,
      note: form.note.trim() || null,
    })
    sheet.value = false
    toast.ok('درخواستت برای کلینیک رفت؛ وقتت که تعیین شد همین‌جا و با اعلان خبرت می‌کنیم.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sending.value = false
  }
}
async function cancelRequest() {
  if (!request.value || !window.confirm('درخواست جلسه لغو شود؟')) return
  try {
    await clientApi.delete(`/care/session-requests/${request.value.id}`)
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
const reqWhen = computed(() => {
  const r = request.value
  if (!r) return ''
  return r.when === 'date' && r.preferred_date ? dateNoYear(r.preferred_date) : r.when_text
})
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen" data-testid="client-sessions">
      <header class="hdr">
        <button type="button" class="icon-btn" aria-label="بازگشت" @click="goAppBack(router, '/home')">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
        </button>
        <h1>جلسات من</h1>
        <span class="icon-btn ghost" aria-hidden="true" />
      </header>

      <template v-if="loading">
        <div class="sk hero-sk" />
        <div class="sk" style="height: 120px" />
      </template>

      <template v-else>
        <!-- ===== countdown hero ===== -->
        <section v-if="next && left" class="hero" data-testid="sessions-countdown">
          <div class="hero-glow" aria-hidden="true" />
          <span class="pill">⏱ تا جلسهٔ بعدی<template v-if="next.number"> · جلسهٔ {{ toFaDigits(next.number) }}</template></span>

          <div class="ring-wrap">
            <svg class="ring" viewBox="0 0 160 160" aria-hidden="true">
              <defs>
                <linearGradient id="ringG" x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0" stop-color="#f3d79a" />
                  <stop offset="1" stop-color="#c9a25a" />
                </linearGradient>
              </defs>
              <circle cx="80" cy="80" r="70" class="ring-bg" />
              <circle cx="80" cy="80" r="70" class="ring-fg" :stroke-dasharray="RING" :stroke-dashoffset="RING * (1 - waitPct)" />
              <circle v-for="(t, i) in ticks" :key="i" :cx="t.x" :cy="t.y" :r="t.r" class="tickdot" />
            </svg>
            <div class="ring-center">
              <template v-if="headline">
                <b class="big-word">{{ headline }}</b>
                <span class="sub">ساعت {{ toFaDigits(next.time) }}</span>
              </template>
              <template v-else>
                <b class="big-num">{{ toFaDigits(daysLeft) }}</b>
                <span class="sub">روز تا جلسهٔ بعدی</span>
              </template>
            </div>
          </div>

          <div class="clock" role="timer" :aria-label="`${toFaDigits(left.d)} روز و ${toFaDigits(left.h)} ساعت و ${toFaDigits(left.m)} دقیقه مانده`">
            <span><b>{{ toFaDigits(left.d) }}</b><small>روز</small></span>
            <i>:</i>
            <span><b>{{ pad(left.h) }}</b><small>ساعت</small></span>
            <i>:</i>
            <span><b>{{ pad(left.m) }}</b><small>دقیقه</small></span>
            <i>:</i>
            <span><b>{{ pad(left.s) }}</b><small>ثانیه</small></span>
          </div>

          <div class="hero-info">
            <span class="hi-ic" aria-hidden="true">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3.5" y="5" width="17" height="15" rx="3" /><path d="M8 3v4M16 3v4M3.5 10h17" /></svg>
            </span>
            <span class="hi-main">
              <b>{{ next.treatment }}<template v-if="next.area"> – {{ next.area }}</template></b>
              <small>{{ dateNoYear(next.date) }} · ساعت {{ toFaDigits(next.time) }}</small>
            </span>
          </div>
          <p v-if="next.note" class="hero-note">📝 {{ next.note }}</p>
          <router-link to="/chat" class="hero-link">نیاز به جابه‌جایی داری؟ به کلینیک پیام بده ←</router-link>
        </section>

        <!-- ===== no session yet ===== -->
        <section v-else class="hero none" data-testid="sessions-none">
          <div class="hero-glow" aria-hidden="true" />
          <span class="none-ic" aria-hidden="true">
            <svg width="44" height="44" viewBox="0 0 48 48" fill="none"><rect x="7" y="10" width="34" height="31" rx="8" stroke="#f3d79a" stroke-width="2.4" /><path d="M16 6v8M32 6v8M7 20h34" stroke="#f3d79a" stroke-width="2.4" stroke-linecap="round" /><path d="M24 26v6l4 2" stroke="#fff" stroke-width="2.4" stroke-linecap="round" /></svg>
          </span>
          <b class="none-t">جلسهٔ بعدی هنوز تعیین نشده</b>
          <span class="none-s">
            <template v-if="request">درخواستت ثبت شده و کلینیک به‌زودی وقتت را تعیین می‌کند.</template>
            <template v-else>هر وقت آماده بودی درخواست بده؛ کلینیک تاریخ و ساعت را تعیین می‌کند و همین‌جا شمارش معکوس شروع می‌شود.</template>
          </span>
          <button v-if="!request" type="button" class="cta gold" data-testid="sessions-request-open" @click="openSheet">+ درخواست جلسه</button>
        </section>

        <!-- ===== open request ===== -->
        <section v-if="request" class="req" data-testid="sessions-request">
          <span class="req-dot" aria-hidden="true" />
          <div class="req-main">
            <span class="req-k">درخواست جلسه · در انتظار تعیین وقت</span>
            <b>{{ request.treatment || 'هر درمانی که کلینیک صلاح بداند' }}</b>
            <small>{{ reqWhen }} · {{ request.time_text }}<template v-if="request.note"> · «{{ request.note }}»</template></small>
          </div>
          <div class="req-acts">
            <button type="button" class="mini" @click="openSheet">ویرایش</button>
            <button type="button" class="mini danger" @click="cancelRequest">لغو</button>
          </div>
        </section>
        <button v-else-if="next" type="button" class="cta outline" data-testid="sessions-request-open" @click="openSheet">+ درخواست جلسهٔ دیگر</button>

        <!-- ===== stats ===== -->
        <section v-if="sessions.length" class="stats">
          <div><b>{{ toFaDigits(doneCount) }}</b><span>جلسهٔ انجام‌شده</span></div>
          <div><b>{{ lastWeight != null ? kg(lastWeight) : '—' }}</b><span>وزن آخرین جلسه</span></div>
          <div>
            <b dir="ltr" :class="totalChange == null ? '' : totalChange <= 0 ? 'down' : 'up'">{{ totalChange == null ? '—' : `${totalChange > 0 ? '+' : totalChange < 0 ? '−' : ''}${kg(Math.abs(totalChange))}` }}</b>
            <span>تغییر وزن از جلسهٔ اول</span>
          </div>
        </section>

        <!-- ===== timeline ===== -->
        <section class="card">
          <div class="card-h">
            <h2>همهٔ جلسات</h2>
            <span v-if="sessions.length" class="count">{{ toFaDigits(sessions.length) }} جلسه</span>
          </div>
          <ol v-if="sessions.length" class="tl">
            <li v-for="s in sessions" :key="s.id" :class="[s.status, { nx: s.is_next }]" data-testid="session-row">
              <span class="node" aria-hidden="true">{{ s.number ? toFaDigits(s.number) : '–' }}</span>
              <div class="tl-card">
                <div class="tl-top">
                  <span class="num">{{ s.number ? `جلسهٔ ${toFaDigits(s.number)}` : 'لغو شده' }}</span>
                  <span class="st" :class="s.is_next ? 'next' : s.status">
                    <i aria-hidden="true">{{ s.is_next ? '★' : STATUS[s.status]?.ic }}</i>{{ s.is_next ? 'جلسهٔ بعدی' : STATUS[s.status]?.t }}
                  </span>
                </div>
                <b class="tl-t">{{ s.treatment }}<template v-if="s.area"> <small>· {{ s.area }}</small></template></b>
                <div class="tl-meta">
                  <span>📅 {{ fullDate(s.date) }}</span>
                  <span>🕔 ساعت {{ toFaDigits(s.time) }}</span>
                </div>
                <div class="tl-w">
                  <template v-if="s.weight_kg != null">
                    <span class="w">⚖️ وزن: <b>{{ kg(s.weight_kg) }}</b> کیلو</span>
                    <span v-if="s.weight_delta != null && s.weight_delta !== 0" class="dl" :class="s.weight_delta < 0 ? 'down' : 'up'">
                      {{ s.weight_delta < 0 ? '▼' : '▲' }} {{ kg(Math.abs(s.weight_delta)) }} کیلو نسبت به جلسهٔ قبل
                    </span>
                    <span v-else-if="s.weight_delta === 0" class="dl same">بدون تغییر</span>
                  </template>
                  <span v-else class="w muted">⚖️ {{ s.status === 'scheduled' ? 'وزن در روز جلسه ثبت می‌شود' : 'وزن ثبت نشده' }}</span>
                </div>
                <p v-if="s.note" class="tl-note">{{ s.note }}</p>
              </div>
            </li>
          </ol>
          <p v-else class="empty">هنوز جلسه‌ای ثبت نشده. بعد از اولین جلسه، اینجا تاریخچهٔ جلسه‌ها با وزن هر جلسه را می‌بینی.</p>
        </section>

        <!-- ===== aftercare ===== -->
        <section class="card aftercare">
          <button type="button" class="ac-h" :aria-expanded="careOpen" @click="careOpen = !careOpen">
            <span class="ac-ic" aria-hidden="true">🌿</span>
            <b>{{ data?.aftercare?.title || 'مراقبت‌های بعد از جلسه' }}</b>
            <span class="chev" :class="{ open: careOpen }" aria-hidden="true">⌄</span>
          </button>
          <div v-if="careOpen" class="ac-body">
            <p v-for="(l, i) in careLines" :key="i">{{ l }}</p>
          </div>
        </section>
      </template>

      <!-- ===== request sheet ===== -->
      <Transition name="sheet">
        <div v-if="sheet" class="sheet-bg" @click.self="sheet = false">
          <form class="sheet" role="dialog" aria-modal="true" aria-labelledby="req-title" @submit.prevent="sendRequest">
            <span class="grab" aria-hidden="true" />
            <h3 id="req-title">درخواست جلسه</h3>
            <p class="sheet-sub">بگو چه زمانی برایت مناسب است؛ کلینیک وقت دقیق را تعیین می‌کند.</p>

            <fieldset>
              <legend>نوع درمان</legend>
              <div class="chips">
                <button type="button" :class="{ on: !form.treatment }" @click="form.treatment = ''">فرقی نمی‌کند</button>
                <button v-for="t in treatments" :key="t" type="button" :class="{ on: form.treatment === t }" @click="form.treatment = t">{{ t }}</button>
              </div>
            </fieldset>

            <fieldset>
              <legend>چه زمانی؟</legend>
              <div class="chips">
                <button v-for="w in WHEN" :key="w.k" type="button" :class="{ on: form.when === w.k }" @click="form.when = w.k">{{ w.t }}</button>
              </div>
              <label v-if="form.when === 'date'" class="date-in">
                <span>تاریخ دلخواه</span>
                <input v-model="form.date" dir="ltr" inputmode="numeric" placeholder="1405/09/25" data-testid="req-date" />
              </label>
            </fieldset>

            <fieldset>
              <legend>چه ساعتی؟</legend>
              <div class="tchips">
                <button v-for="t in TIMES" :key="t.k" type="button" :class="{ on: form.time_pref === t.k }" @click="form.time_pref = t.k"><span aria-hidden="true">{{ t.ic }}</span>{{ t.t }}</button>
              </div>
            </fieldset>

            <label class="note-in">
              <span>توضیح (اختیاری)</span>
              <textarea v-model="form.note" rows="2" maxlength="500" placeholder="مثلاً روزهای زوج نمی‌توانم" />
            </label>

            <div class="sheet-acts">
              <button type="submit" class="cta gold" :disabled="sending" data-testid="req-send">{{ sending ? 'در حال ارسال…' : request ? 'به‌روزرسانی درخواست' : 'ارسال درخواست' }}</button>
              <button type="button" class="cta ghost" @click="sheet = false">انصراف</button>
            </div>
          </form>
        </div>
      </Transition>

      <ClientTabBar />
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen { position: relative; width: 100%; max-width: 420px; min-height: 100dvh; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%); padding: 18px 16px 110px; display: flex; flex-direction: column; gap: 14px; box-sizing: border-box; }
.hdr { display: flex; align-items: center; justify-content: space-between; }
.hdr h1 { margin: 0; font-size: 17px; font-weight: 900; }
.icon-btn { width: 40px; height: 40px; border-radius: 12px; border: 0; display: grid; place-items: center; background: rgb(255 255 255 / 0.8); color: #0d2a21; cursor: pointer; box-shadow: 0 0 0 1px rgb(13 42 33 / 0.06); }
.icon-btn.ghost { background: transparent; box-shadow: none; }
.sk { border-radius: 22px; background: linear-gradient(90deg, #ebe7df, #f6f3ee, #ebe7df); background-size: 200% 100%; animation: sk 1.2s infinite; }
.hero-sk { height: 380px; }
@keyframes sk { to { background-position: -200% 0; } }

/* ---- hero ---- */
.hero { position: relative; overflow: hidden; display: flex; flex-direction: column; align-items: center; gap: 14px; padding: 18px 16px 16px; border-radius: 28px; color: #fff; background: radial-gradient(120% 90% at 85% 0%, #23805e 0%, #0f4a37 45%, #082a20 100%); box-shadow: 0 30px 50px -30px rgb(8 42 32 / 0.9), inset 0 1px 0 rgb(255 255 255 / 0.12); }
.hero > * { position: relative; }
.hero-glow { position: absolute !important; inset: auto -30% -50% -30%; height: 70%; background: radial-gradient(closest-side, rgb(201 162 90 / 0.28), transparent); pointer-events: none; }
.pill { font-size: 12px; font-weight: 800; padding: 6px 12px; border-radius: 999px; background: rgb(255 255 255 / 0.1); border: 1px solid rgb(255 255 255 / 0.14); }
.ring-wrap { width: 188px; height: 188px; }
.ring { width: 100%; height: 100%; transform: rotate(-90deg); }
.ring-bg { fill: none; stroke: rgb(255 255 255 / 0.1); stroke-width: 9; }
.ring-fg { fill: none; stroke: url(#ringG); stroke-width: 9; stroke-linecap: round; transition: stroke-dashoffset 0.8s ease; filter: drop-shadow(0 0 6px rgb(243 215 154 / 0.55)); }
.tickdot { fill: rgb(255 255 255 / 0.35); }
.ring-center { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; }
.big-num { font-size: 66px; line-height: 1; font-weight: 900; background: linear-gradient(180deg, #fff, #f3d79a); -webkit-background-clip: text; background-clip: text; color: transparent; }
.big-word { font-size: 40px; line-height: 1.1; font-weight: 900; color: #f3d79a; }
.ring-center .sub { font-size: 12px; font-weight: 800; color: rgb(255 255 255 / 0.78); }
.clock { direction: rtl; display: flex; align-items: center; gap: 5px; padding: 7px 8px; border-radius: 16px; background: rgb(0 0 0 / 0.18); border: 1px solid rgb(255 255 255 / 0.08); }
.clock span { min-width: 52px; display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 6px 4px; border-radius: 11px; background: rgb(255 255 255 / 0.07); }
.clock b { font-size: 20px; font-weight: 900; font-variant-numeric: tabular-nums; }
.clock small { font-size: 10px; font-weight: 700; color: rgb(255 255 255 / 0.65); }
.clock i { font-style: normal; font-weight: 900; color: rgb(243 215 154 / 0.7); }
.hero-info { align-self: stretch; display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 18px; background: rgb(255 255 255 / 0.96); color: #0d2a21; }
.hi-ic { width: 44px; height: 44px; border-radius: 13px; flex: 0 0 auto; display: grid; place-items: center; color: #0f4a37; background: linear-gradient(160deg, #f3f8f5, #dcebe2); }
.hi-main { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.hi-main b { font-size: 16px; font-weight: 900; }
.hi-main small { font-size: 12.5px; font-weight: 700; color: #3f5049; }
.hero-note { align-self: stretch; margin: 0; font-size: 12.5px; line-height: 1.9; padding: 9px 12px; border-radius: 13px; background: rgb(255 255 255 / 0.1); }
.hero-link { font-size: 12.5px; font-weight: 800; color: #f3d79a; text-decoration: none; }

.hero.none { padding: 26px 18px 20px; gap: 10px; text-align: center; }
.none-ic { width: 76px; height: 76px; border-radius: 24px; display: grid; place-items: center; background: rgb(255 255 255 / 0.08); border: 1px solid rgb(255 255 255 / 0.14); }
.none-t { font-size: 19px; font-weight: 900; }
.none-s { font-size: 12.5px; line-height: 2; font-weight: 600; color: rgb(255 255 255 / 0.8); max-width: 300px; }

.cta { min-height: 48px; padding: 0 22px; border-radius: 15px; border: 0; font: 900 14px Vazirmatn, sans-serif; cursor: pointer; }
.cta.gold { color: #2b1d05; background: linear-gradient(180deg, #f6dea8, #d4ad62); box-shadow: 0 12px 22px -12px rgb(201 162 90 / 0.9); }
.cta.gold:disabled { opacity: 0.6; }
.cta.outline { background: rgb(255 255 255 / 0.8); color: #0f4a37; border: 1.5px dashed rgb(15 74 55 / 0.35); }
.cta.ghost { background: transparent; color: #5d6a63; }

/* ---- request ---- */
.req { display: flex; align-items: center; gap: 12px; padding: 13px 14px; border-radius: 20px; background: linear-gradient(160deg, #fffaf0, #fbefd6); border: 1.5px solid #ecd09a; }
.req-dot { width: 12px; height: 12px; flex: 0 0 auto; border-radius: 50%; background: #d4a24a; box-shadow: 0 0 0 0 rgb(212 162 74 / 0.6); animation: pulse 1.8s infinite; }
@keyframes pulse { 70% { box-shadow: 0 0 0 10px rgb(212 162 74 / 0); } 100% { box-shadow: 0 0 0 0 rgb(212 162 74 / 0); } }
.req-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.req-k { font-size: 11px; font-weight: 800; color: #9a6a12; }
.req-main b { font-size: 14.5px; font-weight: 900; }
.req-main small { font-size: 12px; font-weight: 700; color: #5d6a63; line-height: 1.7; }
.req-acts { display: flex; flex-direction: column; gap: 5px; }
.mini { min-height: 30px; padding: 0 12px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: #fff; font: 800 11.5px Vazirmatn, sans-serif; color: #33443c; cursor: pointer; }
.mini.danger { color: #a4321f; }

/* ---- stats ---- */
.stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.stats div { display: flex; flex-direction: column; align-items: center; gap: 3px; padding: 12px 6px; border-radius: 16px; background: rgb(255 255 255 / 0.85); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05); text-align: center; }
.stats b { font-size: 20px; font-weight: 900; }
.stats b.down { color: #1b6e52; }
.stats b.up { color: #b0573f; }
.stats span { font-size: 10.5px; font-weight: 700; color: #6a776f; line-height: 1.5; }

/* ---- timeline ---- */
.card { display: flex; flex-direction: column; gap: 12px; padding: 16px 14px; border-radius: 22px; background: rgb(255 255 255 / 0.85); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05), 0 14px 30px -22px rgb(40 34 20 / 0.45); }
.card-h { display: flex; align-items: center; justify-content: space-between; }
.card h2 { margin: 0; font-size: 15px; font-weight: 900; }
.count { font-size: 11.5px; font-weight: 800; color: #6a776f; padding: 3px 9px; border-radius: 999px; background: #f1eee7; }
.tl { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 12px; position: relative; }
.tl::before { content: ''; position: absolute; top: 14px; bottom: 14px; right: 15px; width: 2px; background: linear-gradient(#d9d3c6, #ece8df); border-radius: 2px; }
.tl li { position: relative; display: flex; gap: 12px; align-items: flex-start; }
.node { position: relative; z-index: 1; width: 32px; height: 32px; flex: 0 0 auto; border-radius: 50%; display: grid; place-items: center; font-size: 13px; font-weight: 900; color: #6a776f; background: #fff; border: 2px solid #d9d3c6; box-sizing: border-box; }
.tl li.done .node { color: #fff; background: linear-gradient(160deg, #2a8a66, #0f4a37); border-color: #0f4a37; }
.tl li.nx .node { color: #2b1d05; background: linear-gradient(180deg, #f6dea8, #d4ad62); border-color: #c9a25a; box-shadow: 0 0 0 5px rgb(201 162 90 / 0.2); }
.tl li.missed .node, .tl li.cancelled .node { color: #a4321f; border-color: rgb(200 65 47 / 0.4); }
.tl-card { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; padding: 12px; border-radius: 16px; background: #f8f6f1; border: 1px solid rgb(13 42 33 / 0.05); }
.tl li.nx .tl-card { background: linear-gradient(160deg, #fffaf0, #fbf1dc); border-color: #ecd09a; }
.tl li.cancelled .tl-card { opacity: 0.6; }
.tl-top { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.num { font-size: 11.5px; font-weight: 900; color: #6a776f; }
.st { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 999px; background: #efece5; color: #5d6a63; }
.st i { font-style: normal; }
.st.done { background: rgb(27 110 82 / 0.12); color: #14553f; }
.st.next { background: #0f4a37; color: #f3d79a; }
.st.missed, .st.cancelled { background: rgb(200 65 47 / 0.1); color: #a4321f; }
.tl-t { font-size: 15px; font-weight: 900; }
.tl-t small { font-size: 12.5px; font-weight: 700; color: #5d6a63; }
.tl-meta { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 12px; font-weight: 700; color: #3f5049; }
.tl-w { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding-top: 7px; border-top: 1px dashed rgb(13 42 33 / 0.1); }
.w { font-size: 12.5px; font-weight: 700; color: #33443c; }
.w b { font-size: 15px; font-weight: 900; color: #0d2a21; }
.w.muted { color: #8a958e; font-size: 11.5px; }
.dl { font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 8px; }
.dl.down { background: rgb(27 110 82 / 0.12); color: #14553f; }
.dl.up { background: rgb(176 87 63 / 0.12); color: #8f3f2a; }
.dl.same { background: #efece5; color: #5d6a63; }
.tl-note { margin: 0; font-size: 11.5px; line-height: 1.8; color: #5d6a63; font-weight: 600; }
.empty { margin: 0; font-size: 12.5px; line-height: 2; color: #5d6a63; font-weight: 600; }

/* ---- aftercare ---- */
.ac-h { display: flex; align-items: center; gap: 8px; border: 0; background: none; padding: 0; font: inherit; color: inherit; cursor: pointer; text-align: right; }
.ac-h b { flex: 1; font-size: 14px; }
.ac-ic { font-size: 20px; }
.chev { font-size: 18px; transition: transform 0.2s; }
.chev.open { transform: rotate(180deg); }
.ac-body { display: flex; flex-direction: column; gap: 6px; }
.ac-body p { margin: 0; font-size: 12.5px; line-height: 2; font-weight: 600; color: #33443c; }

/* ---- sheet ---- */
.sheet-bg { position: fixed; inset: 0; z-index: 60; display: flex; align-items: flex-end; justify-content: center; background: rgb(8 30 23 / 0.45); backdrop-filter: blur(3px); }
.sheet { width: 100%; max-width: 420px; max-height: 92dvh; overflow-y: auto; box-sizing: border-box; display: flex; flex-direction: column; gap: 14px; padding: 10px 18px calc(18px + env(safe-area-inset-bottom)); border-radius: 26px 26px 0 0; background: #fbfaf7; direction: rtl; }
.grab { align-self: center; width: 44px; height: 5px; border-radius: 3px; background: #d9d3c6; }
.sheet h3 { margin: 0; font-size: 18px; font-weight: 900; }
.sheet-sub { margin: -8px 0 0; font-size: 12.5px; color: #5d6a63; font-weight: 600; line-height: 1.8; }
fieldset { border: 0; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
legend { padding: 0; margin-bottom: 8px; font-size: 13px; font-weight: 900; }
.chips { display: flex; flex-wrap: wrap; gap: 7px; }
.chips button, .tchips button { min-height: 38px; padding: 0 13px; border-radius: 12px; border: 1.5px solid rgb(13 42 33 / 0.1); background: #fff; font: 800 12.5px Vazirmatn, sans-serif; color: #33443c; cursor: pointer; }
.chips button.on, .tchips button.on { border-color: #0f4a37; background: #0f4a37; color: #fff; }
.tchips { display: grid; grid-template-columns: repeat(4, 1fr); gap: 7px; }
.tchips button { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; min-height: 58px; padding: 6px 2px; font-size: 11.5px; }
.tchips span { font-size: 18px; }
.date-in, .note-in { display: flex; flex-direction: column; gap: 6px; font-size: 12.5px; font-weight: 800; }
.date-in input, .note-in textarea { width: 100%; box-sizing: border-box; padding: 11px 12px; border-radius: 12px; border: 1.5px solid rgb(13 42 33 / 0.14); background: #fff; font: 700 14px Vazirmatn, sans-serif; }
.note-in textarea { resize: none; line-height: 1.8; font-size: 13px; }
.sheet-acts { display: flex; flex-direction: column; gap: 4px; }
.sheet-enter-active, .sheet-leave-active { transition: opacity 0.2s; }
.sheet-enter-active .sheet, .sheet-leave-active .sheet { transition: transform 0.25s ease; }
.sheet-enter-from, .sheet-leave-to { opacity: 0; }
.sheet-enter-from .sheet, .sheet-leave-to .sheet { transform: translateY(100%); }

@media (prefers-reduced-motion: reduce) {
  .req-dot, .sk { animation: none; }
  .ring-fg { transition: none; }
}
</style>
