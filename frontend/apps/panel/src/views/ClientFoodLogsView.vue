<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import {
  PhotoLightbox,
  ClientAvatar,
  addDaysIso,
  buildJalaliMonthGrid,
  formatJalaliFull,
  formatJalaliShort,
  formatJalaliWeekdayShort,
  formatNumber,
  formatTimeFa,
  toFaDigits,
  toJalaliParts,
} from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

type DayRow = {
  day: string
  is_today: boolean
  in_program: boolean
  status: string
  kcal: number
  kcal_target: number
  protein_g: number
  carbs_g: number
  fat_g: number
  fiber_g: number
  meals_expected: number
  meals_logged: number
  logs_count: number
  photo_count: number
  last_logged_at: string | null
  titles: string[]
}

const route = useRoute()
const router = useRouter()
const toast = usePanelToastStore()
const clientId = computed(() => Number(route.params.id))

const VIEW_KEY = 'hc_panel_foodlog_view'
const view = ref<'list' | 'calendar'>((safeGet(VIEW_KEY) as any) === 'calendar' ? 'calendar' : 'list')
watch(view, (v) => safeSet(VIEW_KEY, v))

const meta = ref<any>(null)
const days = ref<DayRow[]>([])
const rangeFrom = ref<string | null>(null)
const loadingDays = ref(true)
const loadingMore = ref(false)
const listFilter = ref<'all' | 'logged' | 'over' | 'empty'>('all')

const selectedDay = ref<string | null>(null)
const detail = ref<any>(null)
const loadingDetail = ref(false)
const lightbox = ref<string | null>(null)
const openLogs = ref<Record<number, boolean>>({})

// calendar month (jalali)
const calYm = ref<{ jy: number; jm: number } | null>(null)
const calDays = ref<Record<string, DayRow>>({})

function safeGet(k: string) {
  try {
    return localStorage.getItem(k)
  } catch {
    return null
  }
}
function safeSet(k: string, v: string) {
  try {
    localStorage.setItem(k, v)
  } catch {
    /* ignore */
  }
}

const STATUS: Record<string, { label: string; cls: string }> = {
  ok: { label: 'طبق برنامه', cls: 's-ok' },
  near: { label: 'نزدیک سقف', cls: 's-near' },
  over: { label: 'بیشتر از سقف', cls: 's-over' },
  partial: { label: 'ثبت ناقص', cls: 's-partial' },
  none: { label: 'ثبت نشده', cls: 's-none' },
  today: { label: 'امروز · در جریان', cls: 's-today' },
  today_empty: { label: 'امروز · هنوز ثبتی نیست', cls: 's-none' },
  future: { label: 'نیامده', cls: 's-future' },
  out: { label: 'خارج از دورهٔ برنامه', cls: 's-out' },
}
const st = (s: string) => STATUS[s] || STATUS.none

const SOURCE: Record<string, { label: string; short: string; cls: string }> = {
  photo: { label: 'عکس غذا · تحلیل هوش مصنوعی', short: 'عکس', cls: 'src-photo' },
  text_ai: { label: 'نوشتن متن · تحلیل هوش مصنوعی', short: 'متن', cls: 'src-text' },
  catalog: { label: 'انتخاب از فهرست غذاها', short: 'فهرست', cls: 'src-cat' },
}

async function loadDays(initial = false) {
  loadingDays.value = true
  try {
    const { data } = await panelApi.get(`/clients/${clientId.value}/food-days`)
    meta.value = data
    days.value = data.days || []
    rangeFrom.value = data.range?.from || null
    for (const d of days.value) calDays.value[d.day] = d
    if (initial) {
      const q = typeof route.query.day === 'string' ? route.query.day : null
      const start = q || data.today
      selectDay(start, false)
      const p = toJalaliParts(start)
      calYm.value = { jy: p.jy, jm: p.jm }
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loadingDays.value = false
  }
}

async function loadMore() {
  if (!rangeFrom.value) return
  loadingMore.value = true
  try {
    const end = addDaysIso(rangeFrom.value, -1)
    const { data } = await panelApi.get(`/clients/${clientId.value}/food-days`, { params: { end, from: addDaysIso(end, -41) } })
    days.value = [...days.value, ...(data.days || [])]
    rangeFrom.value = data.range?.from || null
    for (const d of data.days || []) calDays.value[d.day] = d
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loadingMore.value = false
  }
}

async function loadCalendarMonth() {
  if (!calYm.value) return
  const { jy, jm } = calYm.value
  const grid = buildJalaliMonthGrid(jy, jm, meta.value?.today)
  if (grid.cells.every((c) => !c.iso || calDays.value[c.iso])) return
  try {
    const { data } = await panelApi.get(`/clients/${clientId.value}/food-days`, { params: { from: grid.fromIso, end: grid.toIso } })
    for (const d of data.days || []) calDays.value[d.day] = d
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function selectDay(day: string, push = true) {
  selectedDay.value = day
  openLogs.value = {}
  if (push) router.replace({ query: { ...route.query, day } })
  loadingDetail.value = true
  try {
    const { data } = await panelApi.get(`/clients/${clientId.value}/food-days/${day}`)
    if (selectedDay.value === day) detail.value = data
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    if (selectedDay.value === day) loadingDetail.value = false
  }
  const p = toJalaliParts(day)
  if (view.value === 'calendar' && calYm.value && (calYm.value.jy !== p.jy || calYm.value.jm !== p.jm)) {
    calYm.value = { jy: p.jy, jm: p.jm }
  }
  if (typeof window !== 'undefined' && window.innerWidth < 1100) {
    document.getElementById('day-detail')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

onMounted(() => loadDays(true))
watch(calYm, loadCalendarMonth, { deep: true })
watch(view, (v) => {
  if (v === 'calendar') loadCalendarMonth()
})

const filteredDays = computed(() =>
  days.value.filter((d) => {
    if (d.status === 'future') return false
    if (listFilter.value === 'logged') return d.logs_count > 0
    if (listFilter.value === 'over') return d.status === 'over'
    if (listFilter.value === 'empty') return d.logs_count === 0 && d.in_program
    return d.in_program || d.logs_count > 0
  })
)

const calGrid = computed(() => (calYm.value ? buildJalaliMonthGrid(calYm.value.jy, calYm.value.jm, meta.value?.today) : null))

function shiftMonth(delta: number) {
  if (!calYm.value) return
  let { jy, jm } = calYm.value
  jm += delta
  if (jm < 1) {
    jm = 12
    jy--
  }
  if (jm > 12) {
    jm = 1
    jy++
  }
  calYm.value = { jy, jm }
}

const calMonthStats = computed(() => {
  const g = calGrid.value
  if (!g) return null
  const rows = g.cells.map((c) => (c.iso ? calDays.value[c.iso] : null)).filter(Boolean) as DayRow[]
  const logged = rows.filter((r) => r.logs_count > 0)
  return {
    logged: logged.length,
    ok: rows.filter((r) => r.status === 'ok').length,
    over: rows.filter((r) => r.status === 'over').length,
    avg: logged.length ? Math.round(logged.reduce((a, r) => a + r.kcal, 0) / logged.length) : 0,
  }
})

const canNextMonth = computed(() => {
  if (!calYm.value || !meta.value) return false
  const t = toJalaliParts(meta.value.today)
  return calYm.value.jy < t.jy || (calYm.value.jy === t.jy && calYm.value.jm < t.jm)
})

const lastLogged = computed(() => meta.value?.last_logged_day as string | null)
const todayIso = computed(() => meta.value?.today as string | undefined)
const showJumpLast = computed(() => !!lastLogged.value && lastLogged.value !== selectedDay.value)

function pct(a: number, b: number) {
  if (!b) return 0
  return Math.min(100, Math.round((a / b) * 100))
}

function fmt1(n: number | null | undefined) {
  if (n === null || n === undefined) return '—'
  const v = Math.round(Number(n) * 10) / 10
  return formatNumber(v, Number.isInteger(v) ? 0 : 1)
}

const NUTR = [
  { key: 'protein_g', name: 'پروتئین', unit: 'گرم', color: '#1b6e52', goal: 'min' },
  { key: 'carbs_g', name: 'کربوهیدرات', unit: 'گرم', color: '#c99a3a', goal: 'max' },
  { key: 'fat_g', name: 'چربی', unit: 'گرم', color: '#c46d55', goal: 'max' },
  { key: 'fiber_g', name: 'فیبر', unit: 'گرم', color: '#6f9a7f', goal: 'min' },
] as const

function nutrNote(n: any, goal: 'min' | 'max', unit: string) {
  if (!n || !n.target) return { text: 'هدفی در برنامه نیست', cls: 'nt-muted' }
  const diff = n.diff as number
  if (Math.abs(diff) < 0.5) return { text: 'دقیقاً به هدف رسید', cls: 'nt-ok' }
  if (diff > 0) {
    return goal === 'min'
      ? { text: `${fmt1(diff)} ${unit} کمبود`, cls: 'nt-warn' }
      : { text: `${fmt1(diff)} ${unit} زیر سقف`, cls: 'nt-ok' }
  }
  return goal === 'min'
    ? { text: `${fmt1(-diff)} ${unit} بیشتر از هدف`, cls: 'nt-ok' }
    : { text: `${fmt1(-diff)} ${unit} بیشتر از سقف`, cls: 'nt-bad' }
}

const kcalInfo = computed(() => {
  const n = detail.value?.nutrients?.kcal
  if (!n) return null
  const diff = n.diff as number
  if (!n.target) return { big: '—', label: 'برنامه‌ای برای این روز ثبت نشده', cls: 'nt-muted' }
  if (diff >= 0) return { big: formatNumber(diff), label: 'کالری کسری نسبت به سقف روزانه', cls: 'nt-ok' }
  return { big: formatNumber(-diff), label: 'کالری بیشتر از سقف روزانه', cls: 'nt-bad' }
})

const gauge = computed(() => {
  const n = detail.value?.nutrients?.kcal
  const r = 54
  const c = 2 * Math.PI * r
  const p = n?.target ? Math.min(1.25, n.consumed / n.target) : 0
  const over = n?.target && n.consumed > n.target
  return { r, c, dash: `${(Math.min(p, 1) * c).toFixed(1)} ${c.toFixed(1)}`, over, overDash: over ? `${((p - 1) * c).toFixed(1)} ${c.toFixed(1)}` : '0 999' }
})

const mealsLoggedCount = computed(() => (detail.value?.meals || []).filter((m: any) => m.id && m.logs.length).length)
const foodsCount = computed(() => (detail.value?.meals || []).reduce((a: number, m: any) => a + m.logs.reduce((b: number, l: any) => b + (l.items?.length || 1), 0), 0))

const MEAL_STATE: Record<string, { label: string; cls: string }> = {
  logged: { label: 'ثبت شده', cls: 'ms-ok' },
  missed: { label: 'ثبت نشده', cls: 'ms-miss' },
  due: { label: 'الان وقتشه', cls: 'ms-due' },
  upcoming: { label: 'هنوز نرسیده', cls: 'ms-up' },
}

function mealKcalCls(m: any) {
  if (!m.kcal_target || !m.kcal) return ''
  if (m.kcal > m.kcal_target * 1.1) return 'k-over'
  return 'k-ok'
}

function toggleLog(id: number) {
  openLogs.value[id] = !isOpen(id)
}
function isOpen(id: number) {
  return openLogs.value[id] ?? true
}

function dayLabel(d: DayRow) {
  if (d.is_today) return 'امروز'
  if (todayIso.value && d.day === addDaysIso(todayIso.value, -1)) return 'دیروز'
  return formatJalaliWeekdayShort(d.day)
}

function monthTitleFor(day: string) {
  const p = toJalaliParts(day)
  return `${['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'][p.jm - 1]} ${toFaDigits(p.jy)}`
}

const groupedDays = computed(() => {
  const out: { title: string; rows: DayRow[] }[] = []
  for (const d of filteredDays.value) {
    const t = monthTitleFor(d.day)
    const g = out[out.length - 1]
    if (!g || g.title !== t) out.push({ title: t, rows: [d] })
    else g.rows.push(d)
  }
  return out
})

</script>

<template>
  <div class="fl-wrap">
    <!-- header -->
    <header class="top">
      <div class="top-l">
        <router-link :to="`/clients/${clientId}`" class="back" aria-label="بازگشت به پروندهٔ مراجع">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
        </router-link>
        <ClientAvatar :name="meta?.client?.full_name" :src="meta?.client?.avatar_url" :size="48" ring />
        <div>
          <span class="crumb">
            <router-link to="/dashboard">مراجعان</router-link> ›
            <router-link :to="`/clients/${clientId}`">{{ meta?.client?.full_name || '…' }}</router-link>
            <template v-if="meta?.client?.code"> · <span dir="ltr">{{ meta.client.code }}</span></template>
          </span>
          <h1>غذاهای ثبت‌شده</h1>
        </div>
      </div>
      <div class="top-r">
        <button v-if="todayIso && selectedDay !== todayIso" type="button" class="btn gh" @click="selectDay(todayIso!)">
          امروز
        </button>
        <button v-if="showJumpLast" type="button" class="btn gold" @click="selectDay(lastLogged!)">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v4l2.5 2.5" /><path d="M3.05 11a9 9 0 1 1 .5 4" /><path d="M3 4v5h5" /></svg>
          آخرین ثبت · {{ formatJalaliShort(lastLogged) }}
        </button>
        <div class="tabs" role="tablist" aria-label="نوع نمایش">
          <button type="button" role="tab" :aria-selected="view === 'list'" :class="{ on: view === 'list' }" @click="view = 'list'">
            <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" /></svg>
            لیست روزها
          </button>
          <button type="button" role="tab" :aria-selected="view === 'calendar'" :class="{ on: view === 'calendar' }" @click="view = 'calendar'">
            <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="3" /><path d="M3.5 10h17M8 3v4M16 3v4" /></svg>
            تقویم
          </button>
        </div>
      </div>
    </header>

    <!-- program strip -->
    <section v-if="meta?.program" class="prog">
      <div class="prog-i"><span>سقف روزانه</span><b>{{ formatNumber(meta.program.daily_kcal) }} <small>کالری</small></b></div>
      <div class="prog-i"><span>پروتئین</span><b>{{ fmt1(meta.program.protein_g) }} <small>گرم</small></b></div>
      <div class="prog-i"><span>کربوهیدرات</span><b>{{ fmt1(meta.program.carbs_g) }} <small>گرم</small></b></div>
      <div class="prog-i"><span>چربی</span><b>{{ fmt1(meta.program.fat_g) }} <small>گرم</small></b></div>
      <div class="prog-i"><span>فیبر</span><b>{{ fmt1(meta.program.fiber_g) }} <small>گرم</small></b></div>
      <div class="prog-i"><span>دورهٔ برنامه</span><b class="sm">{{ formatJalaliShort(meta.program.starts_on) }} تا {{ formatJalaliShort(meta.program.ends_on) }}</b></div>
      <div class="prog-i"><span>میانگین روزهای ثبت‌شده</span><b>{{ formatNumber(meta.totals?.avg_kcal || 0) }} <small>کالری</small></b></div>
    </section>

    <div class="grid">
      <!-- ===== side: list / calendar ===== -->
      <aside class="side card">
        <template v-if="view === 'list'">
          <div class="side-hd">
            <div class="chips" role="group" aria-label="فیلتر روزها">
              <button type="button" :class="{ on: listFilter === 'all' }" @click="listFilter = 'all'">همه</button>
              <button type="button" :class="{ on: listFilter === 'logged' }" @click="listFilter = 'logged'">ثبت‌دار</button>
              <button type="button" :class="{ on: listFilter === 'over' }" @click="listFilter = 'over'">بیشتر از سقف</button>
              <button type="button" :class="{ on: listFilter === 'empty' }" @click="listFilter = 'empty'">بدون ثبت</button>
            </div>
          </div>
          <div v-if="loadingDays" class="sk-list">
            <div v-for="i in 6" :key="i" class="sk" />
          </div>
          <div v-else class="day-list">
            <template v-for="g in groupedDays" :key="g.title">
              <div class="m-title">{{ g.title }}</div>
              <button
                v-for="d in g.rows"
                :key="d.day"
                type="button"
                class="day-row"
                :class="[{ sel: d.day === selectedDay, empty: d.logs_count === 0 }, st(d.status).cls]"
                :aria-current="d.day === selectedDay ? 'date' : undefined"
                @click="selectDay(d.day)"
              >
                <span class="dr-date">
                  <b>{{ toFaDigits(toJalaliParts(d.day).jd) }}</b>
                  <small>{{ dayLabel(d) }}</small>
                </span>
                <span class="dr-main">
                  <span class="dr-top">
                    <span class="dr-kcal" v-if="d.logs_count">
                      <b>{{ formatNumber(d.kcal) }}</b>
                      <small v-if="d.kcal_target">/ {{ formatNumber(d.kcal_target) }}</small>
                    </span>
                    <span v-else class="dr-none">بدون ثبت</span>
                    <span class="pill" :class="st(d.status).cls">{{ st(d.status).label }}</span>
                  </span>
                  <span v-if="d.kcal_target" class="bar" aria-hidden="true">
                    <span :style="{ width: pct(d.kcal, d.kcal_target) + '%' }" />
                  </span>
                  <span v-if="d.logs_count" class="dr-meta">
                    {{ toFaDigits(d.meals_logged) }} از {{ toFaDigits(d.meals_expected) }} وعده ·
                    پروتئین {{ fmt1(d.protein_g) }} ·
                    {{ toFaDigits(d.logs_count) }} ثبت
                    <template v-if="d.photo_count"> · {{ toFaDigits(d.photo_count) }} عکس</template>
                  </span>
                </span>
              </button>
            </template>
            <div v-if="!filteredDays.length" class="empty-side">روزی با این فیلتر پیدا نشد.</div>
            <button v-if="rangeFrom && (!meta?.first_logged_day || rangeFrom > meta.first_logged_day)" type="button" class="btn gh more" :disabled="loadingMore" @click="loadMore">
              {{ loadingMore ? 'در حال بارگذاری…' : 'روزهای قبل‌تر' }}
            </button>
          </div>
        </template>

        <template v-else>
          <div v-if="calGrid" class="cal">
            <div class="cal-hd">
              <button type="button" class="ico" aria-label="ماه قبل" @click="shiftMonth(-1)">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
              </button>
              <b>{{ calGrid.title }}</b>
              <button type="button" class="ico" aria-label="ماه بعد" :disabled="!canNextMonth" @click="shiftMonth(1)">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6" /></svg>
              </button>
            </div>
            <div class="cal-wd" aria-hidden="true">
              <span v-for="w in ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج']" :key="w">{{ w }}</span>
            </div>
            <div class="cal-grid">
              <template v-for="(c, i) in calGrid.cells" :key="i">
                <span v-if="c.blank" class="cc blank" aria-hidden="true" />
                <button
                  v-else
                  type="button"
                  class="cc"
                  :class="[
                    calDays[c.iso!] ? st(calDays[c.iso!].status).cls : 's-out',
                    { sel: c.iso === selectedDay, today: c.isToday, fut: c.isFuture },
                  ]"
                  :disabled="c.isFuture"
                  :aria-label="`${formatJalaliFull(c.iso)}${calDays[c.iso!] ? '، ' + st(calDays[c.iso!].status).label : ''}`"
                  @click="selectDay(c.iso!)"
                >
                  <b>{{ c.jalaliLabel }}</b>
                  <small v-if="calDays[c.iso!]?.logs_count">{{ formatNumber(calDays[c.iso!].kcal) }}</small>
                </button>
              </template>
            </div>
            <div class="cal-leg">
              <span><i class="s-ok" />طبق برنامه</span>
              <span><i class="s-near" />نزدیک سقف</span>
              <span><i class="s-over" />بیشتر از سقف</span>
              <span><i class="s-partial" />ناقص</span>
              <span><i class="s-none" />ثبت نشده</span>
            </div>
            <div v-if="calMonthStats" class="cal-stats">
              <div><b>{{ toFaDigits(calMonthStats.logged) }}</b><span>روز ثبت‌دار</span></div>
              <div><b>{{ toFaDigits(calMonthStats.ok) }}</b><span>طبق برنامه</span></div>
              <div><b>{{ toFaDigits(calMonthStats.over) }}</b><span>بیشتر از سقف</span></div>
              <div><b>{{ formatNumber(calMonthStats.avg) }}</b><span>میانگین کالری</span></div>
            </div>
          </div>
        </template>
      </aside>

      <!-- ===== main: day detail ===== -->
      <main id="day-detail" class="main" aria-live="polite">
        <div v-if="loadingDetail && !detail" class="card sk-detail"><div class="sk" v-for="i in 4" :key="i" /></div>

        <template v-else-if="detail">
          <!-- day header -->
          <section class="card day-hd" :class="{ dim: loadingDetail }">
            <div class="dh-r">
              <button type="button" class="ico" :disabled="!detail.prev_logged_day" aria-label="روز ثبت‌شدهٔ قبلی" @click="selectDay(detail.prev_logged_day)">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
              </button>
              <div>
                <h2>{{ formatJalaliFull(detail.day) }}</h2>
                <div class="dh-sub">
                  <span class="pill" :class="st(detail.summary.status).cls">{{ st(detail.summary.status).label }}</span>
                  <span v-if="detail.summary.last_logged_at">آخرین ثبت ساعت {{ formatTimeFa(detail.summary.last_logged_at) }}</span>
                </div>
              </div>
              <button type="button" class="ico" :disabled="!detail.next_logged_day" aria-label="روز ثبت‌شدهٔ بعدی" @click="selectDay(detail.next_logged_day)">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6" /></svg>
              </button>
            </div>
            <div class="dh-facts">
              <span><b>{{ toFaDigits(mealsLoggedCount) }}</b> از {{ toFaDigits(detail.program?.meals_count || 0) }} وعده</span>
              <span><b>{{ toFaDigits(foodsCount) }}</b> قلم غذا</span>
              <span v-for="(n, k) in detail.sources" :key="k" class="src" :class="SOURCE[k]?.cls">{{ SOURCE[k]?.short }} {{ toFaDigits(n) }}</span>
              <span v-if="detail.ai?.requests" class="ai-cost">هوش مصنوعی: {{ toFaDigits(detail.ai.requests) }} تحلیل · <span dir="ltr">${{ detail.ai.cost_usd.toFixed(4) }}</span></span>
            </div>
          </section>

          <!-- empty day -->
          <section v-if="!detail.summary.logs_count && !detail.pending_logs.length" class="card empty-day">
            <svg aria-hidden="true" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#9aa59f" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11h18M5 11a7 7 0 0 0 14 0" /><path d="M9 4c0 1.5 1 1.5 1 3M13 4c0 1.5 1 1.5 1 3" /></svg>
            <h3>{{ detail.is_today ? 'امروز هنوز غذایی ثبت نشده' : 'در این روز غذایی ثبت نشده' }}</h3>
            <p v-if="detail.is_today && detail.program">برنامهٔ امروز {{ toFaDigits(detail.program.meals_count) }} وعده و سقف {{ formatNumber(detail.program.daily_kcal) }} کالری دارد.</p>
            <button v-if="lastLogged && lastLogged !== detail.day" type="button" class="btn pri" @click="selectDay(lastLogged)">
              رفتن به آخرین روز ثبت‌شده · {{ formatJalaliFull(lastLogged) }}
            </button>
          </section>

          <template v-else>
            <!-- nutrients -->
            <section class="card nutr" :class="{ dim: loadingDetail }">
              <div class="kc">
                <svg class="ring" viewBox="0 0 128 128" role="img" :aria-label="`${formatNumber(detail.nutrients.kcal.consumed)} از ${formatNumber(detail.nutrients.kcal.target)} کالری`">
                  <circle cx="64" cy="64" :r="gauge.r" fill="none" stroke="rgb(13 42 33 / 0.08)" stroke-width="11" />
                  <circle cx="64" cy="64" :r="gauge.r" fill="none" :stroke="gauge.over ? '#1b6e52' : 'url(#kg)'" stroke-width="11" stroke-linecap="round" :stroke-dasharray="gauge.dash" transform="rotate(-90 64 64)" />
                  <circle v-if="gauge.over" cx="64" cy="64" :r="gauge.r" fill="none" stroke="#c8412f" stroke-width="11" stroke-linecap="round" :stroke-dasharray="gauge.overDash" transform="rotate(-90 64 64)" />
                  <defs><linearGradient id="kg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#c9a25a" /><stop offset="1" stop-color="#1b6e52" /></linearGradient></defs>
                </svg>
                <div class="kc-c">
                  <b :class="{ red: gauge.over }">{{ formatNumber(detail.nutrients.kcal.consumed) }}</b>
                  <span>از {{ formatNumber(detail.nutrients.kcal.target) }} کالری</span>
                </div>
              </div>
              <div class="kc-txt">
                <span class="kc-lbl">جمع کالری دریافتی</span>
                <div v-if="kcalInfo" class="deficit" :class="kcalInfo.cls">
                  <b>{{ kcalInfo.big }}</b>
                  <span>{{ kcalInfo.label }}</span>
                </div>
                <span v-if="detail.nutrients.kcal.pct !== null" class="kc-pct">{{ toFaDigits(detail.nutrients.kcal.pct) }}٪ سقف روزانه</span>
              </div>
              <div class="macros">
                <div v-for="m in NUTR" :key="m.key" class="mac">
                  <div class="mac-hd"><i :style="{ background: m.color }" />{{ m.name }}</div>
                  <div class="mac-v">
                    <b>{{ fmt1(detail.nutrients[m.key].consumed) }}</b>
                    <small>/ {{ fmt1(detail.nutrients[m.key].target) }} {{ m.unit }}</small>
                  </div>
                  <span class="bar" aria-hidden="true"><span :style="{ width: pct(detail.nutrients[m.key].consumed, detail.nutrients[m.key].target) + '%', background: m.color }" /></span>
                  <span class="nt" :class="nutrNote(detail.nutrients[m.key], m.goal, m.unit).cls">{{ nutrNote(detail.nutrients[m.key], m.goal, m.unit).text }}</span>
                </div>
              </div>
            </section>

            <!-- meals -->
            <section class="meals" :class="{ dim: loadingDetail }">
              <article v-for="meal in detail.meals" :key="meal.id ?? 'other'" class="card meal" :class="MEAL_STATE[meal.state]?.cls">
                <header class="meal-hd">
                  <span class="m-ico" aria-hidden="true">
                    <svg v-if="meal.state === 'logged'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
                    <svg v-else-if="meal.state === 'missed'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 7v6M12 17h.01" /></svg>
                    <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="8.5" /><path d="M12 8v4l2.5 2" /></svg>
                  </span>
                  <div class="m-name">
                    <h3>{{ meal.name }}</h3>
                    <span v-if="meal.window_start">{{ formatTimeFa(meal.window_start) }} تا {{ formatTimeFa(meal.window_end) }}</span>
                  </div>
                  <span class="pill" :class="MEAL_STATE[meal.state]?.cls">{{ MEAL_STATE[meal.state]?.label }}</span>
                  <div class="m-k" :class="mealKcalCls(meal)">
                    <b>{{ formatNumber(meal.kcal) }}</b>
                    <small v-if="meal.kcal_target">/ {{ formatNumber(meal.kcal_target) }} کالری</small>
                    <small v-else>کالری</small>
                  </div>
                </header>

                <div v-if="meal.logs.length" class="m-macros">
                  <span>پروتئین <b>{{ fmt1(meal.protein_g) }}</b></span>
                  <span>کربو <b>{{ fmt1(meal.carbs_g) }}</b></span>
                  <span>چربی <b>{{ fmt1(meal.fat_g) }}</b></span>
                  <span>فیبر <b>{{ fmt1(meal.fiber_g) }}</b></span>
                </div>

                <p v-if="!meal.logs.length" class="m-empty">
                  {{ meal.state === 'missed' ? 'مراجع برای این وعده چیزی ثبت نکرده است.' : meal.state === 'due' ? 'الان وقت این وعده است و هنوز ثبتی ندارد.' : 'هنوز به ساعت این وعده نرسیده.' }}
                </p>

                <div v-for="log in meal.logs" :key="log.id" class="log">
                  <button type="button" class="log-hd" :aria-expanded="isOpen(log.id)" @click="toggleLog(log.id)">
                    <span class="src" :class="SOURCE[log.source]?.cls">
                      <svg v-if="log.source === 'photo'" aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.5" /></svg>
                      <svg v-else-if="log.source === 'text_ai'" aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16z" /></svg>
                      <svg v-else aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" /></svg>
                      {{ SOURCE[log.source]?.short }}
                    </span>
                    <span class="log-t">{{ log.title || 'بدون عنوان' }}</span>
                    <span class="log-time">{{ formatTimeFa(log.logged_at) }}</span>
                    <b class="log-k">{{ formatNumber(log.kcal) }} <small>کالری</small></b>
                    <svg class="chev" :class="{ up: isOpen(log.id) }" aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6" /></svg>
                  </button>

                  <div v-if="isOpen(log.id)" class="log-bd">
                    <div class="log-info">
                      <div v-if="log.photos?.length" class="thumbs">
                        <button v-for="p in log.photos" :key="p.id" type="button" class="thumb" aria-label="بزرگ کردن عکس غذا" @click="lightbox = p.url">
                          <img :src="p.url" alt="عکس غذای ثبت‌شده" loading="lazy" />
                        </button>
                      </div>
                      <div class="log-meta">
                        <span class="how">{{ SOURCE[log.source]?.label }}</span>
                        <blockquote v-if="log.raw_input && log.raw_input !== log.title">
                          <small>نوشتهٔ مراجع</small>
                          «{{ log.raw_input }}»
                        </blockquote>
                        <span v-if="log.edited_by_client" class="flag">مراجع مقدار پیشنهادی را تغییر داده</span>
                        <span v-if="log.is_estimate" class="flag warn">تخمینی — هوش مصنوعی مطمئن نبود</span>
                        <span v-if="log.ai?.simulated" class="flag bad">حالت آزمایشی — این عدد از هوش مصنوعی واقعی نیست</span>
                      </div>
                    </div>

                    <div class="tbl-scroll">
                      <table>
                        <thead>
                          <tr>
                            <th class="l">غذا</th>
                            <th>مقدار</th>
                            <th>گرم</th>
                            <th>کالری</th>
                            <th>پروتئین</th>
                            <th>کربو</th>
                            <th>چربی</th>
                            <th>فیبر</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr v-for="it in log.items" :key="it.id">
                            <td class="l">
                              {{ it.name }}
                              <span v-if="it.user_edited" class="ed" title="مراجع این مقدار را تغییر داده">ویرایش‌شده</span>
                            </td>
                            <td>{{ it.amount !== null ? fmt1(it.amount) : '—' }} {{ it.unit || '' }}</td>
                            <td>{{ it.grams !== null ? fmt1(it.grams) : '—' }}</td>
                            <td><b>{{ formatNumber(it.kcal) }}</b></td>
                            <td>{{ fmt1(it.protein_g) }}</td>
                            <td>{{ fmt1(it.carbs_g) }}</td>
                            <td>{{ fmt1(it.fat_g) }}</td>
                            <td>{{ fmt1(it.fiber_g) }}</td>
                          </tr>
                          <tr v-if="!log.items.length">
                            <td class="l" colspan="8" style="color: #6a776f">جزئیات اقلام ثبت نشده</td>
                          </tr>
                        </tbody>
                        <tfoot v-if="log.items.length > 1">
                          <tr>
                            <td class="l">جمع</td>
                            <td />
                            <td />
                            <td><b>{{ formatNumber(log.kcal) }}</b></td>
                            <td>{{ fmt1(log.protein_g) }}</td>
                            <td>{{ fmt1(log.carbs_g) }}</td>
                            <td>{{ fmt1(log.fat_g) }}</td>
                            <td>{{ fmt1(log.fiber_g) }}</td>
                          </tr>
                        </tfoot>
                      </table>
                    </div>

                    <div v-if="log.ai_recommendation || log.ai" class="ai-row">
                      <p v-if="log.ai_recommendation" class="ai-note">
                        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.8 4.6L18 9l-4.2 1.4L12 15l-1.8-4.6L6 9l4.2-1.4z" /></svg>
                        {{ log.ai_recommendation }}
                      </p>
                      <span v-if="log.ai" class="ai-badge" dir="ltr">{{ log.ai.model }} · {{ (log.ai.duration_ms / 1000).toFixed(1) }}s · ${{ log.ai.cost_usd.toFixed(4) }}</span>
                    </div>
                  </div>
                </div>
              </article>

              <article v-if="detail.pending_logs.length" class="card meal ms-pending">
                <header class="meal-hd">
                  <span class="m-ico" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="8.5" /><path d="M12 8v4" /><path d="M12 16h.01" /></svg>
                  </span>
                  <div class="m-name">
                    <h3>تحلیل‌شده ولی تأیید نشده</h3>
                    <span>در جمع روز حساب نشده‌اند</span>
                  </div>
                </header>
                <div v-for="log in detail.pending_logs" :key="log.id" class="log pend">
                  <div class="log-hd static">
                    <span class="src" :class="SOURCE[log.source]?.cls">{{ SOURCE[log.source]?.short }}</span>
                    <span class="log-t">{{ log.title || log.raw_input || 'بدون عنوان' }}</span>
                    <span class="log-time">{{ formatTimeFa(log.logged_at) }}</span>
                    <b class="log-k">{{ formatNumber(log.kcal) }} <small>کالری</small></b>
                  </div>
                </div>
              </article>
            </section>
          </template>
        </template>
      </main>
    </div>

    <PhotoLightbox v-if="lightbox" :src="lightbox" alt="عکس غذا" @close="lightbox = null" />
  </div>
</template>

<style scoped>
.fl-wrap { display: flex; flex-direction: column; gap: 16px; color: #0d2a21; }
.top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 14px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top-l { display: flex; align-items: center; gap: 12px; }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #5d6a63; }
.crumb a { color: inherit; text-decoration: none; }
.crumb a:hover { color: #0d2a21; text-decoration: underline; }
.top-r { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.back { width: 40px; height: 40px; border-radius: 11px; display: grid; place-items: center; color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }

.tabs { display: inline-flex; gap: 4px; padding: 4px; border-radius: 11px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 36px; padding: 0 14px; border: 0; border-radius: 8px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.btn { min-height: 38px; padding: 0 14px; border-radius: 10px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 7px; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 10px 22px -12px rgb(15 74 55 / 0.8); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.8); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.gold { color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.btn:disabled { opacity: 0.55; cursor: default; }
.ico { width: 36px; height: 36px; border-radius: 10px; border: 1px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.85); color: #0d2a21; display: grid; place-items: center; cursor: pointer; flex: 0 0 auto; }
.ico:disabled { opacity: 0.35; cursor: default; }

.card { border-radius: 16px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.8), rgb(255 255 255 / 0.56)); backdrop-filter: blur(22px); -webkit-backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }

.prog { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 1px; border-radius: 14px; overflow: hidden; background: rgb(13 42 33 / 0.07); border: 1px solid rgb(13 42 33 / 0.06); }
.prog-i { display: flex; flex-direction: column; gap: 4px; padding: 11px 14px; background: rgb(255 255 255 / 0.72); }
.prog-i span { font-size: 11px; font-weight: 700; color: #5d6a63; }
.prog-i b { font-size: 16px; font-weight: 900; }
.prog-i b.sm { font-size: 13px; }
.prog-i small { font-size: 11px; font-weight: 600; color: #5d6a63; }

.grid { display: grid; grid-template-columns: 360px minmax(0, 1fr); gap: 16px; align-items: start; }
.side { position: sticky; top: 16px; padding: 14px; max-height: calc(100vh - 32px); display: flex; flex-direction: column; gap: 10px; overflow: hidden; }
.side-hd { display: flex; flex-direction: column; gap: 8px; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chips button { min-height: 32px; padding: 0 12px; border-radius: 999px; cursor: pointer; font: 700 12px/1 Vazirmatn, sans-serif; color: #34433c; background: rgb(255 255 255 / 0.7); border: 1px solid rgb(13 42 33 / 0.1); }
.chips button.on { color: #ffffff; background: #0f4a37; border-color: #0f4a37; }

.day-list { overflow-y: auto; margin: 0 -6px; padding: 0 6px 6px; display: flex; flex-direction: column; gap: 6px; }
.m-title { position: sticky; top: 0; z-index: 1; padding: 8px 4px 4px; font-size: 11.5px; font-weight: 900; color: #8a6a32; background: linear-gradient(180deg, rgb(250 249 246 / 0.98) 70%, rgb(250 249 246 / 0)); }
.day-row { width: 100%; display: flex; align-items: stretch; gap: 10px; padding: 10px; border-radius: 13px; border: 1px solid rgb(13 42 33 / 0.07); background: rgb(255 255 255 / 0.66); cursor: pointer; text-align: right; font-family: Vazirmatn, sans-serif; color: inherit; transition: background 0.15s, border-color 0.15s, transform 0.15s; }
.day-row:hover { background: #ffffff; border-color: rgb(13 42 33 / 0.14); }
.day-row.sel { background: #ffffff; border-color: #1b6e52; box-shadow: 0 0 0 2px rgb(27 110 82 / 0.18), 0 12px 26px -18px rgb(15 74 55 / 0.7); }
.day-row.empty { background: rgb(255 255 255 / 0.4); }
.dr-date { width: 46px; flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; border-radius: 10px; background: rgb(13 42 33 / 0.05); }
.dr-date b { font-size: 18px; font-weight: 900; line-height: 1; }
.dr-date small { font-size: 10.5px; font-weight: 700; color: #5d6a63; }
.day-row.sel .dr-date { background: #0f4a37; color: #ffffff; }
.day-row.sel .dr-date small { color: #f3dfaa; }
.dr-main { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 6px; justify-content: center; }
.dr-top { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.dr-kcal b { font-size: 15px; font-weight: 900; }
.dr-kcal small { font-size: 11px; font-weight: 600; color: #5d6a63; }
.dr-none { font-size: 12px; font-weight: 700; color: #6a776f; }
.dr-meta { font-size: 11px; font-weight: 600; color: #4f5d56; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bar { display: block; height: 5px; border-radius: 999px; background: rgb(13 42 33 / 0.08); overflow: hidden; }
.bar > span { display: block; height: 100%; border-radius: inherit; background: #1b6e52; }
.s-over .bar > span { background: #c8412f; }
.s-near .bar > span { background: #b9861d; }
.s-partial .bar > span { background: #c9a25a; }
.more { margin-top: 4px; }
.empty-side { padding: 24px 8px; text-align: center; font-size: 12.5px; color: #5d6a63; }

.pill { display: inline-flex; align-items: center; height: 22px; padding: 0 8px; border-radius: 999px; font-size: 10.5px; font-weight: 800; white-space: nowrap; }
.pill.s-ok, .pill.ms-ok { color: #14553f; background: rgb(31 138 95 / 0.13); }
.pill.s-near { color: #7a5410; background: rgb(210 154 30 / 0.18); }
.pill.s-over { color: #ffffff; background: #c8412f; }
.pill.s-partial { color: #7a5410; background: rgb(201 162 90 / 0.18); }
.pill.s-none, .pill.ms-miss { color: #a4321f; background: rgb(200 65 47 / 0.09); }
.pill.s-today, .pill.ms-due { color: #7a5410; background: rgb(210 154 30 / 0.18); box-shadow: inset 0 0 0 1px rgb(210 154 30 / 0.4); }
.pill.s-future, .pill.s-out, .pill.ms-up { color: #5d6a63; background: rgb(13 42 33 / 0.06); }

/* calendar */
.cal { display: flex; flex-direction: column; gap: 10px; }
.cal-hd { display: flex; align-items: center; justify-content: space-between; }
.cal-hd b { font-size: 15px; font-weight: 900; }
.cal-wd, .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; }
.cal-wd span { text-align: center; font-size: 11px; font-weight: 800; color: #6a776f; }
.cc { aspect-ratio: 1 / 1.05; border-radius: 10px; border: 0; cursor: pointer; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1px; font-family: Vazirmatn, sans-serif; color: #0d2a21; background: rgb(255 255 255 / 0.6); transition: transform 0.12s; }
.cc:hover:not(:disabled) { transform: translateY(-1px); }
.cc b { font-size: 14px; font-weight: 900; line-height: 1; }
.cc small { font-size: 9px; font-weight: 700; opacity: 0.85; }
.cc.blank { background: transparent; }
.cc.s-ok { background: rgb(31 138 95 / 0.16); color: #0f4a37; }
.cc.s-near { background: rgb(210 154 30 / 0.22); color: #6a4708; }
.cc.s-over { background: rgb(200 65 47 / 0.16); color: #8d2a19; }
.cc.s-partial { background: rgb(201 162 90 / 0.14); color: #6a4708; }
.cc.s-none { background: rgb(255 255 255 / 0.75); box-shadow: inset 0 0 0 1px rgb(13 42 33 / 0.12); color: #4f5d56; }
.cc.s-today, .cc.s-today_empty { background: rgb(255 255 255 / 0.9); }
.cc.s-out, .cc.fut { background: transparent; color: #9aa59f; }
.cc.today { box-shadow: inset 0 0 0 2px #c9a25a; }
.cc.sel { background: #0f4a37 !important; color: #ffffff !important; box-shadow: 0 10px 20px -10px rgb(15 74 55 / 0.9); }
.cc:disabled { cursor: default; }
.cal-leg { display: flex; flex-wrap: wrap; gap: 6px 12px; font-size: 11px; font-weight: 700; color: #34433c; }
.cal-leg span { display: inline-flex; align-items: center; gap: 5px; }
.cal-leg i { width: 11px; height: 11px; border-radius: 4px; }
.cal-leg i.s-ok { background: rgb(31 138 95 / 0.35); }
.cal-leg i.s-near { background: rgb(210 154 30 / 0.45); }
.cal-leg i.s-over { background: rgb(200 65 47 / 0.4); }
.cal-leg i.s-partial { background: rgb(201 162 90 / 0.32); }
.cal-leg i.s-none { background: #ffffff; box-shadow: inset 0 0 0 1px rgb(13 42 33 / 0.25); }
.cal-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; padding-top: 10px; border-top: 1px solid rgb(13 42 33 / 0.07); }
.cal-stats div { display: flex; flex-direction: column; align-items: center; gap: 2px; text-align: center; }
.cal-stats b { font-size: 16px; font-weight: 900; }
.cal-stats span { font-size: 10px; font-weight: 700; color: #5d6a63; }

/* main */
.main { display: flex; flex-direction: column; gap: 14px; min-width: 0; scroll-margin-top: 16px; }
.dim { opacity: 0.55; transition: opacity 0.2s; }
.day-hd { display: flex; flex-direction: column; gap: 12px; }
.dh-r { display: flex; align-items: center; gap: 12px; }
.dh-r > div { flex: 1 1 auto; text-align: center; }
.dh-r h2 { margin: 0; font-size: 21px; font-weight: 900; }
.dh-sub { margin-top: 6px; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; font-size: 12px; font-weight: 600; color: #5d6a63; }
.dh-facts { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; padding-top: 12px; border-top: 1px dashed rgb(13 42 33 / 0.12); font-size: 12px; font-weight: 600; color: #34433c; }
.dh-facts > span { display: inline-flex; align-items: center; gap: 4px; padding: 5px 10px; border-radius: 999px; background: rgb(13 42 33 / 0.05); }
.dh-facts b { font-weight: 900; }
.ai-cost { color: #4f5d56; }

.src { display: inline-flex; align-items: center; gap: 4px; height: 22px; padding: 0 8px; border-radius: 7px; font-size: 10.5px; font-weight: 800; white-space: nowrap; flex: 0 0 auto; }
.src-photo { color: #14553f !important; background: rgb(31 138 95 / 0.12) !important; }
.src-text { color: #3d4f86 !important; background: rgb(61 79 134 / 0.1) !important; }
.src-cat { color: #6a4708 !important; background: rgb(201 162 90 / 0.18) !important; }

.empty-day { display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 44px 18px; text-align: center; }
.empty-day h3 { margin: 4px 0 0; font-size: 18px; font-weight: 900; }
.empty-day p { margin: 0; font-size: 13px; color: #5d6a63; }

.nutr { display: grid; grid-template-columns: auto 1fr; gap: 18px 22px; align-items: center; }
.kc { position: relative; width: 148px; height: 148px; }
.ring { width: 100%; height: 100%; }
.kc-c { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; text-align: center; }
.kc-c b { font-size: 27px; font-weight: 900; line-height: 1; }
.kc-c b.red { color: #b0321f; }
.kc-c span { font-size: 11px; font-weight: 700; color: #5d6a63; }
.kc-txt { display: flex; flex-direction: column; gap: 6px; }
.kc-lbl { font-size: 12.5px; font-weight: 800; color: #5d6a63; }
.deficit { display: flex; align-items: baseline; flex-wrap: wrap; gap: 8px; }
.deficit b { font-size: 34px; font-weight: 900; line-height: 1.1; }
.deficit span { font-size: 13.5px; font-weight: 800; }
.kc-pct { font-size: 12px; font-weight: 700; color: #5d6a63; }
.nt-ok { color: #14553f; }
.nt-warn { color: #8a5a12; }
.nt-bad { color: #b0321f; }
.nt-muted { color: #6a776f; }
.macros { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.mac { display: flex; flex-direction: column; gap: 6px; padding: 12px; border-radius: 13px; background: rgb(255 255 255 / 0.7); border: 1px solid rgb(13 42 33 / 0.06); }
.mac-hd { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.mac-hd i { width: 8px; height: 8px; border-radius: 3px; }
.mac-v b { font-size: 20px; font-weight: 900; }
.mac-v small { font-size: 11px; font-weight: 600; color: #5d6a63; }
.nt { font-size: 11.5px; font-weight: 800; }

.meals { display: flex; flex-direction: column; gap: 12px; }
.meal { padding: 0; overflow: hidden; }
.meal-hd { display: flex; align-items: center; gap: 10px; padding: 14px 16px; }
.m-ico { width: 32px; height: 32px; border-radius: 10px; display: grid; place-items: center; flex: 0 0 auto; color: #5d6a63; background: rgb(13 42 33 / 0.06); }
.ms-ok .m-ico { color: #ffffff; background: #1b6e52; }
.ms-miss .m-ico { color: #ffffff; background: #c8412f; }
.ms-due .m-ico { color: #7a5410; background: rgb(210 154 30 / 0.25); }
.ms-pending .m-ico { color: #3d4f86; background: rgb(61 79 134 / 0.12); }
.m-name { flex: 1 1 auto; min-width: 0; }
.m-name h3 { margin: 0; font-size: 15.5px; font-weight: 900; }
.m-name span { font-size: 11.5px; font-weight: 600; color: #5d6a63; }
.m-k { text-align: left; white-space: nowrap; }
.m-k b { font-size: 18px; font-weight: 900; }
.m-k small { font-size: 11px; font-weight: 600; color: #5d6a63; margin-right: 3px; }
.m-k.k-over b { color: #b0321f; }
.m-macros { display: flex; flex-wrap: wrap; gap: 6px 14px; padding: 0 16px 12px 16px; margin-right: 42px; font-size: 11.5px; color: #4f5d56; }
.m-macros b { font-weight: 900; color: #0d2a21; }
.m-empty { margin: 0; padding: 0 16px 16px; margin-right: 42px; font-size: 12.5px; font-weight: 600; color: #6a776f; }
.ms-miss .m-empty { color: #a4321f; }

.log { border-top: 1px solid rgb(13 42 33 / 0.07); }
.log-hd { width: 100%; display: flex; align-items: center; gap: 10px; padding: 12px 16px; border: 0; background: rgb(255 255 255 / 0.4); cursor: pointer; text-align: right; font-family: Vazirmatn, sans-serif; color: inherit; }
.log-hd:hover { background: rgb(255 255 255 / 0.8); }
.log-hd.static { cursor: default; }
.log-t { flex: 1 1 auto; min-width: 0; font-size: 13.5px; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.log-time { font-size: 12px; font-weight: 700; color: #5d6a63; }
.log-k { font-size: 14px; font-weight: 900; white-space: nowrap; }
.log-k small { font-size: 10.5px; font-weight: 600; color: #5d6a63; }
.chev { color: #6a776f; transition: transform 0.2s; }
.chev.up { transform: rotate(180deg); }
.log-bd { display: flex; flex-direction: column; gap: 12px; padding: 4px 16px 16px; background: rgb(255 255 255 / 0.4); }
.log-info { display: flex; gap: 14px; align-items: flex-start; }
.thumbs { display: flex; gap: 8px; flex: 0 0 auto; }
.thumb { width: 104px; height: 104px; padding: 0; border: 0; border-radius: 12px; overflow: hidden; cursor: zoom-in; background: rgb(13 42 33 / 0.06); box-shadow: 0 10px 22px -16px rgb(13 42 33 / 0.6); }
.thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.log-meta { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; min-width: 0; }
.how { font-size: 12px; font-weight: 800; color: #34433c; }
blockquote { margin: 0; padding: 8px 12px; border-radius: 10px; background: rgb(13 42 33 / 0.045); font-size: 13px; font-weight: 600; color: #1f2f28; line-height: 1.8; }
blockquote small { display: block; font-size: 10.5px; font-weight: 800; color: #6a776f; }
.flag { font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 6px; color: #3d4f86; background: rgb(61 79 134 / 0.09); }
.flag.warn { color: #7a5410; background: rgb(210 154 30 / 0.16); }
.flag.bad { color: #ffffff; background: #c8412f; }

.tbl-scroll { overflow-x: auto; border-radius: 12px; border: 1px solid rgb(13 42 33 / 0.07); background: rgb(255 255 255 / 0.75); }
table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
th { font-size: 11px; font-weight: 800; color: #5d6a63; text-align: center; padding: 9px 8px; border-bottom: 1px solid rgb(13 42 33 / 0.08); white-space: nowrap; background: rgb(13 42 33 / 0.03); }
td { padding: 9px 8px; border-bottom: 1px solid rgb(13 42 33 / 0.05); text-align: center; white-space: nowrap; }
td.l, th.l { text-align: right; }
tbody tr:last-child td { border-bottom: 0; }
tfoot td { font-weight: 800; background: rgb(201 162 90 / 0.08); border-top: 1px solid rgb(13 42 33 / 0.08); }
.ed { margin-right: 6px; font-size: 10px; font-weight: 800; color: #3d4f86; background: rgb(61 79 134 / 0.09); padding: 2px 6px; border-radius: 5px; }
.ai-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.ai-note { margin: 0; flex: 1 1 260px; display: flex; gap: 6px; align-items: flex-start; font-size: 12.5px; font-weight: 600; line-height: 1.8; color: #14553f; }
.ai-note svg { flex: 0 0 auto; margin-top: 5px; color: #b08a45; }
.ai-badge { font: 600 10.5px/1 ui-monospace, Menlo, monospace; color: #5d6a63; padding: 5px 8px; border-radius: 6px; background: rgb(13 42 33 / 0.05); }

.sk-list, .sk-detail { display: flex; flex-direction: column; gap: 8px; }
.sk { height: 62px; border-radius: 12px; background: linear-gradient(90deg, rgb(13 42 33 / 0.05), rgb(13 42 33 / 0.1), rgb(13 42 33 / 0.05)); background-size: 200% 100%; animation: sk 1.2s linear infinite; }
@keyframes sk { from { background-position: 200% 0; } to { background-position: -200% 0; } }

@media (max-width: 1100px) {
  .grid { grid-template-columns: 1fr; }
  .side { position: static; max-height: none; }
  .day-list { max-height: 360px; }
}
@media (max-width: 640px) {
  .macros { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .nutr { grid-template-columns: 1fr; justify-items: center; text-align: center; }
  .kc-txt { align-items: center; }
  .deficit { justify-content: center; }
  .log-info { flex-direction: column; }
  .m-macros, .m-empty { margin-right: 0; }
  .log-time { display: none; }
  .top h1 { font-size: 20px; }
  .cal-stats { grid-template-columns: repeat(2, 1fr); }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  .thumbs img { width: 72px; height: 72px; }
  .btn, .ico { min-height: 44px; }
  .ico { width: 44px; height: 44px; }
}
</style>
