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
const noticeIdx = ref(0)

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
    noticeIdx.value = 0
  },
  { immediate: true },
)

async function loadHome(day?: string) {
  loading.value = true
  try {
    const { data } = await clientApi.get('/home/today', { params: day ? { day } : {} })
    home.value = data
    selectedDay.value = data.day
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(() => loadHome())

// A notification arrived while the app is open → refresh badges / counts quietly.
const onPushArrived = () => loadHome(selectedDay.value || undefined)
onMounted(() => window.addEventListener('hd-push', onPushArrived))
onBeforeUnmount(() => window.removeEventListener('hd-push', onPushArrived))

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
  return list.filter((n) => !dismissedNotices.value.includes(n.id))
})

const currentNotice = computed(() => {
  if (!notices.value.length) return null
  return notices.value[noticeIdx.value % notices.value.length]
})

function nextNotice() {
  noticeIdx.value++
}

async function dismissCurrentNotice() {
  if (!currentNotice.value) return
  const id = currentNotice.value.id
  if (!dismissedNotices.value.includes(id)) {
    const next = [...dismissedNotices.value, id]
    dismissedNotices.value = next
    persistDismissedNotices(next)
  }
  // Inbox popups: also mark seen on server so they never return in /home/today
  if (id.startsWith('pop-')) {
    const messageId = id.slice(4)
    try {
      await clientApi.post(`/inbox/${messageId}/read`)
    } catch {
      // local dismiss already persisted; server sync can retry on next CTA
    }
  }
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
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen" data-testid="client-home">
      <div aria-hidden="true" class="bg-rings">
        <div class="ring-top" />
        <div class="ring-glow" />
      </div>

      <!-- floating in-page notice card -->
      <div v-if="currentNotice" class="toast" :class="currentNotice.cls" role="status" aria-live="polite">
        <span class="t-ico" aria-hidden="true">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" />
            <path d="M10 20a2 2 0 0 0 4 0" />
          </svg>
        </span>
        <div class="t-main">
          <span class="t-head">
            <span class="t-title">{{ currentNotice.title }}</span>
            <span v-if="notices.length > 1" class="t-count">
              {{ toFaDigits((noticeIdx % notices.length) + 1) }} از {{ toFaDigits(notices.length) }}
            </span>
          </span>
          <span class="t-body">{{ currentNotice.body }}</span>
          <span class="t-actions">
            <button type="button" class="t-cta" @click="currentNotice.action">{{ currentNotice.cta }}</button>
            <button v-if="notices.length > 1" type="button" class="t-next" @click="nextNotice">پیغام بعدی</button>
          </span>
        </div>
        <button type="button" class="t-close" aria-label="بستن پیغام" @click="dismissCurrentNotice">
          <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round">
            <path d="M6 6l12 12M18 6 6 18" />
          </svg>
        </button>
      </div>

      <!-- header -->
      <header class="hdr up">
        <div class="user-box">
          <router-link to="/profile" class="avatar-link" aria-label="پروفایل من"><ClientAvatar class="avatar" :name="auth.client?.full_name" :src="auth.client?.avatar_url" :size="44" /></router-link>
          <div class="user-txt">
            <h1>{{ auth.client?.full_name || 'مراجع کلینیک' }}</h1>
            <span>{{ dateLabel }}</span>
          </div>
        </div>
        <div class="hdr-acts">
          <router-link to="/messages" class="icon-btn" aria-label="پیغام‌ها">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" />
              <path d="M10 20a2 2 0 0 0 4 0" />
            </svg>
            <span v-if="(home?.unread_inbox || 0) > 0" aria-hidden="true" class="bell-dot" />
          </router-link>
          <router-link to="/blog" aria-label="مقاله‌ها و آموزش">
            <img :src="logoHd" alt="لوگوی Heidari Diet" class="hdr-logo" />
          </router-link>
        </div>
      </header>

      <!-- invitation to turn on real phone notifications (hidden once on / dismissed) -->
      <PushCard variant="home" />

      <!-- profile stats (4 items from Home.dc.html) -->
      <dl class="glass up stats-strip" aria-label="مشخصات شما" style="animation-delay: 0.04s">
        <div class="stat">
          <dt>وزن فعلی</dt>
          <dd>{{ bodyStats.current_weight_kg ? toFaDigits(bodyStats.current_weight_kg) : '—' }}<span v-if="bodyStats.current_weight_kg">کیلو</span></dd>
        </div>
        <div class="stat">
          <dt>وزن هدف</dt>
          <dd>{{ bodyStats.target_weight_kg ? toFaDigits(bodyStats.target_weight_kg) : '—' }}<span v-if="bodyStats.target_weight_kg">کیلو</span></dd>
        </div>
        <div class="stat">
          <dt>اضافه‌وزن</dt>
          <dd style="color: #b0573f">{{ bodyStats.excess_weight_kg != null ? toFaDigits(bodyStats.excess_weight_kg) : '—' }}<span v-if="bodyStats.excess_weight_kg != null">کیلو</span></dd>
        </div>
        <div class="stat">
          <dt>کالری پایه</dt>
          <dd>{{ bodyStats.bmr_kcal ? formatNumber(bodyStats.bmr_kcal) : '—' }}</dd>
        </div>
      </dl>

      <!-- week strip -->
      <nav class="up week-strip" aria-label="روزهای هفته" style="animation-delay: 0.08s">
        <button type="button" class="arrow" aria-label="روز قبل" @click="shiftDay(-1)">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </button>
        <button
          v-for="d in weekStrip"
          :key="d.iso"
          type="button"
          :class="d.cls"
          @click="loadHome(d.iso)"
        >
          <span class="d1">{{ d.short }}</span>
          <span class="d2">{{ d.num }}</span>
          <span aria-hidden="true" class="d-dot" :style="{ background: d.dot }" />
        </button>
        <button type="button" class="arrow" aria-label="روز بعد" @click="shiftDay(1)">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </button>
      </nav>

      <!-- summary card with needle gauge + 4 macros -->
      <section class="glass up summary-card" aria-label="خلاصهٔ امروز" style="animation-delay: 0.16s">
        <div class="gauge-row">
          <div class="kcal-info">
            <span class="kcal-num" :style="{ color: level === 'over' ? '#c8412f' : '#0d2a21' }">{{ formatNumber(consumed) }}</span>
            <span class="kcal-lbl">کالری امروز دریافت کردی</span>
            <span class="kcal-rem" :style="{ color: level === 'over' ? '#c8412f' : level === 'near' ? '#8a5a12' : '#5d6a63' }">
              <b>{{ formatNumber(diff) }}</b>
              {{ level === 'over' ? ` کالری بیشتر از سقف ${formatNumber(cap)} خوردی` : ` تا مونده تا سقف ${formatNumber(cap)}` }}
            </span>
          </div>

          <svg role="img" :aria-label="`${formatNumber(consumed)} از ${formatNumber(cap)} کالری امروز دریافت شده`" width="136" height="81" viewBox="0 0 320 190" style="overflow: visible; flex: 0 0 auto">
            <defs>
              <linearGradient id="harc" x1="1" y1="0" x2="0" y2="0">
                <stop offset="0" stop-color="#1b6e52" />
                <stop offset="1" stop-color="#c9a25a" />
              </linearGradient>
            </defs>
            <path d="M310 170 A150 150 0 0 0 10 170" fill="none" stroke="rgb(13 42 33 / 0.08)" stroke-width="12" stroke-linecap="round" />
            <path d="M310 170 A150 150 0 0 0 10 170" fill="none" :stroke="arcStroke" stroke-width="12" stroke-linecap="round" stroke-dasharray="471.24" :stroke-dashoffset="arcOffset" style="transition: stroke-dashoffset 0.6s cubic-bezier(0.2, 0.8, 0.2, 1)" />
            <line x1="284.0" y1="170.0" x2="298.0" y2="170.0" stroke="#b08a45" stroke-width="4" stroke-linecap="round" />
            <line x1="247.7" y1="82.3" x2="257.6" y2="72.4" stroke="#b08a45" stroke-width="4" stroke-linecap="round" />
            <line x1="160.0" y1="46.0" x2="160.0" y2="32.0" stroke="#b08a45" stroke-width="4" stroke-linecap="round" />
            <line x1="72.3" y1="82.3" x2="62.4" y2="72.4" stroke="#b08a45" stroke-width="4" stroke-linecap="round" />
            <line x1="36.0" y1="170.0" x2="22.0" y2="170.0" stroke="#b08a45" stroke-width="4" stroke-linecap="round" />
            <g :style="{ transformOrigin: '160px 170px', transform: `rotate(${needleDeg}deg)`, transition: 'transform 0.6s cubic-bezier(0.34, 1.45, 0.5, 1)' }">
              <polygon points="160,163 258,170 160,177" :fill="needleColor" />
            </g>
            <circle cx="160" cy="170" r="16" fill="#ffffff" stroke="#c9a25a" stroke-width="4" />
            <circle cx="160" cy="170" r="7" fill="#0d2a21" />
          </svg>
        </div>

        <div v-if="level !== 'ok'" role="alert" class="alert" :class="level">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex: 0 0 auto">
            <path d="M12 9v4M12 17h.01" />
            <path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
          </svg>
          <span>
            {{
              level === 'over'
                ? `هشدار! امروز ${formatNumber(diff)} کالری از سقف رد شدی. بقیهٔ روز چیزی نخور و آب بنوش.`
                : `نزدیک سقف امروزی؛ فقط ${formatNumber(diff)} کالری دیگر جا داری.`
            }}
          </span>
        </div>

        <div aria-hidden="true" class="hairline" />

        <ul aria-label="دریافتی امروز و مقدار باقی‌ماندهٔ هر گروه غذایی" class="macro-grid">
          <li v-for="x in macros" :key="x.name" class="macro" :style="{ '--c': x.color }">
            <span class="m-name">{{ x.name }}</span>
            <span class="m-val">{{ x.eaten }}<span class="m-unit">گرم</span></span>
            <span class="m-of"><b class="m-left" :style="{ color: x.leftColor }">{{ x.left }}</b>{{ x.leftText }}</span>
            <span aria-hidden="true" class="m-track"><span class="m-fill" :style="{ width: x.pct + '%', animationDelay: x.delay + 's' }" /></span>
          </li>
        </ul>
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
.week-strip {
  position: relative;
  z-index: 1;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.arrow {
  width: 30px;
  height: 52px;
  border-radius: 12px;
  border: 0;
  cursor: pointer;
  display: grid;
  place-items: center;
  color: #0d2a21;
  background: rgb(255 255 255 / 0.55);
}
.day {
  width: 39px;
  height: 52px;
  border-radius: 16px;
  border: 0;
  cursor: pointer;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  font-family: Vazirmatn, sans-serif;
  background: transparent;
  color: #4f5d56;
  transition: background 0.25s, color 0.25s, transform 0.25s;
}
.day.on {
  background: #0f4a37;
  color: #ffffff;
  box-shadow: 0 10px 22px -10px rgb(15 74 55 / 0.8);
  transform: translateY(-2px);
}
.day.today {
  box-shadow: inset 0 0 0 1.5px #c9a25a;
  background: rgb(201 162 90 / 0.08);
}
.day.today .d1 {
  font-size: 9px;
  font-weight: 900;
  color: #8a6a32;
}
.day.today.on {
  background: #0f4a37;
  color: #ffffff;
  box-shadow: 0 10px 22px -10px rgb(15 74 55 / 0.8), 0 0 0 2px #c9a25a;
}
.day.today.on .d1 {
  color: #f3dfaa;
}
.day.over {
  background: #c8412f;
  color: #ffffff;
}
.day.today.on.over {
  background: #c8412f;
}
.day.near.on {
  background: #b9861d;
}
.day.today.near.on {
  background: #b9861d;
}
.day .d1 {
  font-size: 11px;
  font-weight: 600;
}
.day .d2 {
  font-size: 15px;
  font-weight: 800;
}
.d-dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  margin-top: 1px;
}
.day.on .d-dot {
  box-shadow: 0 0 0 1.5px rgb(255 255 255 / 0.8);
}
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
  position: relative;
  z-index: 5;
  border-radius: 22px;
  padding: 12px 12px 12px 10px;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.97), rgb(255 255 255 / 0.9));
  backdrop-filter: blur(24px);
  box-shadow: 0 24px 50px -20px rgb(13 42 33 / 0.4), 0 0 0 1px rgb(13 42 33 / 0.06);
  animation: toastIn 0.5s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
}
.toast.missed { box-shadow: 0 20px 44px -20px rgb(200 65 47 / 0.4), 0 0 0 1.5px rgb(200 65 47 / 0.35); }
.toast.due { box-shadow: 0 20px 44px -20px rgb(185 134 29 / 0.4), 0 0 0 1.5px rgb(217 166 43 / 0.45); }
.toast.read { box-shadow: 0 20px 44px -20px rgb(15 74 55 / 0.4), 0 0 0 1.5px rgb(27 110 82 / 0.3); }
.t-ico {
  width: 36px;
  height: 36px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  color: #ffffff;
  background: #1b6e52;
}
.toast.missed .t-ico { background: #c8412f; }
.toast.due .t-ico { background: #d9a62b; }
.t-main {
  flex: 1 1 auto;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.t-head {
  display: flex;
  align-items: center;
  gap: 6px;
}
.t-title {
  font-size: 13.5px;
  font-weight: 900;
  color: #0d2a21;
}
.t-count {
  font-size: 10px;
  font-weight: 800;
  color: #4f5d56;
  background: rgb(13 42 33 / 0.07);
  padding: 2px 7px;
  border-radius: 999px;
}
.t-body {
  font-size: 12px;
  line-height: 1.75;
  font-weight: 500;
  color: #4f5d56;
}
.t-actions {
  display: flex;
  gap: 6px;
  margin-top: 6px;
}
.t-cta {
  min-height: 34px;
  padding: 0 14px;
  border-radius: 11px;
  border: 0;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  font: 800 12px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: #0f4a37;
}
.t-next {
  min-height: 34px;
  padding: 0 12px;
  border-radius: 11px;
  border: 1px solid rgb(13 42 33 / 0.1);
  background: #ffffff;
  cursor: pointer;
  font: 700 12px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
}
.t-close {
  width: 30px;
  height: 30px;
  border-radius: 10px;
  border: 0;
  cursor: pointer;
  display: grid;
  place-items: center;
  color: #4f5d56;
  background: rgb(13 42 33 / 0.05);
  flex: 0 0 auto;
}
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
</style>
