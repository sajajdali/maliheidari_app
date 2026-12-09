<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import {
  addDaysIso,
  formatJalaliFull,
  formatJalaliShort,
  formatJalaliWeekdayShort,
  formatNumber,
  toFaDigits,
} from '@heidari/ui'
import { clientApi } from '../api'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'
import ClientTabBar from '../components/ClientTabBar.vue'
import { ClientAvatar } from '@heidari/ui'
import LogChooseSheet from '../components/LogChooseSheet.vue'
import LogDayGatePanel from '../components/LogDayGatePanel.vue'
import PushCard from '../components/PushCard.vue'
import WelcomeGuide from '../components/WelcomeGuide.vue'
import { playChime, unlockChimeOnFirstTouch } from '../utils/chime'
import { evaluateLogDay } from '../utils/programDay'
import { LOGO_HD_SRC } from '../branding/logo'

const logoHd = LOGO_HD_SRC

const DISMISSED_NOTICES_KEY = 'heidari.client.dismissedHomeNotices'

const router = useRouter()
const auth = useClientAuthStore()
const toast = useClientToastStore()

const loading = ref(true)
const selectedDay = ref<string>('')
const home = ref<any>(null)
const openMealId = ref<number | null>(null)
const logChooseOpen = ref(false)
const logChooseMealId = ref<number | null>(null)
const gatePromptOpen = ref(false)
const confirmDelete = ref<{ logId: number; name: string; meal: string; kcal: number } | null>(null)
const deleting = ref(false)
const dismissedNotices = ref<string[]>([])

function dismissedStorageKey(): string | null {
  const id = auth.client?.id
  return id != null ? `${DISMISSED_NOTICES_KEY}.${id}` : null
}

function loadDismissedNotices(): string[] {
  const key = dismissedStorageKey()
  if (!key) return []
  try {
    const raw = localStorage.getItem(key)
    if (!raw) return []
    const parsed = JSON.parse(raw)
    return Array.isArray(parsed) ? parsed.filter((x): x is string => typeof x === 'string') : []
  } catch {
    return []
  }
}

function persistDismissedNotices(ids: string[]) {
  const key = dismissedStorageKey()
  if (!key) return
  localStorage.setItem(key, JSON.stringify(ids))
}

watch(
  () => auth.client?.id,
  () => {
    dismissedNotices.value = loadDismissedNotices()
  },
  { immediate: true },
)

async function loadHome(day?: string, silent = false) {
  if (!silent) loading.value = true
  try {
    const { data } = await clientApi.get('/home/today', { params: day ? { day } : {}, headers: silent ? { 'X-Silent': '1' } : undefined })
    home.value = data
    selectedDay.value = data.day
  } catch (err) {
    if (!silent) toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(() => loadHome())
// quietly check for new messages every minute while the app is open
let pollTimer: number | undefined
onMounted(() => {
  unlockChimeOnFirstTouch()
  pollTimer = window.setInterval(() => {
    if (document.visibilityState === 'visible') loadHome(selectedDay.value || undefined, true)
  }, 60000)
})
onBeforeUnmount(() => window.clearInterval(pollTimer))

// A notification arrived while the app is open → refresh badges / counts quietly.
const onPushArrived = () => loadHome(selectedDay.value || undefined, true)
onMounted(() => window.addEventListener('hd-push', onPushArrived))
onBeforeUnmount(() => window.removeEventListener('hd-push', onPushArrived))

const selectedMonthLabel = computed(() => {
  const iso = selectedDay.value || todayIso.value
  if (!iso) return 'روزهای هفته'
  const parts = formatJalaliFull(iso).split(' ') // «سه‌شنبه ۲۵ آذر ۱۴۰۵»
  return parts.length >= 4 ? `${parts[parts.length - 2]} ${parts[parts.length - 1]}` : formatJalaliFull(iso)
})
const dateLabel = computed(() => (selectedDay.value ? formatJalaliFull(selectedDay.value) : ''))

const DOT_COLORS: Record<string, string> = {
  ok: '#1b6e52',
  over: '#c8412f',
  near: '#d9a62b',
  partial: '#d9a62b',
  none: '#b9c2bd',
  future: 'transparent',
}

const weekStrip = computed(() => {
  const list = home.value?.week_days || []
  return list.map((d: any) => {
    const sel = d.day === selectedDay.value
    const st = d.status || 'none'
    return {
      iso: d.day,
      short: d.is_today ? 'امروز' : formatJalaliWeekdayShort(d.day),
      num: formatJalaliShort(d.day).split(' ')[0],
      dot: DOT_COLORS[st] || 'transparent',
      cls:
        'day' +
        (d.is_today ? ' today' : '') +
        (sel ? ' on' : '') +
        (sel && st === 'over' ? ' over' : '') +
        (sel && st === 'near' ? ' near' : ''),
    }
  })
})

function shiftDay(delta: number) {
  if (!selectedDay.value) return
  loadHome(addDaysIso(selectedDay.value, delta))
}

const summary = computed(() => home.value?.summary || { kcal_consumed: 0, kcal_target: 1400, kcal_remaining: 1400, carbs_g: 0, protein_g: 0, fat_g: 0, fiber_g: 0, status: 'none' })
const program = computed(() => home.value?.program || { daily_kcal: 1400, carbs_g: 180, protein_g: 115, fat_g: 45, fiber_g: 25 })
const bodyStats = computed(() => home.value?.body_stats || {})
const todayIso = computed(() => {
  const fromApi = home.value?.today
  if (fromApi) return String(fromApi)
  const weekToday = (home.value?.week_days || []).find((d: any) => d.is_today)?.day
  return weekToday ? String(weekToday) : selectedDay.value
})
const logGate = computed(() =>
  evaluateLogDay({
    day: selectedDay.value || todayIso.value,
    today: todayIso.value || selectedDay.value,
    startsOn: program.value?.starts_on,
    endsOn: program.value?.ends_on,
  }),
)
const canLogSelectedDay = computed(() => logGate.value.canLog)

function goToToday() {
  openMealId.value = null
  logChooseOpen.value = false
  if (todayIso.value) loadHome(todayIso.value)
  else loadHome()
}

const cap = computed(() => Number(summary.value.kcal_target || program.value.daily_kcal || 1400))
const consumed = computed(() => Math.round(Number(summary.value.kcal_consumed || 0)))
const ratio = computed(() => Math.min(1, cap.value > 0 ? consumed.value / cap.value : 0))
const level = computed<'ok' | 'near' | 'over'>(() => {
  if (consumed.value > cap.value) return 'over'
  if (consumed.value >= cap.value * 0.85) return 'near'
  return 'ok'
})
const diff = computed(() => Math.abs(cap.value - consumed.value))
const arcOffset = computed(() => (471.24 * (1 - ratio.value)).toFixed(2))
const needleDeg = computed(() => (-180 * ratio.value).toFixed(2))
const arcStroke = computed(() => (level.value === 'over' ? '#c8412f' : level.value === 'near' ? '#d9a62b' : 'url(#harc)'))
const needleColor = computed(() => (level.value === 'over' ? '#c8412f' : level.value === 'near' ? '#b9861d' : '#0d2a21'))

const macros = computed(() => {
  const defs = [
    { key: 'carbs_g', name: 'کربوهیدرات', color: '#d4a24c', goal: Number(program.value.carbs_g || 180) },
    { key: 'protein_g', name: 'پروتئین', color: '#1b6e52', goal: Number(program.value.protein_g || 115) },
    { key: 'fat_g', name: 'چربی', color: '#c46d55', goal: Number(program.value.fat_g || 45) },
    { key: 'fiber_g', name: 'فیبر', color: '#7aa88a', goal: Number(program.value.fiber_g || 25) },
  ]
  return defs.map((g, idx) => {
    const eaten = Math.round(Number(summary.value[g.key] || 0))
    const over = eaten > g.goal
    return {
      name: g.name,
      color: over ? '#c8412f' : g.color,
      eaten: toFaDigits(eaten),
      left: toFaDigits(Math.abs(Math.round(g.goal - eaten))),
      leftText: over ? ' بیشتر' : ' تا مونده',
      leftColor: over ? '#c8412f' : '#1b6e52',
      pct: Math.min(100, g.goal > 0 ? Math.round((eaten / g.goal) * 100) : 0),
      delay: (0.4 + idx * 0.1).toFixed(1),
    }
  })
})

const SUB_COLOR: Record<string, string> = {
  logged: '#14553f',
  missed: '#c8412f',
  due: '#8a5a12',
  upcoming: '#6a776f',
}

const mealRows = computed(() => {
  return (home.value?.meals || []).map((m: any) => {
    const st = m.state || 'upcoming'
    const ws = m.window_start ? toFaDigits(String(m.window_start).slice(0, 5)) : ''
    const we = m.window_end ? toFaDigits(String(m.window_end).slice(0, 5)) : ''
    const win = ws && we ? `${ws} تا ${we}` : ''
    const count = (m.logs || []).length
    const statusText =
      st === 'logged'
        ? `${toFaDigits(count)} وعده ثبت شده`
        : st === 'missed'
          ? 'موعدش گذشت؛ ثبت نشده'
          : st === 'due'
            ? `الان وقتشه؛ تا ساعت ${we || 'پایان بازه'} ثبت کن`
            : ws
              ? `از ساعت ${ws}`
              : 'در انتظار موعد'
    return {
      ...m,
      st,
      windowLabel: win,
      statusText,
      subColor: SUB_COLOR[st] || '#6a776f',
      rowCls: 'mrow ' + (st === 'logged' ? '' : st),
      icoCls: 'm-ic ' + st,
      kcalNum: Math.round(Number(m.logged_kcal ?? m.kcal_consumed ?? 0)),
    }
  })
})

const loggedMealsCount = computed(() => mealRows.value.filter((m: any) => m.st === 'logged').length)
const activeSheetMeal = computed(() => mealRows.value.find((m: any) => m.id === openMealId.value) || null)

// Floating top reminders (matching Home.dc.html)
const notices = computed(() => {
  const day = selectedDay.value || home.value?.day || ''
  const list: Array<{ id: string; cls: string; title: string; body: string; cta: string; action: () => void }> = []
  const chatN = Number(home.value?.unread_chat || 0)
  if (chatN > 0) {
    list.push({
      id: `chat-${chatN}`,
      cls: 'chat',
      title: chatN > 1 ? `${toFaDigits(chatN)} پیغام جدید از کارشناس` : 'پیغام جدید از کارشناس',
      body: 'کارشناست در گفتگو برات پیغام فرستاده.',
      cta: 'باز کردن گفتگو',
      action: () => router.push('/chat'),
    })
  }
  const popN = (home.value?.popups || []).length
  const inboxN = Number(home.value?.unread_inbox || 0) - popN
  if (inboxN > 0) {
    list.push({
      id: `inbox-${inboxN}`,
      cls: 'read',
      title: inboxN > 1 ? `${toFaDigits(inboxN)} پیغام خوانده‌نشده از کلینیک` : 'یک پیغام خوانده‌نشده از کلینیک',
      body: 'پیغام‌های کلینیک را ببین.',
      cta: 'دیدن پیغام‌ها',
      action: () => router.push('/messages'),
    })
  }
  for (const pop of home.value?.popups || []) {
    const title = String(pop.title || '')
    const looksLikeOverCap = /سقف|عبور/.test(title)
    if (looksLikeOverCap && level.value !== 'over') continue
    list.push({
      id: `pop-${pop.id}`,
      cls: 'read',
      title: title || 'پیغام کلینیک',
      body: pop.body,
      cta: 'مشاهده پیغام‌ها',
      action: async () => {
        try {
          await clientApi.post(`/inbox/${pop.id}/read`)
        } catch {}
        router.push('/messages')
      },
    })
  }
  if (canLogSelectedDay.value) {
    for (const m of mealRows.value) {
      if (m.st === 'missed') {
        list.push({
          id: `miss-${day}-${m.id}`,
          cls: 'missed',
          title: `امروز هنوز ${m.name} رو ثبت نکردی`,
          body: 'موعدش تموم شد. اگه چیزی خوردی، همین حالا ثبتش کن تا حسابت درست بمونه.',
          cta: `ثبت ${m.name}`,
          action: () => openLogChoose(m.id),
        })
      }
    }
    for (const m of mealRows.value) {
      if (m.st === 'due') {
        list.push({
          id: `due-${day}-${m.id}`,
          cls: 'due',
          title: `الان وقت ${m.name} است`,
          body: 'یادت نره بعد از غذا ثبتش کنی؛ یه عکس از بشقابت کافیه.',
          cta: `ثبت ${m.name}`,
          action: () => openLogChoose(m.id),
        })
      }
    }
  }
  const art = home.value?.must_read_article
  if (art) {
    list.push({
      id: `art-${day}-${art.id}`,
      cls: 'read',
      title: 'امروز حتماً این رو بخون',
      body: `${art.title} (${toFaDigits(art.read_minutes || 3)} دقیقه)`,
      cta: 'خواندن مقاله',
      action: () => router.push(`/blog/${art.slug}`),
    })
  }
  if (care.value?.evaluation_due) {
    list.push({
      id: `eval-${care.value.evaluation_due.days_left}-${day}`,
      cls: 'due',
      title: 'وقت ارزیابی و جلسهٔ بعدی',
      body: `تا ${toFaDigits(care.value.evaluation_due.days_left)} روز آینده برای InBody، اندازه‌گیری و جلسهٔ بعدی به کلینیک بیا.`,
      cta: 'هماهنگی',
      action: () => router.push('/chat'),
    })
  }
  if (care.value?.checkin && !checkinDone.value) {
    list.push({
      id: `checkin-${day}`,
      cls: 'read',
      title: care.value.checkin.title || 'حالت چطوره؟',
      body: 'با یک لمس به ما بگو؛ اگر خوب نیستی مشاورت زود پیگیری می‌کند.',
      cta: 'جواب بده',
      action: () => {
        centerOpen.value = false
        checkinOpen.value = true
      },
    })
  }
  if (care.value?.day_report) {
    const r = care.value.day_report
    list.push({
      id: `report-${r.day}`,
      cls: r.tone === 'good' ? 'read' : 'due',
      title: r.day === todayIso.value ? 'گزارش امروز' : 'گزارش دیروز',
      body: r.text,
      cta: 'باشه',
      action: () => dismissNotice(`report-${r.day}`),
    })
  }
  return list.filter((n) => !dismissedNotices.value.includes(n.id))
})

// ---------- notification center (bell) + "new message" popup ----------
const centerOpen = ref(false)
const checkinOpen = ref(false)
const seenNotices = ref<string[]>([])
const alertedNotices = ref<string[]>([])
const newPopup = ref<Array<{ id: string; title: string; cls: string }>>([])
const storeKey = (k: string) => (auth.client?.id != null ? `heidari.client.${k}.${auth.client.id}` : null)
function readIds(k: string): string[] {
  const key = storeKey(k)
  try {
    const v = key ? JSON.parse(localStorage.getItem(key) || '[]') : []
    return Array.isArray(v) ? v.filter((x: unknown): x is string => typeof x === 'string').slice(-300) : []
  } catch {
    return []
  }
}
function writeIds(k: string, ids: string[]) {
  const key = storeKey(k)
  if (key) localStorage.setItem(key, JSON.stringify(ids.slice(-300)))
}
watch(
  () => auth.client?.id,
  () => {
    seenNotices.value = readIds('seenNotices')
    alertedNotices.value = readIds('alertedNotices')
  },
  { immediate: true },
)
const unseenNotices = computed(() => notices.value.filter((n) => !seenNotices.value.includes(n.id)))

/** counters like chat-3 also cover chat-1 and chat-2 (reading one message must not re-alert) */
function expandIds(id: string): string[] {
  const m = /^(chat|inbox)-(\d+)$/.exec(id)
  if (!m) return [id]
  return Array.from({ length: Number(m[2]) }, (_, i) => `${m[1]}-${i + 1}`)
}

// started on mount: `notices` reads blocks declared further down in this file
onMounted(() => watch(
  () => unseenNotices.value.map((n) => n.id).join('|'),
  () => {
    if (!home.value || !isTodaySelected.value) return
    const fresh = unseenNotices.value.filter((n) => !alertedNotices.value.includes(n.id))
    if (!fresh.length) return
    alertedNotices.value = Array.from(new Set([...alertedNotices.value, ...fresh.flatMap((n) => expandIds(n.id))]))
    writeIds('alertedNotices', alertedNotices.value)
    if (centerOpen.value) return
    newPopup.value = fresh.map((n) => ({ id: n.id, title: n.title, cls: n.cls }))
    playChime()
  },
  { immediate: true },
))

function openCenter() {
  newPopup.value = []
  centerOpen.value = true
  seenNotices.value = Array.from(new Set([...seenNotices.value, ...notices.value.flatMap((n) => expandIds(n.id))]))
  writeIds('seenNotices', seenNotices.value)
}

function runNotice(n: { id: string; action: () => void }) {
  if (n.id.startsWith('pop-')) dismissNotice(n.id)
  if (!n.id.startsWith('checkin-')) centerOpen.value = false
  n.action()
}

function dismissNotice(id: string) {
  const next = Array.from(new Set([...dismissedNotices.value, id]))
  dismissedNotices.value = next
  persistDismissedNotices(next)
  if (id.startsWith('pop-')) clientApi.post(`/inbox/${id.slice(4)}/read`, null, { headers: { 'X-Silent': '1' } }).catch(() => null)
}

/** "پاک کردن همه": every current notification goes away and doesn't come back */
async function clearAllNotices() {
  const ids = notices.value.map((n) => n.id)
  if (!ids.length) return
  const next = Array.from(new Set([...dismissedNotices.value, ...ids]))
  dismissedNotices.value = next
  persistDismissedNotices(next)
  await Promise.all(
    ids
      .filter((id) => id.startsWith('pop-'))
      .map((id) => clientApi.post(`/inbox/${id.slice(4)}/read`, null, { headers: { 'X-Silent': '1' } }).catch(() => null)),
  )
}

function openLogChoose(mealId?: number | null) {
  openMealId.value = null
  logChooseOpen.value = false
  if (!canLogSelectedDay.value) {
    gatePromptOpen.value = true
    return
  }
  gatePromptOpen.value = false
  logChooseMealId.value = mealId ?? mealRows.value.find((m: any) => m.st === 'due' || m.st === 'missed')?.id ?? mealRows.value[0]?.id ?? null
  logChooseOpen.value = true
}

function askDeleteLog(log: any, mealName: string) {
  confirmDelete.value = {
    logId: log.id,
    name: log.title || 'وعده',
    meal: mealName,
    kcal: Math.round(Number(log.total_kcal || 0)),
  }
}

async function doDeleteLog() {
  if (!confirmDelete.value) return
  deleting.value = true
  try {
    await clientApi.delete(`/food-logs/${confirmDelete.value.logId}`)
    toast.ok('ثبت غذا حذف شد.')
    confirmDelete.value = null
    await loadHome(selectedDay.value)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    deleting.value = false
  }
}

// ---------------- follow-up ("care") blocks ----------------
const care = computed<any>(() => home.value?.care || null)
const firstName = computed(() => auth.client?.first_name || String(auth.client?.full_name || '').split(' ')[0] || 'همراه')
const banner = computed(() => ({
  title: 'فرم بهتر، زندگی بهتر',
  subtitle: 'با برنامهٔ اختصاصی کلینیک حیدری، قدم‌به‌قدم به اندام سالم‌تر برس.',
  cta: 'آموزش‌ها و نکته‌ها',
  url: '/blog',
  ...(care.value?.banner || {}),
}))
const isTodaySelected = computed(() => !selectedDay.value || selectedDay.value === todayIso.value)

function fmtDelta(v: number, unit: string): string {
  const abs = toFaDigits(Math.abs(v))
  return `${v > 0 ? '+' : v < 0 ? '-' : ''}${abs} ${unit}`
}
const progressStats = computed(() => {
  const p = care.value?.progress || {}
  const rows = [
    { k: 'weight', label: 'وزن', unit: 'kg', d: p.weight?.delta, cur: p.weight?.current, empty: 'بعد از وزن‌کشی' },
    { k: 'waist', label: p.waist?.label || 'دور کمر', unit: 'cm', d: p.waist?.delta, cur: p.waist?.current, empty: 'بعد از اندازه‌گیری' },
    { k: 'pbf', label: 'درصد چربی', unit: '%', d: p.pbf?.delta, cur: p.pbf?.current, empty: 'بعد از InBody' },
  ]
  return rows.map((r) => {
    const delta = r.d === null || r.d === undefined ? null : Number(r.d)
    const cur = r.cur === null || r.cur === undefined ? null : Number(r.cur)
    // only one data point so far: show the starting value instead of an empty dash
    if (delta === null && cur !== null) {
      return { k: r.k, label: r.label, delta: 0, text: `${toFaDigits(cur)} ${r.unit}`, arrow: '', cls: '', empty: '', note: 'مبنای روز اول' }
    }
    return {
      k: r.k,
      label: r.label,
      delta,
      text: delta === null ? '' : fmtDelta(delta, r.unit),
      arrow: delta === null ? '' : delta < 0 ? '↓' : delta > 0 ? '↑' : '',
      cls: delta === null ? '' : delta < 0 ? 'down' : delta > 0 ? 'up' : '',
      empty: r.empty,
      note: '',
    }
  })
})

const sessionDateLabel = computed(() => {
  const s = care.value?.next_session
  if (!s) return ''
  const full = formatJalaliFull(s.date) // «سه‌شنبه ۲۵ آذر ۱۴۰۵»
  return full.replace(/\s[۰-۹]{4}$/, '')
})

/** calendar days until the next session → «۲۰ روز مانده» / «فردا» / «امروز» */
const sessionCountdown = computed(() => {
  const s = care.value?.next_session
  if (!s?.scheduled_at) return null
  const a = new Date(); a.setHours(0, 0, 0, 0)
  const b = new Date(s.scheduled_at); b.setHours(0, 0, 0, 0)
  const d = Math.round((b.getTime() - a.getTime()) / 86400000)
  if (d <= 0) return { n: '', t: 'امروز' }
  if (d === 1) return { n: '', t: 'فردا' }
  return { n: toFaDigits(d), t: 'روز مانده' }
})

// water
const waterGlasses = computed(() => Number(care.value?.water?.glasses || 0))
const waterTarget = computed(() => Math.max(1, Number(care.value?.water?.target || 8)))
const waterFull = computed(() => waterGlasses.value >= waterTarget.value)
const liters = (glasses: number) => toFaDigits(Math.round(glasses * 0.25 * 100) / 100)
const waterLiters = computed(() => liters(waterGlasses.value))
const waterTargetLiters = computed(() => liters(waterTarget.value))
let waterBusy = false
async function addWater(delta: number) {
  if (!care.value?.water || waterBusy) return
  const before = care.value.water.glasses
  care.value.water.glasses = Math.max(0, before + delta)
  waterBusy = true
  try {
    const { data } = await clientApi.post('/care/water', { delta, day: selectedDay.value || undefined })
    care.value.water.glasses = data.glasses
    care.value.water.target = data.target
    if (delta > 0 && data.glasses === data.target) toast.ok('آفرین! آب امروزت کامل شد 💧')
  } catch (err) {
    care.value.water.glasses = before
    toast.error(extractErrorMessage(err))
  } finally {
    waterBusy = false
  }
}

// walk
const walkTitle = computed(() => {
  const w = care.value?.walk
  if (!w) return ''
  if (w.walked === true) return 'آفرین! امروز پیاده‌روی کردی'
  if (w.walked === false) return 'امروز پیاده‌روی نکردی'
  return w.ask ? 'امروز پیاده‌روی کردی؟' : 'امروز پیاده‌روی یادت نره'
})
async function setWalk(walked: boolean) {
  if (!care.value?.walk) return
  const before = care.value.walk.walked
  care.value.walk.walked = walked
  try {
    await clientApi.post('/care/walk', { walked, day: selectedDay.value || undefined })
    toast.ok(walked ? 'ثبت شد؛ عالیه! 🚶‍♀️' : 'ثبت شد؛ فردا جبرانش کن.')
  } catch (err) {
    care.value.walk.walked = before
    toast.error(extractErrorMessage(err))
  }
}

// check-in
const checkinPick = ref<'good' | 'ok' | 'bad' | null>(null)
const checkinNote = ref('')
const checkinSending = ref(false)
const checkinDone = ref(false)
function pickCheckin(v: 'good' | 'ok' | 'bad') {
  checkinPick.value = v
}
async function sendCheckin() {
  if (!care.value?.checkin || !checkinPick.value) return
  checkinSending.value = true
  try {
    await clientApi.post(`/care/checkins/${care.value.checkin.id}`, { response: checkinPick.value, note: checkinNote.value.trim() || null })
    checkinDone.value = true
    checkinOpen.value = false
    toast.ok(checkinPick.value === 'good' ? 'خیلی خوشحالیم! همین‌طور ادامه بده 🌿' : 'ممنون که گفتی؛ مشاورت به‌زودی پیام می‌دهد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    checkinSending.value = false
  }
}

// nutrition rings: calories (outer), protein, carbs, fat, vegetables (inner)
const nutriDefs = computed(() => [
  { key: 'kcal', name: 'کالری', unit: 'کالری', color: '#0f4a37', eaten: consumed.value, goal: cap.value },
  { key: 'protein_g', name: 'پروتئین', unit: 'گرم', color: '#2a8a66', eaten: Number(summary.value.protein_g || 0), goal: Number(program.value.protein_g || 0) },
  { key: 'carbs_g', name: 'کربوهیدرات', unit: 'گرم', color: '#d4a24c', eaten: Number(summary.value.carbs_g || 0), goal: Number(program.value.carbs_g || 0) },
  { key: 'fat_g', name: 'چربی', unit: 'گرم', color: '#c46d55', eaten: Number(summary.value.fat_g || 0), goal: Number(program.value.fat_g || 0) },
  { key: 'veg', name: 'سبزیجات', unit: 'گرم', color: '#86b85a', eaten: Number(care.value?.veg?.eaten_g || 0), goal: Number(care.value?.veg?.target_g || 300) },
])
const kcalPct = computed(() => (cap.value > 0 ? Math.min(100, Math.round((consumed.value / cap.value) * 100)) : 0))
const kcalPctRaw = computed(() => (cap.value > 0 ? Math.round((consumed.value / cap.value) * 100) : 0))
/** calorie gauge: half circle, fills from the right (RTL), ticks every 10% */
const G = { cx: 130, cy: 132, r: 104 }
const gaugeTicks = Array.from({ length: 21 }, (_, i) => {
  const a = (i / 20) * Math.PI
  const major = i % 5 === 0
  const r1 = G.r + 13, r2 = G.r + (major ? 22 : 17)
  return { i, major, x1: G.cx + r1 * Math.cos(a), y1: G.cy - r1 * Math.sin(a), x2: G.cx + r2 * Math.cos(a), y2: G.cy - r2 * Math.sin(a) }
})
const gaugeDot = computed(() => {
  const a = (Math.min(100, kcalPct.value) / 100) * Math.PI
  return { x: G.cx + G.r * Math.cos(a), y: G.cy - G.r * Math.sin(a) }
})
const nutriRows = computed(() =>
  nutriDefs.value.map((n) => {
    const eaten = Math.round(n.eaten)
    const goal = Math.round(n.goal)
    const left = goal - eaten
    const over = goal > 0 && eaten > goal * 1.05
    const done = goal > 0 && !over && eaten >= goal * 0.95
    // vegetables: more is fine
    const vegOver = n.key === 'veg' && eaten >= goal
    return {
      key: n.key,
      name: n.name,
      unit: n.unit,
      color: over && n.key !== 'veg' ? '#c8412f' : n.color,
      eaten: formatNumber(eaten),
      goal: formatNumber(goal),
      state: vegOver || done ? 'done' : over ? 'over' : 'left',
      leftText: vegOver || done ? 'کامل ✓' : over ? `${formatNumber(eaten - goal)} زیادی` : `${formatNumber(left)} مانده`,
      pct: goal > 0 ? Math.min(100, Math.round((eaten / goal) * 100)) : 0,
      pctRaw: goal > 0 ? Math.round((eaten / goal) * 100) : 0,
    }
  }),
)

onMounted(() => {
  const hash = window.location.hash
  if (hash === '#water' || hash === '#walk') {
    setTimeout(() => document.querySelector(hash)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 700)
  }
})
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen" data-testid="client-home">
      <div aria-hidden="true" class="bg-rings">
        <div class="ring-top" />
        <div class="ring-glow" />
      </div>

      <!-- floating in-page notice card -->
      <!-- header: greeting + logo + bell (layout from the clinic's design) -->
      <header class="hdr up">
        <div class="user-box">
          <router-link to="/profile" class="avatar-link" aria-label="پروفایل من"><ClientAvatar class="avatar" :name="auth.client?.full_name" :src="auth.client?.avatar_url" :size="44" /></router-link>
          <div class="user-txt">
            <h1>سلام {{ firstName }} عزیز!</h1>
            <span>با هم، نسخهٔ سالم‌تر و سبک‌تر خودت را می‌سازیم.</span>
          </div>
        </div>
        <div class="hdr-acts">
          <router-link to="/blog" aria-label="مقاله‌ها و آموزش">
            <img :src="logoHd" alt="لوگوی Heidari Diet" class="hdr-logo" />
          </router-link>
          <button type="button" class="icon-btn bell-btn" :class="{ ring: unseenNotices.length > 0 }" :aria-label="`اعلان‌ها${unseenNotices.length ? ` — ${unseenNotices.length} جدید` : ''}`" data-testid="home-bell" @click="openCenter">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" />
              <path d="M10 20a2 2 0 0 0 4 0" />
            </svg>
            <span v-if="unseenNotices.length" aria-hidden="true" class="bell-count">{{ toFaDigits(unseenNotices.length) }}</span>
          </button>
        </div>
      </header>

      <!-- invitation to turn on real phone notifications (hidden once on / dismissed) -->
      <PushCard variant="home" />
      <WelcomeGuide />

      <!-- hero banner with her photo -->
      <section class="hero up" aria-label="کلینیک حیدری" style="animation-delay: 0.03s" data-testid="home-hero">
        <div class="hero-txt">
          <h2>{{ banner.title }}</h2>
          <p>{{ banner.subtitle }}</p>
          <router-link :to="banner.url || '/blog'" class="hero-cta">
            <span class="hc-arrow" aria-hidden="true">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
            </span>
            {{ banner.cta }}
          </router-link>
        </div>
        <img src="/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg" alt="" class="hero-img" loading="lazy" />
        <span class="hero-tag" aria-hidden="true">SLIMMER<br />HEALTHIER<br />HAPPIER<br />YOU</span>
      </section>

      <!-- week strip -->
      <section class="up wk" aria-label="انتخاب روز" style="animation-delay: 0.16s" data-testid="home-week">
        <div class="wk-hdr">
          <router-link to="/calendar" class="wk-title" aria-label="باز کردن تقویم ماه">
            <span class="wk-cal" aria-hidden="true">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="3" /><path d="M8 3v4M16 3v4M3.5 10h17" /></svg>
            </span>
            <span class="wk-tt">
              <b>{{ selectedMonthLabel }}</b>
              <small>روی هر روز بزن تا گزارشش را ببینی</small>
            </span>
          </router-link>
          <button v-if="!isTodaySelected" type="button" class="wk-today" @click="goToToday">امروز</button>
          <div class="wk-nav">
            <button type="button" aria-label="هفتهٔ قبل" @click="shiftDay(-7)">
              <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
            </button>
            <button type="button" aria-label="هفتهٔ بعد" @click="shiftDay(7)">
              <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6" /></svg>
            </button>
          </div>
        </div>
        <div class="wk-days" role="tablist">
          <button
            v-for="d in weekStrip"
            :key="d.iso"
            type="button"
            role="tab"
            :aria-selected="d.cls.includes(' on')"
            :class="d.cls"
            @click="loadHome(d.iso)"
          >
            <span class="d1">{{ d.short === 'امروز' ? 'امروز' : d.short }}</span>
            <span class="d2">{{ d.num }}</span>
            <span aria-hidden="true" class="d-dot" :style="{ background: d.dot }" />
          </button>
        </div>
        <div class="wk-key" aria-hidden="true">
          <span><i style="background: #1b6e52" />در حد برنامه</span>
          <span><i style="background: #d9a62b" />نزدیک سقف / ناقص</span>
          <span><i style="background: #c8412f" />بیش از سقف</span>
        </div>
      </section>

      <!-- today's nutrition: calories bar + one bar per nutrient -->
      <section class="glass up nutri" aria-labelledby="nutri-title" style="animation-delay: 0.18s" data-testid="home-nutrition">
        <div class="nutri-hdr">
          <h2 id="nutri-title">{{ isTodaySelected ? 'تغذیهٔ امروز' : `تغذیهٔ ${dateLabel}` }}</h2>
          <span>{{ toFaDigits(loggedMealsCount) }} از {{ toFaDigits(mealRows.length) }} وعده ثبت شده</span>
        </div>
        <!-- calories: half-circle gauge -->
        <div class="kc" :class="level">
          <svg class="kc-gauge" viewBox="0 0 260 150" role="img" :aria-label="`${formatNumber(consumed)} از ${formatNumber(cap)} کالری خورده شده`">
            <defs>
              <linearGradient id="kcg" gradientUnits="userSpaceOnUse" x1="234" y1="0" x2="26" y2="0">
                <stop offset="0" stop-color="#f6dfa4" />
                <stop offset="0.6" stop-color="#d9b46a" />
                <stop offset="1" stop-color="#c08a3e" />
              </linearGradient>
              <filter id="kcglow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="3" /></filter>
            </defs>
            <line v-for="t in gaugeTicks" :key="t.i" :x1="t.x1" :y1="t.y1" :x2="t.x2" :y2="t.y2" class="kc-tick" :class="{ major: t.major, lit: t.i * 5 <= kcalPct && consumed > 0 }" />
            <path d="M 234 132 A 104 104 0 0 0 26 132" class="kc-track" pathLength="100" />
            <path v-if="kcalPct > 0" d="M 234 132 A 104 104 0 0 0 26 132" class="kc-arc" pathLength="100" :stroke-dasharray="`${kcalPct} 100`" />
            <circle v-if="consumed > 0" :cx="gaugeDot.x" :cy="gaugeDot.y" r="9" class="kc-dot-glow" filter="url(#kcglow)" />
            <circle v-if="consumed > 0" :cx="gaugeDot.x" :cy="gaugeDot.y" r="6" class="kc-dot" />
            <text x="130" y="100" text-anchor="middle" class="kc-num">{{ formatNumber(level === 'over' ? diff : Math.max(0, cap - consumed)) }}</text>
            <text x="130" y="124" text-anchor="middle" class="kc-lbl">{{ level === 'over' ? 'کالری بیشتر از سقف' : 'کالری مانده' }}</text>
          </svg>
          <div class="kc-stats">
            <div><b>{{ formatNumber(consumed) }}</b><span>خوردی</span></div>
            <div class="kc-pct"><b>{{ toFaDigits(kcalPctRaw) }}٪</b><span>از سقف</span></div>
            <div><b>{{ formatNumber(cap) }}</b><span>سقف روزانه</span></div>
          </div>
        </div>
        <!-- macros: each box with a small ring -->
        <ul class="mx-list">
          <li v-for="n in nutriRows.filter((r) => r.key !== 'kcal')" :key="n.key" :class="n.state">
            <div class="mx-txt">
              <span class="mx-name">{{ n.name }}</span>
              <span class="mx-val"><b>{{ n.eaten }}</b> از {{ n.goal }} {{ n.unit }}</span>
              <span class="mx-left">{{ n.leftText }}</span>
            </div>
            <svg class="mx-ring" viewBox="0 0 48 48" aria-hidden="true">
              <circle cx="24" cy="24" r="19" class="mx-track" />
              <circle v-if="n.pct > 0" cx="24" cy="24" r="19" class="mx-arc" pathLength="100" :stroke="n.color" :stroke-dasharray="`${n.pct} 100`" transform="rotate(-90 24 24)" />
              <text x="24" y="28" text-anchor="middle" class="mx-pct">{{ toFaDigits(n.pctRaw) }}٪</text>
            </svg>
          </li>
        </ul>
        <div v-if="level !== 'ok'" role="alert" class="alert" :class="level">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex: 0 0 auto">
            <path d="M12 9v4M12 17h.01" />
            <path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
          </svg>
          <span>
            {{
              level === 'over'
                ? `امروز ${formatNumber(diff)} کالری از سقف ${formatNumber(cap)} رد شدی. بقیهٔ روز سبک بخور و آب بنوش.`
                : `نزدیک سقف امروزی؛ فقط ${formatNumber(diff)} کالری دیگر جا داری.`
            }}
          </span>
        </div>
      </section>

      <!-- meals -->
      <section aria-labelledby="meals-title" class="meals-sec">
        <div class="up meals-hdr" style="animation-delay: 0.24s">
          <h2 id="meals-title">وعده‌های امروز</h2>
          <span>{{ toFaDigits(loggedMealsCount) }} از {{ toFaDigits(mealRows.length) }} ثبت شده</span>
        </div>

        <button
          v-for="m in mealRows"
          :key="m.id"
          type="button"
          :class="m.rowCls"
          aria-haspopup="dialog"
          @click="openMealId = m.id"
        >
          <span :class="m.icoCls" aria-hidden="true">
            <svg v-if="m.st === 'logged'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 12.5l4.5 4.5L19 7.5" />
            </svg>
            <svg v-else-if="m.st === 'missed'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round">
              <path d="M12 7v6M12 17h.01" />
            </svg>
            <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="8" />
              <path d="M12 8v4l2.5 2" />
            </svg>
          </span>

          <span class="m-mid">
            <span class="m-top">
              <span class="meal-name">{{ m.name }}</span>
              <span v-if="m.windowLabel" class="meal-time">{{ m.windowLabel }}</span>
            </span>
            <span class="meal-sub" :style="{ color: m.subColor }">{{ m.statusText }}</span>
          </span>

          <span v-if="m.kcalNum > 0" class="m-kcal">
            {{ formatNumber(m.kcalNum) }} <span>کالری</span>
          </span>

          <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#7d8a83" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="flex: 0 0 auto">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </button>
      </section>

      <!-- today's small habits -->
      <section v-if="care?.water?.enabled" id="water" class="water up" :class="{ full: waterFull }" aria-label="آب امروز" data-testid="home-water" style="animation-delay: 0.14s">
        <span class="w-drop" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.5S5 10.2 5 14.6A7 7 0 0 0 19 14.6C19 10.2 12 2.5 12 2.5z" /></svg>
        </span>
        <span class="w-main">
          <b>{{ waterFull ? 'آفرین! آب امروزت کامل شد 💚' : 'یادت نره امروز آب کافی بنوشی!' }}</b>
          <span class="w-dots" aria-hidden="true"><i v-for="n in waterTarget" :key="n" :class="{ on: n <= waterGlasses }" /></span>
        </span>
        <span class="w-amt"><b>{{ waterLiters }}</b>/{{ waterTargetLiters }} لیتر</span>
        <button v-if="waterGlasses > 0" type="button" class="w-btn minus" aria-label="یک لیوان کم کن" @click="addWater(-1)">−</button>
        <button type="button" class="w-btn" aria-label="یک لیوان آب نوشیدم" data-testid="water-plus" @click="addWater(1)">+</button>
      </section>

      
      <section v-if="care?.walk?.enabled" id="walk" class="walk glass up" aria-labelledby="walk-title" data-testid="home-walk">
        <span class="wk-ic" aria-hidden="true">🚶‍♀️</span>
        <div class="wk-t">
          <h2 id="walk-title">{{ walkTitle }}</h2>
          <span>هدف: دست‌کم {{ toFaDigits(care.walk.minutes) }} دقیقه پیاده‌روی</span>
        </div>
        <div class="wk-btns">
          <button type="button" :class="{ on: care.walk.walked === true }" data-testid="walk-yes" @click="setWalk(true)">✓ کردم</button>
          <button type="button" :class="{ on: care.walk.walked === false, no: true }" @click="setWalk(false)">نکردم</button>
        </div>
      </section>

      <!-- everything else: one tap away -->
      <section class="more up" aria-labelledby="more-title">
        <h2 id="more-title">دسترسی‌ها</h2>
        <div class="more-grid">
          <router-link to="/progress" class="mg" data-testid="quick-progress">
            <span class="mg-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="4" width="17" height="16" rx="4" /><path d="M8.5 9.5a4.6 4.6 0 0 1 7 0" /><path d="M12 9.5l1.3-1.6" /></svg></span>
            <b>وزن و اندازه‌ها</b>
            <small dir="auto">{{ progressStats[0]?.delta ? progressStats[0].text : 'InBody و بدن من' }}</small>
          </router-link>
          <router-link to="/sessions" class="mg" data-testid="quick-sessions">
            <span class="mg-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="3" /><path d="M8 3v4M16 3v4M3.5 10h17" /></svg></span>
            <b>جلسات</b>
            <small>{{ care?.next_session ? `جلسهٔ بعد: ${sessionCountdown?.n ? sessionCountdown.n + ' ' : ''}${sessionCountdown?.t || ''}` : 'درخواست جلسه' }}</small>
          </router-link>
          <router-link to="/progress?tab=body" class="mg">
            <span class="mg-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="5" r="2.2" /><path d="M8 21l1-7-2-4h10l-2 4 1 7" /></svg></span>
            <b>قبل و بعد</b>
            <small>پیشرفت بدنت</small>
          </router-link>
          <router-link to="/blog" class="mg">
            <span class="mg-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6.5C10 5 7 4.5 3.5 5v13.5C7 18 10 18.5 12 20c2-1.5 5-2 8.5-1.5V5C17 4.5 14 5 12 6.5z" /><path d="M12 6.5V20" /></svg></span>
            <b>آموزش‌ها</b>
            <small>مقاله و ویدئو</small>
          </router-link>
          <router-link to="/chat" class="mg">
            <span class="mg-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" /></svg></span>
            <b>گفتگو</b>
            <small>با کارشناس</small>
          </router-link>
          <router-link to="/messages" class="mg">
            <span class="mg-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16v12H4z" /><path d="m4 7 8 6 8-6" /></svg></span>
            <b>پیغام‌ها</b>
            <small>از کلینیک</small>
          </router-link>
        </div>
      </section>

      <!-- meal detail sheet -->
      <div v-if="activeSheetMeal" class="modal-root">
        <button type="button" class="scrim" aria-label="بستن" @click="openMealId = null" />
        <section role="dialog" aria-modal="true" aria-labelledby="sheet-title" class="sheet">
          <span aria-hidden="true" class="handle" />
          <div class="sheet-hdr">
            <div class="sheet-hdr-txt">
              <h2 id="sheet-title">{{ activeSheetMeal.name }}</h2>
              <span :style="{ color: activeSheetMeal.subColor }">
                {{ activeSheetMeal.windowLabel ? `ساعت ${activeSheetMeal.windowLabel} · ` : '' }}{{ activeSheetMeal.statusText }}
              </span>
            </div>
            <button type="button" class="icon-btn" aria-label="بستن" @click="openMealId = null">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                <path d="M6 6l12 12M18 6 6 18" />
              </svg>
            </button>
          </div>

          <div v-if="!activeSheetMeal.logs?.length" class="empty-meal">
            هنوز غذایی برای این وعده ثبت نشده.
          </div>

          <ul v-else class="foods-ul">
            <li v-for="log in activeSheetMeal.logs" :key="log.id" class="food">
              <span aria-hidden="true" class="food-dot" />
              <span class="food-mid">
                <span class="food-name">{{ log.title }}</span>
                <span class="food-sub">{{ formatNumber(log.total_kcal) }} کالری</span>
              </span>
              <button type="button" class="del" :aria-label="`حذف ${log.title}`" @click="askDeleteLog(log, activeSheetMeal.name)">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
                </svg>
              </button>
            </li>
          </ul>

          <div v-if="activeSheetMeal.kcalNum > 0" class="sheet-sum">
            <span>جمع این وعده</span>
            <strong>{{ formatNumber(activeSheetMeal.kcalNum) }} <span>کالری</span></strong>
          </div>

          <button v-if="canLogSelectedDay" type="button" class="sheet-add" data-testid="home-add-food" @click="openLogChoose(activeSheetMeal.id)">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round">
              <path d="M12 5v14M5 12h14" />
            </svg>
            افزودن غذا به {{ activeSheetMeal.name }}
          </button>
          <LogDayGatePanel v-else :gate="logGate" @go-today="goToToday" />
        </section>
      </div>

      <!-- blocked-day prompt from FAB / tab -->
      <div v-if="gatePromptOpen" class="modal-root">
        <button type="button" class="scrim" aria-label="بستن" @click="gatePromptOpen = false" />
        <section role="dialog" aria-modal="true" class="sheet gate-sheet">
          <span aria-hidden="true" class="handle" />
          <LogDayGatePanel
            :gate="logGate"
            @go-today="gatePromptOpen = false; goToToday()"
          />
        </section>
      </div>

      <!-- delete confirmation -->
      <div v-if="confirmDelete" class="modal-root modal-center">
        <button type="button" class="scrim" aria-label="انصراف" @click="confirmDelete = null" />
        <section role="alertdialog" aria-modal="true" class="confirm">
          <span aria-hidden="true" class="cf-ico">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
            </svg>
          </span>
          <h2>«{{ confirmDelete.name }}» از {{ confirmDelete.meal }} حذف شود؟</h2>
          <p>{{ formatNumber(confirmDelete.kcal) }} کالری از حساب امروز کم می‌شود و این کار برنمی‌گردد.</p>
          <div class="cf-acts">
            <button type="button" class="cf-del" :disabled="deleting" @click="doDeleteLog">بله، حذف کن</button>
            <button type="button" class="cf-cancel" @click="confirmDelete = null">انصراف</button>
          </div>
        </section>
      </div>

      <!-- notification center -->
      <Transition name="nc">
        <div v-if="centerOpen" class="nc-root" data-testid="notif-center">
          <button type="button" class="nc-scrim" aria-label="بستن" @click="centerOpen = false" />
          <section class="nc-sheet" role="dialog" aria-modal="true" aria-labelledby="nc-title">
            <span class="nc-handle" aria-hidden="true" />
            <div class="nc-hdr">
              <h2 id="nc-title">اعلان‌ها</h2>
              <button v-if="notices.length" type="button" class="nc-clear" @click="clearAllNotices">پاک کردن همه</button>
              <button type="button" class="nc-x" aria-label="بستن" @click="centerOpen = false">
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
              </button>
            </div>
            <ul v-if="notices.length" class="nc-list">
              <li v-for="n in notices" :key="n.id" class="nc-item" :class="n.cls">
                <span class="nc-ic" aria-hidden="true">
                  <svg v-if="n.cls === 'chat'" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" /></svg>
                  <svg v-else-if="n.cls === 'read'" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16v12H4z" /><path d="m4 7 8 6 8-6" /></svg>
                  <svg v-else width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="7.5" /><path d="M12 9.5V13l2.5 2M9 3h6" /></svg>
                </span>
                <div class="nc-t">
                  <b>{{ n.title }}</b>
                  <span>{{ n.body }}</span>
                  <button type="button" class="nc-cta" @click="runNotice(n)">{{ n.cta }}</button>
                </div>
                <button type="button" class="nc-del" aria-label="حذف این اعلان" @click="dismissNotice(n.id)">
                  <svg aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
                </button>
              </li>
            </ul>
            <div v-else class="nc-empty">
              <span aria-hidden="true">🌿</span>
              <b>اعلان تازه‌ای نداری</b>
              <small>هر پیغام یا یادآوری جدید اینجا می‌آید.</small>
            </div>
            <router-link to="/messages" class="nc-all" @click="centerOpen = false">همهٔ پیغام‌های کلینیک</router-link>
          </section>
        </div>
      </Transition>

      <!-- "you have a new message" popup -->
      <Transition name="np">
        <div v-if="newPopup.length" class="np-root" role="alertdialog" aria-modal="true" aria-labelledby="np-title" data-testid="new-popup">
          <button type="button" class="nc-scrim" aria-label="بعداً" @click="newPopup = []" />
          <section class="np-card">
            <span class="np-bell" aria-hidden="true">
              <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" /><path d="M10 20a2 2 0 0 0 4 0" /></svg>
              <i>{{ toFaDigits(newPopup.length) }}</i>
            </span>
            <h2 id="np-title">{{ newPopup.length > 1 ? `${toFaDigits(newPopup.length)} اعلان جدید داری` : 'پیغام جدید داری' }}</h2>
            <ul class="np-list">
              <li v-for="n in newPopup.slice(0, 3)" :key="n.id" :class="n.cls">{{ n.title }}</li>
            </ul>
            <button type="button" class="np-go" data-testid="new-popup-open" @click="openCenter">دیدن اعلان‌ها</button>
            <button type="button" class="np-later" @click="newPopup = []">بعداً</button>
          </section>
        </div>
      </Transition>

      <!-- "how are you?" (from the notification center) -->
      <Transition name="nc">
        <div v-if="checkinOpen && care?.checkin && !checkinDone" class="nc-root">
          <button type="button" class="nc-scrim" aria-label="بستن" @click="checkinOpen = false" />
          <section class="nc-sheet checkin" role="dialog" aria-modal="true" aria-labelledby="ci-title" data-testid="home-checkin">
            <span class="nc-handle" aria-hidden="true" />
            <h2 id="ci-title">{{ care.checkin.title || 'حالت چطوره؟' }}</h2>
            <p>با یک لمس به ما بگو؛ اگر خوب نیستی مشاورت زود پیگیری می‌کند.</p>
            <div class="ci-opts">
              <button type="button" :class="{ on: checkinPick === 'good' }" @click="pickCheckin('good')"><span>😊</span>خوبم</button>
              <button type="button" :class="{ on: checkinPick === 'ok' }" @click="pickCheckin('ok')"><span>😐</span>معمولی</button>
              <button type="button" :class="{ on: checkinPick === 'bad' }" @click="pickCheckin('bad')"><span>😔</span>خوب نیستم</button>
            </div>
            <textarea v-if="checkinPick && checkinPick !== 'good'" v-model="checkinNote" rows="2" placeholder="اگر دوست داری بنویس چه حسی داری یا چه مشکلی هست…" />
            <button v-if="checkinPick" type="button" class="ci-send" :disabled="checkinSending" @click="sendCheckin">{{ checkinSending ? 'در حال ارسال…' : 'ارسال' }}</button>
          </section>
        </div>
      </Transition>

      <!-- LogChoose Bottom Sheet overlay -->
      <LogChooseSheet
        :open="logChooseOpen"
        :meals="mealRows.map((m: any) => ({ id: m.id, name: m.name }))"
        :selected-meal-id="logChooseMealId"
        :remaining-kcal="Math.max(0, cap - consumed)"
        :day="selectedDay"
        @close="logChooseOpen = false"
      />

      <ClientTabBar :unread-chat="home?.unread_chat || 0" :use-sheet-emit="true" @open-log="openLogChoose()" />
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
  overflow-x: hidden;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  padding: 18px 16px 104px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.bg-rings {
  position: absolute;
  inset: 0;
  pointer-events: none;
  overflow: hidden;
}
.ring-top {
  position: absolute;
  top: -120px;
  left: 50%;
  width: 520px;
  height: 520px;
  margin-left: -260px;
  border-radius: 50%;
  border: 1px solid rgb(13 42 33 / 0.05);
}
.ring-glow {
  position: absolute;
  bottom: -280px;
  left: 50%;
  width: 620px;
  height: 520px;
  margin-left: -310px;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(27 110 82 / 0.14), rgb(27 110 82 / 0));
}
.glass {
  position: relative;
  z-index: 1;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.8), rgb(255 255 255 / 0.52));
  backdrop-filter: blur(26px) saturate(160%);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04);
}
.glass::before {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  padding: 1px;
  background: linear-gradient(160deg, rgb(255 255 255 / 1), rgb(255 255 255 / 0.3) 40%, rgb(255 255 255 / 0.2) 70%, rgb(176 138 69 / 0.4));
  -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
  -webkit-mask-composite: xor;
  mask-composite: exclude;
  pointer-events: none;
}
.hdr {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 4px;
}
.user-box {
  display: flex;
  align-items: center;
  gap: 10px;
}
.avatar-link {
  display: inline-flex;
  border-radius: 50%;
}
.avatar {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-size: 17px;
  font-weight: 800;
  color: #ffffff;
  background: linear-gradient(160deg, #1b6e52, #0f4a37);
  box-shadow: 0 0 0 2px #ffffff, 0 0 0 3.5px rgb(201 162 90 / 0.7);
}
.user-txt {
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.user-txt h1 {
  margin: 0;
  font-size: 17px;
  font-weight: 900;
  letter-spacing: -0.01em;
}
.user-txt span {
  font-size: 11px;
  font-weight: 600;
  color: #5d6a63;
}
.hdr-acts {
  display: flex;
  gap: 8px;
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
  background: rgb(255 255 255 / 0.65);
  position: relative;
  text-decoration: none;
}
.icon-btn:hover {
  background: #ffffff;
}
.bell-dot {
  position: absolute;
  top: 11px;
  left: 12px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #c9a25a;
  border: 2px solid #ffffff;
  animation: ring 1.8s ease-out infinite;
}
.hdr-logo {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  object-fit: contain;
  background: #ffffff;
  display: block;
  box-shadow: 0 6px 16px rgb(13 42 33 / 0.2);
}
.stats-strip {
  margin: 0;
  border-radius: 20px;
  padding: 9px 4px;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
}
.stat {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1px;
  position: relative;
}
.stat + .stat::before {
  content: '';
  position: absolute;
  right: 0;
  top: 15%;
  bottom: 15%;
  width: 1px;
  background: rgb(13 42 33 / 0.08);
}
.stat dt {
  font-size: 9.5px;
  font-weight: 600;
  color: #5d6a63;
}
.stat dd {
  margin: 0;
  font-size: 14px;
  font-weight: 900;
  color: #0d2a21;
  display: inline-flex;
  align-items: baseline;
  gap: 2px;
}
.stat dd span {
  font-size: 9px;
  font-weight: 600;
  color: #5d6a63;
}
.wk { padding: 12px 12px 10px; border-radius: 22px; background: rgb(255 255 255 / 0.78); border: 1px solid rgb(255 255 255 / 0.9); box-shadow: 0 12px 28px -22px rgb(13 42 33 / 0.5); }
.wk-hdr { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
.wk-title { flex: 1; min-width: 0; display: flex; align-items: center; gap: 9px; text-decoration: none; color: #0d2a21; }
.wk-cal { width: 34px; height: 34px; flex: 0 0 auto; border-radius: 11px; display: grid; place-items: center; color: #1b6e52; background: rgb(27 110 82 / 0.1); }
.wk-tt { display: flex; flex-direction: column; min-width: 0; }
.wk-tt b { font-size: 14px; font-weight: 900; }
.wk-tt small { font-size: 10.5px; color: #7a867f; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wk-today { border: 0; padding: 6px 11px; border-radius: 999px; background: #0f4a37; color: #fff; font: inherit; font-size: 11.5px; font-weight: 800; cursor: pointer; }
.wk-nav { display: flex; gap: 4px; }
.wk-nav button { width: 30px; height: 30px; border: 0; border-radius: 10px; display: grid; place-items: center; color: #3d4b44; background: rgb(13 42 33 / 0.05); cursor: pointer; }
.wk-key { display: flex; justify-content: center; gap: 12px; margin-top: 8px; padding-top: 8px; border-top: 1px dashed rgb(13 42 33 / 0.08); font-size: 10px; color: #7a867f; }
.wk-key span { display: inline-flex; align-items: center; gap: 4px; }
.wk-key i { width: 6px; height: 6px; border-radius: 50%; }
.wk-days { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
.day { position: relative; display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 7px 0 6px; border: 0; border-radius: 14px; background: transparent; font: inherit; color: #0d2a21; cursor: pointer; transition: background 0.15s; }
.day:hover { background: rgb(13 42 33 / 0.04); }
.day .d1 { font-size: 10.5px; font-weight: 700; color: #8a968f; }
.day .d2 { font-size: 16px; font-weight: 900; line-height: 1.3; }
.d-dot { width: 5px; height: 5px; border-radius: 50%; }
.day.today .d1 { color: #1b6e52; font-weight: 900; }
.day.today:not(.on) .d2 { color: #1b6e52; }
.day.on { background: #0f4a37; color: #fff; box-shadow: 0 8px 18px -10px rgb(15 74 55 / 0.9); }
.day.on .d1 { color: rgb(255 255 255 / 0.75); }
.day.on .d-dot { background: #f0cf86 !important; }
.day.on.over { background: #a4321f; }
.day.on.near { background: #9c6e0e; }
.summary-card {
  border-radius: 28px;
  padding: 18px 16px 16px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.gauge-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 0 4px;
}
.kcal-info {
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.kcal-num {
  font-size: 34px;
  font-weight: 900;
  line-height: 1.15;
  letter-spacing: -0.02em;
}
.kcal-lbl {
  font-size: 12px;
  font-weight: 700;
}
.kcal-rem {
  font-size: 11px;
  font-weight: 600;
}
.kcal-rem b {
  font-weight: 900;
}
.alert {
  display: flex;
  align-items: center;
  gap: 10px;
  border-radius: 14px;
  padding: 9px 12px;
  font-size: 12px;
  font-weight: 800;
  line-height: 1.6;
}
.alert.near {
  color: #7a5410;
  background: rgb(217 166 43 / 0.16);
  border: 1px solid rgb(217 166 43 / 0.35);
}
.alert.over {
  color: #ffffff;
  background: linear-gradient(180deg, #d4513d, #b8382a);
  box-shadow: 0 10px 24px -10px rgb(200 65 47 / 0.8);
  animation: alarm 1.4s ease-in-out infinite;
}
.hairline {
  height: 1px;
  background: linear-gradient(90deg, rgb(13 42 33 / 0), rgb(13 42 33 / 0.1), rgb(13 42 33 / 0));
}
.macro-grid {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
}
.macro {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  padding: 0 6px;
  position: relative;
}
.macro + .macro::before {
  content: '';
  position: absolute;
  right: 0;
  top: 10%;
  bottom: 10%;
  width: 1px;
  background: linear-gradient(180deg, rgb(13 42 33 / 0), rgb(13 42 33 / 0.1), rgb(13 42 33 / 0));
}
.m-name {
  font-size: 10px;
  font-weight: 600;
  color: #4f5d56;
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.m-name::before {
  content: '';
  width: 6px;
  height: 6px;
  border-radius: 2px;
  background: var(--c);
  flex: 0 0 auto;
}
.m-val {
  font-size: 16px;
  font-weight: 900;
  line-height: 1.3;
  color: #0d2a21;
  display: inline-flex;
  align-items: baseline;
  gap: 3px;
}
.m-unit {
  font-size: 9px;
  font-weight: 600;
  color: #4f5d56;
}
.m-of {
  font-size: 9.5px;
  font-weight: 500;
  color: #5d6a63;
  white-space: nowrap;
}
.m-left {
  font-weight: 800;
}
.m-track {
  margin-top: 5px;
  width: 62%;
  height: 3px;
  border-radius: 999px;
  background: rgb(13 42 33 / 0.08);
  overflow: hidden;
}
.m-fill {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--c);
  animation: bar 1s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.meals-sec {
  position: relative;
  z-index: 1;
  display: flex;
  flex-direction: column;
  gap: 7px;
}
.meals-hdr {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  padding: 0 6px 2px;
}
.meals-hdr h2 {
  margin: 0;
  font-size: 16px;
  font-weight: 900;
}
.meals-hdr span {
  font-size: 11px;
  font-weight: 600;
  color: #5d6a63;
}
.mrow {
  width: 100%;
  min-height: 54px;
  padding: 8px 12px;
  border: 0;
  border-radius: 18px;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 10px;
  font-family: Vazirmatn, sans-serif;
  text-align: right;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.82), rgb(255 255 255 / 0.56));
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 14px 30px -22px rgb(40 34 20 / 0.35), 0 0 0 1px rgb(13 42 33 / 0.05);
  transition: transform 0.15s;
}
.mrow:hover {
  transform: translateY(-1px);
}
.mrow.missed {
  background: linear-gradient(155deg, rgb(255 244 241 / 0.95), rgb(255 236 231 / 0.75));
  box-shadow: 0 0 0 1.5px rgb(200 65 47 / 0.35), 0 14px 30px -22px rgb(200 65 47 / 0.5);
}
.mrow.due {
  background: linear-gradient(155deg, rgb(255 250 236 / 0.95), rgb(255 243 214 / 0.75));
  animation: dueRing 2s ease-in-out infinite;
}
.mrow.upcoming {
  background: rgb(255 255 255 / 0.45);
}
.m-ic {
  width: 30px;
  height: 30px;
  border-radius: 10px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
}
.m-ic.logged { color: #ffffff; background: #1b6e52; }
.m-ic.missed { color: #ffffff; background: #c8412f; }
.m-ic.due { color: #7a5410; background: rgb(217 166 43 / 0.28); }
.m-ic.upcoming { color: #7d8a83; background: rgb(13 42 33 / 0.06); }
.m-mid {
  flex: 1 1 auto;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 1px;
  text-align: right;
}
.m-top {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
}
.meal-name {
  font-size: 14px;
  font-weight: 800;
  color: #0d2a21;
}
.meal-time {
  font-size: 10px;
  font-weight: 600;
  color: #7d8a83;
}
.meal-sub {
  font-size: 11px;
  font-weight: 600;
}
.m-kcal {
  font-size: 14px;
  font-weight: 900;
  white-space: nowrap;
  color: #0d2a21;
}
.m-kcal span {
  font-size: 10px;
  font-weight: 600;
  color: #5d6a63;
}
/* floating reminder card */
.toast {
  --tc: #1b6e52;
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin: 2px 0 14px;
  padding: 14px 14px 13px 12px;
  border-radius: 20px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.94), rgb(255 255 255 / 0.78));
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
  border: 1px solid rgb(255 255 255 / 0.9);
  box-shadow: 0 16px 34px -22px rgb(13 42 33 / 0.45);
  overflow: hidden;
}
.toast::before { content: ''; position: absolute; inset: 0 0 0 auto; width: 4px; background: var(--tc); }
.toast.missed { --tc: #c8412f; }
.toast.due { --tc: #c9962a; }
.toast.read { --tc: #1b6e52; }
.t-ico {
  flex: 0 0 auto;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  color: var(--tc);
  background: color-mix(in srgb, var(--tc) 13%, white);
}
.t-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.t-title { font-size: 14px; font-weight: 900; color: #0d2a21; line-height: 1.6; }
.t-body { font-size: 12.5px; line-height: 1.85; color: #56635c; }
.t-actions { display: flex; align-items: center; gap: 8px; margin-top: 7px; }
.t-cta {
  border: 0;
  padding: 8px 14px;
  border-radius: 11px;
  background: var(--tc);
  color: #fff;
  font: inherit;
  font-size: 12.5px;
  font-weight: 800;
  cursor: pointer;
}
.t-next {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  border: 0;
  padding: 8px 10px;
  border-radius: 11px;
  background: transparent;
  color: #4b5a52;
  font: inherit;
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
}
.t-dots { display: inline-flex; gap: 3px; }
.t-dots i { width: 5px; height: 5px; border-radius: 3px; background: rgb(13 42 33 / 0.18); transition: width 0.2s; }
.t-dots i.on { width: 13px; background: var(--tc); }
.t-close {
  flex: 0 0 auto;
  width: 28px;
  height: 28px;
  border: 0;
  border-radius: 9px;
  display: grid;
  place-items: center;
  color: #6a776f;
  background: rgb(13 42 33 / 0.05);
  cursor: pointer;
}
.ntc-enter-active, .ntc-leave-active { transition: opacity 0.22s, transform 0.22s; }
.ntc-enter-from { opacity: 0; transform: translateY(-6px); }
.ntc-leave-to { opacity: 0; transform: translateY(-6px) scale(0.98); }
/* modals */
.modal-root {
  position: fixed;
  inset: 0;
  z-index: 45;
  display: flex;
  justify-content: center;
  align-items: flex-end;
}
.modal-center {
  align-items: center;
  padding: 20px;
  z-index: 55;
}
.scrim {
  position: absolute;
  inset: 0;
  border: 0;
  padding: 0;
  cursor: pointer;
  background: rgb(13 42 33 / 0.38);
  backdrop-filter: blur(3px);
}
.sheet {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 420px;
  border-radius: 34px 34px 0 0;
  padding: 12px 20px calc(24px + env(safe-area-inset-bottom, 0px));
  display: flex;
  flex-direction: column;
  gap: 14px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.97), rgb(255 255 255 / 0.92));
  box-shadow: 0 -24px 60px -20px rgb(13 42 33 / 0.4);
  animation: sheetUp 0.4s cubic-bezier(0.2, 0.9, 0.2, 1) both;
}
.handle {
  align-self: center;
  width: 40px;
  height: 5px;
  border-radius: 999px;
  background: rgb(13 42 33 / 0.15);
}
.sheet-hdr {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.sheet-hdr-txt h2 {
  margin: 0;
  font-size: 20px;
  font-weight: 900;
}
.sheet-hdr-txt span {
  font-size: 12px;
  font-weight: 700;
}
.empty-meal {
  border-radius: 18px;
  border: 1.5px dashed rgb(13 42 33 / 0.14);
  padding: 22px;
  text-align: center;
  font-size: 13px;
  font-weight: 600;
  color: #5d6a63;
}
.foods-ul {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  max-height: 260px;
  overflow-y: auto;
}
.food {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 0;
  border-top: 1px solid rgb(13 42 33 / 0.06);
}
.food-dot {
  width: 6px;
  height: 6px;
  border-radius: 2px;
  background: #c9a25a;
  flex: 0 0 auto;
}
.food-mid {
  flex: 1 1 auto;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.food-name {
  font-size: 13px;
  font-weight: 700;
  color: #0d2a21;
}
.food-sub {
  font-size: 10.5px;
  font-weight: 500;
  color: #5d6a63;
}
.del {
  width: 36px;
  height: 36px;
  border-radius: 11px;
  border: 0;
  cursor: pointer;
  display: grid;
  place-items: center;
  color: #8f3f2a;
  background: rgb(196 109 85 / 0.08);
  flex: 0 0 auto;
}
.sheet-sum {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  padding: 8px 2px 0;
  border-top: 1px solid rgb(13 42 33 / 0.08);
  font-size: 13px;
  font-weight: 700;
  color: #4f5d56;
}
.sheet-sum strong {
  font-size: 20px;
  font-weight: 900;
  color: #0d2a21;
}
.sheet-sum strong span {
  font-size: 11px;
  font-weight: 600;
  color: #5d6a63;
}
.sheet-add {
  min-height: 52px;
  border: 0;
  border-radius: 16px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font: 800 14px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 12px 24px -10px rgb(15 74 55 / 0.7);
}
.gate-sheet {
  gap: 14px;
}
.confirm {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 340px;
  border-radius: 28px;
  padding: 22px 18px 16px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  text-align: center;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.98), rgb(255 255 255 / 0.94));
  box-shadow: 0 40px 80px -30px rgb(0 0 0 / 0.5);
  animation: pop 0.35s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
}
.cf-ico {
  width: 52px;
  height: 52px;
  border-radius: 18px;
  display: grid;
  place-items: center;
  color: #c8412f;
  background: rgb(200 65 47 / 0.1);
}
.confirm h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 900;
}
.confirm p {
  margin: 0;
  font-size: 12.5px;
  line-height: 1.9;
  font-weight: 500;
  color: #4f5d56;
}
.cf-acts {
  display: flex;
  gap: 8px;
  width: 100%;
  margin-top: 4px;
}
.cf-del {
  flex: 1 1 0;
  height: 48px;
  border: 0;
  border-radius: 15px;
  cursor: pointer;
  font: 800 14px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #d4513d, #b8382a);
}
.cf-cancel {
  flex: 1 1 0;
  height: 48px;
  border: 1px solid rgb(13 42 33 / 0.1);
  border-radius: 15px;
  cursor: pointer;
  font: 700 14px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
  background: #ffffff;
}
.up {
  animation: up 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes up { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
@keyframes bar { from { width: 0; } }
@keyframes ring { 0% { box-shadow: 0 0 0 0 rgb(201 162 90 / 0.6); } 100% { box-shadow: 0 0 0 8px rgb(201 162 90 / 0); } }
@keyframes dueRing { 0%, 100% { box-shadow: 0 0 0 1.5px rgb(217 166 43 / 0.45); } 50% { box-shadow: 0 0 0 4px rgb(217 166 43 / 0.18); } }
@keyframes alarm { 0%, 100% { box-shadow: 0 0 0 0 rgb(200 65 47 / 0.55); } 50% { box-shadow: 0 0 0 6px rgb(200 65 47 / 0); } }
@keyframes toastIn { from { opacity: 0; transform: translateY(-16px) scale(0.96); } to { opacity: 1; transform: none; } }
@keyframes sheetUp { from { transform: translateY(100%); } to { transform: none; } }
@keyframes pop { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: none; } }

/* ===================== redesigned home (clinic design) ===================== */
.user-txt h1 { font-size: 17px; }
.user-txt span { font-size: 11px; line-height: 1.6; }
.hdr-acts { display: flex; align-items: center; gap: 8px; }

.hero { position: relative; z-index: 1; display: flex; min-height: 168px; border-radius: 22px; overflow: hidden; color: #fff; background: radial-gradient(120% 120% at 90% 10%, #2a8a66 0%, #145c45 45%, #0b3a2b 100%); box-shadow: 0 22px 44px -24px rgb(11 58 43 / 0.75); }
.hero-txt { position: relative; z-index: 2; flex: 1 1 58%; display: flex; flex-direction: column; align-items: flex-start; gap: 8px; padding: 20px 18px 18px; }
.hero-txt h2 { margin: 0; font-size: 21px; line-height: 1.45; font-weight: 900; max-width: 9.5em; }
.hero-txt p { margin: 0; font-size: 11.5px; line-height: 1.85; font-weight: 600; color: rgb(255 255 255 / 0.86); max-width: 17em; }
.hero-cta { margin-top: auto; display: inline-flex; align-items: center; gap: 8px; padding: 6px 6px 6px 14px; border-radius: 999px; background: #fff; color: #0f4a37; font-size: 12px; font-weight: 900; text-decoration: none; box-shadow: 0 8px 18px -10px rgb(0 0 0 / 0.5); }
.hc-arrow { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; background: #0f4a37; color: #fff; transform: scaleX(-1); }
.hero-img { position: absolute; inset: 0 auto 0 0; width: 46%; height: 100%; object-fit: cover; object-position: 50% 18%; -webkit-mask-image: linear-gradient(to left, transparent 0%, #000 42%); mask-image: linear-gradient(to left, transparent 0%, #000 42%); }
.hero-tag { position: absolute; left: 12px; bottom: 12px; z-index: 2; font: 800 8.5px/1.45 Vazirmatn, sans-serif; letter-spacing: 0.08em; direction: ltr; text-align: left; color: rgb(255 255 255 / 0.85); padding: 7px 9px; border-radius: 10px; background: rgb(11 58 43 / 0.45); backdrop-filter: blur(6px); }

.quick { position: relative; z-index: 1; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.qk { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 12px 4px 10px; border-radius: 16px; border: 0; cursor: pointer; text-decoration: none; color: #0d2a21; font-family: inherit; background: rgb(255 255 255 / 0.82); box-shadow: 0 1px 0 #fff inset, 0 10px 24px -18px rgb(40 34 20 / 0.5), 0 0 0 1px rgb(13 42 33 / 0.05); transition: transform 0.15s; }
.qk:active { transform: scale(0.96); }
.qk-ic { width: 40px; height: 40px; display: grid; place-items: center; color: #0f4a37; }
.qk b { font-size: 12px; font-weight: 900; white-space: nowrap; }
.qk small { font-size: 9.5px; font-weight: 600; color: #6a776f; white-space: nowrap; }

.prog { position: relative; z-index: 1; display: flex; flex-direction: column; gap: 12px; padding: 14px 14px 12px; border-radius: 20px; color: #fff; background: linear-gradient(150deg, #1b6e52, #0b3a2b); box-shadow: 0 20px 40px -24px rgb(11 58 43 / 0.8); }
.prog-hdr { display: flex; align-items: center; gap: 10px; }
.prog-ic { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; background: rgb(255 255 255 / 0.12); }
.prog-t { flex: 1; display: flex; flex-direction: column; gap: 1px; }
.prog-t b { font-size: 14.5px; font-weight: 900; }
.prog-t span { font-size: 11px; color: rgb(255 255 255 / 0.72); font-weight: 600; }
.prog-more { display: inline-flex; align-items: center; gap: 4px; padding: 7px 11px; border-radius: 999px; font-size: 11px; font-weight: 800; color: #fff; text-decoration: none; background: rgb(255 255 255 / 0.12); border: 1px solid rgb(255 255 255 / 0.18); }
.prog-stats { margin: 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.prog-stats > div { display: flex; flex-direction: column; align-items: center; gap: 3px; padding: 4px 2px; }
.prog-stats > div + div { border-inline-start: 1px solid rgb(255 255 255 / 0.16); }
.prog-stats dt { font-size: 11px; color: rgb(255 255 255 / 0.75); font-weight: 700; }
.prog-stats dd { margin: 0; font-size: 17px; font-weight: 900; white-space: nowrap; }
.prog-stats dd.down { color: #b8f0d3; }
.prog-stats dd.up { color: #ffd7c9; }
.prog-stats small { font-size: 9.5px; color: rgb(255 255 255 / 0.6); font-weight: 600; text-align: center; }
.arr { font-size: 14px; }

.eval { position: relative; z-index: 1; display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 16px; background: linear-gradient(150deg, #fbf1dc, #f3e2bb); color: #5a3f0e; }
.ev-ic { font-size: 22px; }
.ev-t { flex: 1; display: flex; flex-direction: column; gap: 2px; }
.ev-t b { font-size: 13px; }
.ev-t span { font-size: 11.5px; line-height: 1.75; font-weight: 600; }
.ev-cta { padding: 8px 12px; border-radius: 10px; background: #8a5a12; color: #fff; font-size: 12px; font-weight: 800; text-decoration: none; }

.checkin { display: flex; flex-direction: column; gap: 10px; padding: 16px; border-radius: 20px; }
.checkin h2 { margin: 0; font-size: 15px; font-weight: 900; }
.checkin p { margin: 0; font-size: 11.5px; line-height: 1.8; color: #5d6a63; font-weight: 600; }
.ci-opts { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.ci-opts button { display: flex; flex-direction: column; align-items: center; gap: 3px; padding: 10px 4px; border-radius: 14px; border: 1.5px solid rgb(13 42 33 / 0.08); background: #fff; font: 800 12px Vazirmatn, sans-serif; color: #33443c; cursor: pointer; }
.ci-opts button span { font-size: 24px; }
.ci-opts button.on { border-color: #1b6e52; background: rgb(27 110 82 / 0.08); color: #0f4a37; }
.checkin textarea { width: 100%; box-sizing: border-box; border-radius: 12px; border: 1px solid rgb(13 42 33 / 0.14); padding: 10px; font: 600 13px/1.8 Vazirmatn, sans-serif; resize: none; }
.ci-send { min-height: 44px; border: 0; border-radius: 12px; color: #fff; background: linear-gradient(180deg, #1b6e52, #0f4a37); font: 800 13px Vazirmatn, sans-serif; cursor: pointer; }

.session { display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 20px; text-decoration: none; color: inherit; }
.ses-art { width: 70px; height: 70px; flex: 0 0 auto; border-radius: 16px; display: grid; place-items: center; background: linear-gradient(160deg, #f3f8f5, #dcebe2); }
.ses-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.ses-k { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 800; color: #6a776f; }
.ses-t { font-size: 17px; font-weight: 900; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ses-d { font-size: 12px; font-weight: 700; color: #3f5049; }
.ses-count { flex: 0 0 auto; min-width: 62px; height: 62px; border-radius: 18px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1px; color: #f3d79a; background: radial-gradient(120% 120% at 80% 0%, #23805e, #0b3a2b); box-shadow: 0 10px 20px -12px rgb(11 58 43 / 0.9); }
.ses-count b { font-size: 24px; line-height: 1; font-weight: 900; }
.ses-count small { font-size: 9.5px; font-weight: 800; color: rgb(255 255 255 / 0.8); }
.ses-count.word small { font-size: 15px; color: #f3d79a; }
.session.none { padding: 14px 16px; }
.session.none .ses-t { color: #9a6a12; }
.ses-req { flex: 0 0 auto; padding: 9px 13px; border-radius: 12px; font-size: 12px; font-weight: 900; color: #2b1d05; background: linear-gradient(180deg, #f6dea8, #d4ad62); }
.ses-go { width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; flex: 0 0 auto; background: rgb(13 42 33 / 0.06); color: #0f4a37; }

.water { position: relative; z-index: 1; display: flex; align-items: center; gap: 10px; padding: 10px 10px 10px 12px; border-radius: 18px; background: linear-gradient(150deg, rgb(232 244 238 / 0.95), rgb(214 236 225 / 0.9)); box-shadow: 0 0 0 1px rgb(27 110 82 / 0.1); scroll-margin: 90px; }
.water.full { background: linear-gradient(150deg, #dff3e8, #c9ead8); }
.w-drop { width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; color: #1b6e52; background: #fff; flex: 0 0 auto; }
.w-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 5px; }
.w-main b { font-size: 12.5px; font-weight: 900; }
.w-dots { display: flex; gap: 3px; flex-wrap: wrap; }
.w-dots i { width: 9px; height: 12px; border-radius: 2px 2px 4px 4px; background: rgb(27 110 82 / 0.15); }
.w-dots i.on { background: #2a8a66; }
.w-amt { font-size: 11px; font-weight: 700; color: #3f5049; white-space: nowrap; }
.w-amt b { font-size: 13px; font-weight: 900; color: #0f4a37; }
.w-btn { width: 38px; height: 38px; border-radius: 50%; border: 0; flex: 0 0 auto; cursor: pointer; display: grid; place-items: center; font: 900 22px/1 Vazirmatn, sans-serif; color: #fff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 8px 16px -8px rgb(15 74 55 / 0.8); }
.w-btn.minus { width: 28px; height: 28px; font-size: 18px; color: #0f4a37; background: rgb(255 255 255 / 0.8); box-shadow: none; }

.nutri { display: flex; flex-direction: column; gap: 10px; padding: 16px 14px; border-radius: 22px; }
.nutri-hdr { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.nutri-hdr h2 { margin: 0; font-size: 15px; font-weight: 900; }
.nutri-hdr span { font-size: 11px; font-weight: 700; color: #6a776f; }
.kc { position: relative; padding: 14px 14px 12px; border-radius: 20px; background: radial-gradient(120% 90% at 50% 0%, #1d6b51, #0b3a2b 70%); color: #fff; overflow: hidden; }
.kc-gauge { display: block; width: 100%; max-width: 290px; margin: 0 auto; }
.kc-tick { stroke: rgb(255 255 255 / 0.22); stroke-width: 1.6; stroke-linecap: round; }
.kc-tick.major { stroke-width: 2.4; stroke: rgb(255 255 255 / 0.35); }
.kc-tick.lit { stroke: #e9c77f; }
.kc-track { fill: none; stroke: rgb(255 255 255 / 0.12); stroke-width: 14; stroke-linecap: round; }
.kc-arc { fill: none; stroke: url(#kcg); stroke-width: 14; stroke-linecap: round; transition: stroke-dasharray 0.8s ease; }
.kc-dot { fill: #fff; stroke: #c9a25a; stroke-width: 2.5; }
.kc-dot-glow { fill: #f6dfa4; opacity: 0.7; }
.kc-num { font: 900 38px Vazirmatn, sans-serif; fill: #fff; }
.kc-lbl { font: 700 12px Vazirmatn, sans-serif; fill: rgb(255 255 255 / 0.75); }
.kc.near .kc-tick.lit { stroke: #f3b85a; }
.kc.over { background: radial-gradient(120% 90% at 50% 0%, #b8432c, #7e2416 70%); }
.kc.over .kc-arc { stroke: #ffd2c8; }
.kc.over .kc-tick.lit { stroke: #ffd2c8; }
.kc-stats { display: grid; grid-template-columns: repeat(3, 1fr); margin-top: 4px; padding-top: 10px; border-top: 1px solid rgb(255 255 255 / 0.12); text-align: center; }
.kc-stats div { display: flex; flex-direction: column; gap: 1px; }
.kc-stats b { font-size: 15px; font-weight: 900; }
.kc-stats span { font-size: 10.5px; opacity: 0.7; }
.kc-stats .kc-pct b { color: #f0cf86; }
.mx-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.mx-list li { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 10px 10px 10px 8px; border-radius: 15px; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.06); min-width: 0; }
.mx-txt { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
.mx-name { font-size: 13px; font-weight: 900; color: #0d2a21; }
.mx-val { font-size: 10.5px; color: #6a776f; white-space: nowrap; }
.mx-val b { color: #0d2a21; font-weight: 800; }
.mx-left { font-size: 10.5px; font-weight: 800; color: #14553f; }
.mx-list li.done .mx-left { color: #1b6e52; }
.mx-list li.over { border-color: rgb(200 65 47 / 0.25); background: rgb(200 65 47 / 0.05); }
.mx-list li.over .mx-left { color: #a4321f; }
.mx-ring { width: 50px; height: 50px; flex: 0 0 auto; }
.mx-track { fill: none; stroke: rgb(13 42 33 / 0.08); stroke-width: 5.5; }
.mx-arc { fill: none; stroke-width: 5.5; stroke-linecap: round; transition: stroke-dasharray 0.7s ease; }
.mx-pct { font: 800 10.5px Vazirmatn, sans-serif; fill: #0d2a21; }

.walk { display: flex; align-items: center; gap: 10px; padding: 12px; border-radius: 18px; scroll-margin: 90px; }
.wk-ic { font-size: 26px; }
.wk-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.wk-t h2 { margin: 0; font-size: 13.5px; font-weight: 900; }
.wk-t span { font-size: 11px; font-weight: 600; color: #6a776f; }
.wk-btns { display: flex; gap: 6px; }
.wk-btns button { min-height: 36px; padding: 0 11px; border-radius: 11px; border: 1.5px solid rgb(13 42 33 / 0.1); background: #fff; font: 800 12px Vazirmatn, sans-serif; color: #33443c; cursor: pointer; }
.wk-btns button.on { color: #fff; border-color: #1b6e52; background: #1b6e52; }
.wk-btns button.no.on { border-color: #b0573f; background: #b0573f; }

.report { position: relative; z-index: 1; display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; border-radius: 16px; }
.report.good { background: rgb(27 110 82 / 0.09); color: #0f4a37; }
.report.warn { background: rgb(201 162 90 / 0.16); color: #5a3f0e; }
.rp-ic { font-size: 20px; }
.report b { font-size: 12.5px; }
.report p { margin: 2px 0 0; font-size: 12px; line-height: 1.85; font-weight: 600; }

.duo { position: relative; z-index: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.duo-card { display: flex; align-items: center; gap: 8px; padding: 8px; border-radius: 16px; text-decoration: none; color: inherit; background: rgb(255 255 255 / 0.82); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05), 0 10px 24px -18px rgb(40 34 20 / 0.5); }
.duo-art { width: 58px; height: 64px; border-radius: 12px; flex: 0 0 auto; object-fit: cover; object-position: 50% 15%; }
.duo-art.body { display: grid; place-items: center; background: linear-gradient(160deg, #f3f8f5, #dcebe2); overflow: hidden; }
.duo-art.body :deep(svg) { height: 60px; width: auto; }
.duo-t { min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.duo-t b { font-size: 12.5px; font-weight: 900; }
.duo-t small { font-size: 10.5px; font-weight: 600; color: #6a776f; line-height: 1.6; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

@media (max-width: 360px) {
  .qk b { font-size: 11px; }
  .hero-txt h2 { font-size: 18px; }
}

/* bell */
.bell-btn { position: relative; border: 0; cursor: pointer; font: inherit; }
.bell-count { position: absolute; top: -4px; left: -4px; min-width: 19px; height: 19px; padding: 0 5px; border-radius: 10px; display: grid; place-items: center; background: #c8412f; color: #fff; font-size: 11px; font-weight: 900; box-shadow: 0 0 0 2px #fff; }
.bell-btn.ring svg { animation: bell-ring 2.4s ease-in-out infinite; transform-origin: 50% 10%; }
@keyframes bell-ring { 0%, 70%, 100% { transform: rotate(0); } 74% { transform: rotate(14deg); } 80% { transform: rotate(-12deg); } 86% { transform: rotate(8deg); } 92% { transform: rotate(-4deg); } }
/* notification center */
.nc-root, .np-root { position: fixed; inset: 0; z-index: 70; display: flex; justify-content: center; align-items: flex-end; }
.np-root { align-items: center; padding: 24px; z-index: 75; }
.nc-scrim { position: absolute; inset: 0; border: 0; background: rgb(8 30 23 / 0.45); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); }
.nc-sheet { position: relative; width: 100%; max-width: 440px; max-height: calc(88dvh - env(safe-area-inset-top, 0px)); overflow-y: auto; box-sizing: border-box; padding: 10px 16px calc(18px + env(safe-area-inset-bottom, 0px)); border-radius: 26px 26px 0 0; background: #fbfaf7; display: flex; flex-direction: column; gap: 12px; }
.nc-handle { align-self: center; width: 42px; height: 5px; border-radius: 3px; background: rgb(13 42 33 / 0.15); }
.nc-hdr { display: flex; align-items: center; gap: 8px; }
.nc-hdr h2 { margin: 0; flex: 1; font-size: 17px; font-weight: 900; }
.nc-clear { border: 0; background: transparent; color: #a4321f; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer; padding: 6px; }
.nc-x, .nc-del { border: 0; display: grid; place-items: center; cursor: pointer; color: #6a776f; background: rgb(13 42 33 / 0.06); }
.nc-x { width: 32px; height: 32px; border-radius: 10px; }
.nc-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.nc-item { --tc: #1b6e52; display: flex; align-items: flex-start; gap: 10px; padding: 12px; border-radius: 16px; background: #fff; border: 1px solid rgb(13 42 33 / 0.06); }
.nc-item.missed { --tc: #c8412f; }
.nc-item.due { --tc: #c9962a; }
.nc-item.chat { --tc: #3d5f86; }
.nc-ic { flex: 0 0 auto; width: 36px; height: 36px; border-radius: 11px; display: grid; place-items: center; color: var(--tc); background: color-mix(in srgb, var(--tc) 12%, white); }
.nc-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.nc-t b { font-size: 13.5px; font-weight: 900; color: #0d2a21; }
.nc-t span { font-size: 12px; line-height: 1.8; color: #5d6a63; }
.nc-cta { align-self: flex-start; margin-top: 6px; border: 0; padding: 7px 13px; border-radius: 10px; background: var(--tc); color: #fff; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer; }
.nc-del { width: 24px; height: 24px; border-radius: 8px; flex: 0 0 auto; }
.nc-empty { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 26px 0 10px; text-align: center; }
.nc-empty span { font-size: 30px; }
.nc-empty b { font-size: 14px; }
.nc-empty small { font-size: 12px; color: #6a776f; }
.nc-all { align-self: center; padding: 8px 14px; font-size: 12.5px; font-weight: 800; color: #1b6e52; text-decoration: none; }
.nc-sheet.checkin h2 { margin: 0; font-size: 17px; font-weight: 900; }
.nc-sheet.checkin p { margin: 0; font-size: 12.5px; line-height: 1.9; color: #5d6a63; }
.nc-enter-active, .nc-leave-active { transition: opacity 0.25s; }
.nc-enter-active .nc-sheet, .nc-leave-active .nc-sheet { transition: transform 0.28s cubic-bezier(0.2, 0.8, 0.2, 1); }
.nc-enter-from, .nc-leave-to { opacity: 0; }
.nc-enter-from .nc-sheet, .nc-leave-to .nc-sheet { transform: translateY(40px); }
/* new message popup */
.np-card { position: relative; width: 100%; max-width: 330px; padding: 26px 20px 16px; border-radius: 26px; background: #fff; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 8px; box-shadow: 0 30px 60px -24px rgb(8 30 23 / 0.6); }
.np-bell { position: relative; width: 66px; height: 66px; border-radius: 22px; display: grid; place-items: center; color: #fff; background: linear-gradient(150deg, #1b6e52, #0f4a37); box-shadow: 0 14px 28px -12px rgb(15 74 55 / 0.8); margin-bottom: 4px; }
.np-bell svg { animation: bell-ring 1.6s ease-in-out infinite; transform-origin: 50% 10%; }
.np-bell i { position: absolute; top: -6px; left: -6px; min-width: 24px; height: 24px; border-radius: 12px; display: grid; place-items: center; background: #c8412f; color: #fff; font-style: normal; font-size: 12px; font-weight: 900; box-shadow: 0 0 0 3px #fff; }
.np-card h2 { margin: 0; font-size: 18px; font-weight: 900; color: #0d2a21; }
.np-list { list-style: none; margin: 0 0 6px; padding: 0; display: flex; flex-direction: column; gap: 4px; font-size: 12.5px; color: #4b5a52; line-height: 1.8; }
.np-go { width: 100%; height: 48px; border: 0; border-radius: 15px; background: linear-gradient(150deg, #1b6e52, #0f4a37); color: #fff; font: inherit; font-size: 14px; font-weight: 900; cursor: pointer; }
.np-later { border: 0; background: transparent; color: #6a776f; font: inherit; font-size: 13px; font-weight: 700; padding: 8px; cursor: pointer; }
.np-enter-active, .np-leave-active { transition: opacity 0.25s; }
.np-enter-active .np-card { transition: transform 0.35s cubic-bezier(0.2, 1.3, 0.4, 1); }
.np-enter-from, .np-leave-to { opacity: 0; }
.np-enter-from .np-card { transform: scale(0.85); }
/* everything else grid */
.more { display: flex; flex-direction: column; gap: 10px; margin-top: 4px; }
.more h2 { margin: 0; font-size: 15px; font-weight: 900; }
.more-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.mg { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 14px 6px 12px; border-radius: 18px; background: rgb(255 255 255 / 0.8); border: 1px solid rgb(255 255 255 / 0.9); box-shadow: 0 10px 24px -20px rgb(13 42 33 / 0.5); text-decoration: none; color: #0d2a21; text-align: center; min-width: 0; }
.mg-ic { width: 42px; height: 42px; border-radius: 14px; display: grid; place-items: center; color: #1b6e52; background: rgb(27 110 82 / 0.09); margin-bottom: 2px; }
.mg b { font-size: 12.5px; font-weight: 900; }
.mg small { font-size: 10.5px; color: #6a776f; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
</style>
