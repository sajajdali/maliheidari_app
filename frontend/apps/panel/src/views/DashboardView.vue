<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliFull, formatJalaliShort, formatNumber, toFaDigits } from '@heidari/ui'
import { ClientAvatar } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const router = useRouter()
const toast = usePanelToastStore()

const loading = ref(true)
const dash = ref<any>(null)
const searchQ = ref('')
const hoverIdx = ref(-1)
const followFilter = ref<'all' | 'missed' | 'over' | 'sub' | 'none'>('all')
const broadcastMsg = ref('')
const featuredArticleId = ref<number | null>(null)
const sendingBroadcast = ref(false)
const sentBroadcast = ref(false)

async function load() {
  loading.value = true
  try {
    const { data } = await panelApi.get('/dashboard')
    dash.value = data
    if (data.published_articles?.length && !featuredArticleId.value) {
      const f = data.published_articles.find((a: any) => a.featured_today) || data.published_articles[0]
      featuredArticleId.value = f?.id ?? null
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(load)

const todayLabel = computed(() => formatJalaliFull(dash.value?.today || new Date().toISOString().slice(0, 10)))

const kpiCards = computed(() => {
  const k = dash.value?.kpis || {}
  const active = Number(k.active_clients ?? 0)
  const okToday = Number(k.logged_ok_today ?? 0)
  const pct = active > 0 ? Math.round((okToday / active) * 100) : 0
  return [
    {
      title: 'مراجعان فعال',
      value: formatNumber(active),
      delta: `${formatNumber(k.new_this_month ?? 0)} نفر این ماه`,
      dColor: '#14553f',
      fg: '#14553f',
      bg: 'rgb(27 110 82 / 0.1)',
      icon: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M17 11a3 3 0 1 0 0-6M22 21a6 6 0 0 0-4-5.6',
    },
    {
      title: 'ثبت کامل امروز',
      value: `${toFaDigits(pct)}٪`,
      delta: `${formatNumber(okToday)} نفر از ${formatNumber(active)}`,
      dColor: '#4f5d56',
      fg: '#14553f',
      bg: 'rgb(27 110 82 / 0.1)',
      icon: 'M5 12.5l4.5 4.5L19 7.5',
    },
    {
      title: 'بیشتر از سقف امروز',
      value: formatNumber(k.over_cap_today ?? 0),
      delta: 'نیاز به بررسی کارشناس',
      dColor: '#a4321f',
      fg: '#a4321f',
      bg: 'rgb(200 65 47 / 0.1)',
      icon: 'M12 9v4M12 17h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
    },
    {
      title: 'وعدهٔ ثبت‌نشدهٔ دیروز',
      value: formatNumber(k.missed_yesterday ?? 0),
      delta: 'ثبت ناقص یا بدون ثبت',
      dColor: '#7a5410',
      fg: '#7a5410',
      bg: 'rgb(210 154 30 / 0.14)',
      icon: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
    },
    {
      title: 'اشتراک تا ۷ روز آینده',
      value: formatNumber(k.expiring_7d ?? 0),
      delta: `${formatNumber(k.expiring_today ?? 0)} نفر امروز تمام می‌شود`,
      dColor: '#7a5a22',
      fg: '#7a5a22',
      bg: 'rgb(201 162 90 / 0.18)',
      icon: 'M3 6h18v12H3zM3 10h18M7 15h4',
    },
  ]
})

const chartMax = computed(() => {
  const list = dash.value?.chart_14d || []
  const maxTot = Math.max(10, ...list.map((d: any) => Number(d.ok || 0) + Number(d.partial || 0) + Number(d.over || 0) + Number(d.none || 0)))
  return Math.ceil(maxTot / 10) * 10
})

const bars = computed(() => {
  const list = dash.value?.chart_14d || []
  return list.map((d: any, i: number) => {
    const ok = Number(d.ok || 0)
    const partial = Number(d.partial || 0)
    const over = Number(d.over || 0)
    const none = Number(d.none || 0)
    const tot = ok + partial + over + none
    const short = formatJalaliShort(d.day)
    const dayNum = short.split(' ')[0]
    return {
      day: dayNum,
      date: short + (i === list.length - 1 ? ' (امروز)' : ''),
      h: Math.min(100, (tot / chartMax.value) * 100).toFixed(1),
      ok,
      partial,
      over,
      none,
    }
  })
})

const donutData = computed(() => {
  const d = dash.value?.today_donut || { ok: 0, partial: 0, over: 0, none: 0 }
  const vals = [
    { name: 'طبق برنامه', color: '#1f8a5f', count: Number(d.ok || 0) },
    { name: 'ناقص', color: '#d29a1e', count: Number(d.partial || 0) },
    { name: 'بیشتر از سقف', color: '#c8412f', count: Number(d.over || 0) },
    { name: 'ثبت نشده', color: '#8f9a95', count: Number(d.none || 0) },
  ]
  const total = vals.reduce((a, b) => a + b.count, 0)
  const C = 2 * Math.PI * 48
  let acc = 0
  const segments = vals.map((v) => {
    const len = total > 0 ? (v.count / total) * C : 0
    const segLen = Math.max(0, len - 2)
    const seg = { ...v, dash: `${segLen.toFixed(2)} ${(C - segLen).toFixed(2)}`, offset: (-acc).toFixed(2) }
    acc += len
    return seg
  })
  const okPct = total > 0 ? Math.round((vals[0].count / total) * 100) : 0
  return { segments, total, okPct }
})

const AV_COLORS = ['#1f8a5f', '#b0573f', '#8a6a32', '#4f5d56', '#1b6e52', '#3d4f86']

const followRows = computed(() => {
  const list = dash.value?.follow_ups || dash.value?.followups || []
  const f = followFilter.value
  return list
    .filter((r: any) => {
      if (f === 'all') return true
      if (f === 'sub') return r.issue_type === 'expiring' || r.issue_type === 'sub'
      if (f === 'none') return r.issue_type === 'none' || r.issue_type === 'no_log'
      return r.issue_type === f
    })
    .map((r: any, idx: number) => {
      const issueKey = r.issue_type === 'expiring' ? 'sub' : r.issue_type
      const palette: Record<string, [string, string]> = {
        missed: ['#7a5410', 'rgb(210 154 30 / 0.16)'],
        over: ['#a4321f', 'rgb(200 65 47 / 0.1)'],
        sub: ['#7a5a22', 'rgb(201 162 90 / 0.18)'],
        none: ['#4f5d56', 'rgb(13 42 33 / 0.07)'],
        no_log: ['#4f5d56', 'rgb(13 42 33 / 0.07)'],
      }
      const [fg, bg] = palette[issueKey] || palette.none
      return {
        ...r,
        days_remaining: r.days_remaining ?? r.days_left ?? null,
        last_activity: r.last_activity || r.last_activity_at || null,
        ini: String(r.full_name || 'ک').charAt(0),
        avBg: AV_COLORS[idx % AV_COLORS.length],
        pFg: fg,
        pBg: bg,
      }
    })
})

const waitingChats = computed(() => dash.value?.waiting_chats || dash.value?.unread_conversations || [])
const expiringSoon = computed(() =>
  (dash.value?.expiring_soon || []).map((s: any) => ({
    ...s,
    days_remaining: s.days_remaining ?? s.days_left ?? null,
  }))
)

async function toggleChat(c: any) {
  try {
    const nextClosed = !c.chat_closed
    await panelApi.post(`/clients/${c.client_id}/chat-toggle`, { chat_enabled: !nextClosed })
    c.chat_closed = nextClosed
    toast.ok(nextClosed ? 'چت مراجع بسته شد.' : 'چت مراجع دوباره باز شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function sendBroadcast() {
  if (!broadcastMsg.value.trim() && !featuredArticleId.value) return
  sendingBroadcast.value = true
  try {
    await panelApi.post('/broadcasts', {
      title: 'پیغام روزانهٔ کلینیک',
      body: broadcastMsg.value.trim() || 'مطلب پیشنهادی امروز را بخوانید.',
      channel: 'app',
      all_active: true,
      featured_article_id: featuredArticleId.value || undefined,
    })
    sentBroadcast.value = true
    broadcastMsg.value = ''
    toast.ok('پیغام روزانه برای همهٔ مراجعان فعال ارسال شد.')
    window.setTimeout(() => (sentBroadcast.value = false), 3500)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sendingBroadcast.value = false
  }
}

function onSearchSubmit() {
  if (!searchQ.value.trim()) return
  router.push({ path: '/programs', query: { q: searchQ.value.trim() } })
}
</script>

<template>
  <div class="dash-wrap">
    <!-- top bar -->
    <header class="top-bar up">
      <div class="top-title">
        <h1>داشبورد</h1>
        <span class="sub">{{ todayLabel }} · وضعیت لحظه‌ای مراجعان</span>
      </div>
      <div class="top-acts">
        <form class="search" @submit.prevent="onSearchSubmit">
          <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#6a776f" stroke-width="2" stroke-linecap="round">
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" />
          </svg>
          <input v-model="searchQ" placeholder="جست‌وجوی مراجع، شماره یا شمارهٔ کاربری" />
        </form>
        <router-link to="/chat" class="icon-btn" aria-label="چت آنلاین">
          <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" />
            <path d="M10 20a2 2 0 0 0 4 0" />
          </svg>
          <span v-if="waitingChats.length" aria-hidden="true" class="red-dot" />
        </router-link>
        <router-link to="/clients/new" class="btn pri" data-testid="dash-new-client">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round">
            <path d="M12 5v14M5 12h14" />
          </svg>
          مراجع جدید
        </router-link>
      </div>
    </header>

    <!-- KPIs (5 cards from AdminDash.dc.html, NO OpenAI/SMS cost cards) -->
    <section aria-label="شاخص‌های امروز" class="kpi-grid">
      <div v-for="(k, idx) in kpiCards" :key="k.title" class="card kpi up" :style="{ animationDelay: `${0.05 * idx}s` }">
        <div class="kpi-top">
          <span class="t">{{ k.title }}</span>
          <i aria-hidden="true" :style="{ color: k.fg, background: k.bg }">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path :d="k.icon" />
            </svg>
          </i>
        </div>
        <span class="v">{{ k.value }}</span>
        <span class="d" :style="{ color: k.dColor }">{{ k.delta }}</span>
      </div>
    </section>

    <!-- 14d chart + today donut -->
    <section class="row-2">
      <div class="card up chart-card" :class="{ 'tip-open': hoverIdx >= 0 }">
        <div class="chart-hdr">
          <div>
            <h2 class="h2">وضعیت ثبت وعدهٔ مراجعان</h2>
            <span class="sub">۱۴ روز اخیر · تعداد مراجع در هر وضعیت</span>
          </div>
          <div class="legend-row">
            <span class="lg"><i style="background: #1f8a5f" />طبق برنامه</span>
            <span class="lg"><i style="background: #d29a1e" />ناقص</span>
            <span class="lg"><i style="background: #c8412f" />بیشتر از سقف</span>
            <span class="lg"><i style="background: #8f9a95" />ثبت نشده</span>
          </div>
        </div>

        <div class="chart-body">
          <div aria-hidden="true" class="y-axis">
            <span>{{ toFaDigits(chartMax) }}</span>
            <span>{{ toFaDigits(Math.round(chartMax / 2)) }}</span>
            <span>۰</span>
          </div>
          <div class="bars-area">
            <div class="bars-plot">
              <div
                v-for="(b, i) in bars"
                :key="i"
                class="col"
                :class="{ hi: hoverIdx === i }"
                :style="{ height: b.h + '%', '--o': hoverIdx === -1 ? 1 : 0.45 }"
                @mouseenter="hoverIdx = i"
                @mouseleave="hoverIdx = -1"
              >
                <span class="seg" :style="{ flex: `${b.ok} 0 0`, background: '#1f8a5f' }" />
                <span class="seg" :style="{ flex: `${b.partial} 0 0`, background: '#d29a1e' }" />
                <span class="seg" :style="{ flex: `${b.over} 0 0`, background: '#c8412f' }" />
                <span class="seg" :style="{ flex: `${b.none} 0 0`, background: '#8f9a95' }" />
                <span
                  v-if="hoverIdx === i"
                  class="tip"
                  :class="{
                    'tip-near-start': i < 2,
                    'tip-near-end': i >= bars.length - 2,
                  }"
                  role="tooltip"
                >
                  <b>{{ b.date }}</b>
                  <span class="r"><span><i style="background: #1f8a5f" />طبق برنامه</span><b>{{ toFaDigits(b.ok) }}</b></span>
                  <span class="r"><span><i style="background: #d29a1e" />ناقص</span><b>{{ toFaDigits(b.partial) }}</b></span>
                  <span class="r"><span><i style="background: #c8412f" />بیشتر از سقف</span><b>{{ toFaDigits(b.over) }}</b></span>
                  <span class="r"><span><i style="background: #8f9a95" />ثبت نشده</span><b>{{ toFaDigits(b.none) }}</b></span>
                </span>
              </div>
            </div>
            <div aria-hidden="true" class="x-axis">
              <span v-for="(b, i) in bars" :key="i">{{ b.day }}</span>
            </div>
          </div>
        </div>
      </div>

      <div class="card up donut-card">
        <div>
          <h2 class="h2">امروز تا این لحظه</h2>
          <span class="sub">{{ formatNumber(donutData.total) }} مراجع فعال</span>
        </div>
        <div class="donut-box">
          <svg width="170" height="170" viewBox="0 0 120 120" style="transform: rotate(-90deg)">
            <circle cx="60" cy="60" r="48" fill="none" stroke="rgb(13 42 33 / 0.06)" stroke-width="16" />
            <circle
              v-for="s in donutData.segments"
              :key="s.name"
              cx="60"
              cy="60"
              r="48"
              fill="none"
              :stroke="s.color"
              stroke-width="16"
              :stroke-dasharray="s.dash"
              :stroke-dashoffset="s.offset"
            />
          </svg>
          <div class="donut-mid">
            <span class="donut-pct">{{ toFaDigits(donutData.okPct) }}٪</span>
            <span class="sub" style="font-size: 11px">طبق برنامه</span>
          </div>
        </div>
        <ul class="donut-list">
          <li v-for="s in donutData.segments" :key="s.name">
            <span class="lg"><i :style="{ background: s.color }" />{{ s.name }}</span>
            <b>{{ formatNumber(s.count) }} <span>نفر</span></b>
          </li>
        </ul>
      </div>
    </section>

    <!-- follow-up table + side column -->
    <section class="row-2 align-start">
      <div class="card up follow-card">
        <div class="follow-hdr">
          <div>
            <h2 class="h2">نیاز به پیگیری</h2>
            <span class="sub">مراجعانی که امروز باید با آن‌ها تماس بگیری</span>
          </div>
          <div class="chips" role="group" aria-label="فیلتر">
            <button type="button" class="chip" :class="{ on: followFilter === 'all' }" @click="followFilter = 'all'">همه</button>
            <button type="button" class="chip" :class="{ on: followFilter === 'missed' }" @click="followFilter = 'missed'">وعدهٔ ثبت‌نشده</button>
            <button type="button" class="chip" :class="{ on: followFilter === 'over' }" @click="followFilter = 'over'">بیشتر از سقف</button>
            <button type="button" class="chip" :class="{ on: followFilter === 'sub' }" @click="followFilter = 'sub'">اشتراک</button>
            <button type="button" class="chip" :class="{ on: followFilter === 'none' }" @click="followFilter = 'none'">بدون ثبت</button>
          </div>
        </div>

        <div class="tbl-wrap">
          <table>
            <thead>
              <tr>
                <th>مراجع</th>
                <th>مشکل</th>
                <th>آخرین فعالیت</th>
                <th>اشتراک</th>
                <th style="text-align: left">اقدام</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!followRows.length">
                <td colspan="5" class="empty-td">{{ loading ? 'در حال بارگذاری…' : 'مراجع نیازمند پیگیری در این دسته وجود ندارد.' }}</td>
              </tr>
              <tr v-for="r in followRows" :key="`${r.client_id}-${r.issue_type}`">
                <td>
                  <router-link :to="`/clients/${r.client_id}`" class="u-cell">
                    <ClientAvatar class="av" :name="r.full_name" :src="r.avatar_url" :size="32" :shape="8" />
                    <span class="u-txt">
                      <b>{{ r.full_name }}</b>
                      <span dir="ltr">{{ r.code }}</span>
                    </span>
                  </router-link>
                </td>
                <td><span class="pill" :style="{ color: r.pFg, background: r.pBg }">{{ r.issue_label }}</span></td>
                <td class="sub">{{ r.last_activity || '—' }}</td>
                <td class="sub" :style="{ fontWeight: 700, color: (r.days_remaining ?? 99) <= 3 ? '#a4321f' : '#4f5d56' }">
                  {{ r.days_remaining != null ? `${toFaDigits(r.days_remaining)} روز مانده` : '—' }}
                </td>
                <td>
                  <span class="acts">
                    <router-link :to="{ path: '/chat', query: { client: String(r.client_id) } }" class="act" :aria-label="`چت با ${r.full_name}`">
                      <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" /></svg>
                    </router-link>
                    <router-link :to="`/clients/${r.client_id}`" class="act" :aria-label="`پروندهٔ ${r.full_name}`">
                      <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h9l4 4v14H6z" /><path d="M9 12h7M9 16h5" /></svg>
                    </router-link>
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- right side column -->
      <div class="side-col">
        <!-- waiting chats -->
        <div class="card up side-card">
          <div class="side-hdr">
            <h2 class="h2">چت‌های منتظر پاسخ</h2>
            <span class="pill" style="color: #8f3f2a; background: rgb(200 65 47 / 0.1)">{{ toFaDigits(waitingChats.length) }} باز</span>
          </div>
          <ul class="li-ul">
            <li v-if="!waitingChats.length" class="sub" style="padding: 12px 0">گفتگوی منتظر پاسخ وجود ندارد.</li>
            <li v-for="(c, i) in waitingChats" :key="c.client_id" class="li">
              <ClientAvatar class="av" :name="c.full_name" :src="c.avatar_url" :size="32" :shape="8" />
              <router-link :to="{ path: '/chat', query: { client: String(c.client_id) } }" class="li-mid">
                <b>{{ c.full_name }}</b>
                <span>{{ c.last_message || '—' }}</span>
              </router-link>
              <span class="li-end">
                <span class="wait-t" :style="{ color: (c.wait_minutes || 0) > 30 ? '#a4321f' : '#6a776f' }">
                  {{ toFaDigits(c.wait_minutes || 0) }} دقیقه منتظر
                </span>
                <button type="button" class="tg" :class="c.chat_closed ? 'closed' : 'open'" @click="toggleChat(c)">
                  {{ c.chat_closed ? 'بسته شد · باز کن' : 'بستن گفتگو' }}
                </button>
              </span>
            </li>
          </ul>
        </div>

        <!-- daily broadcast -->
        <div class="card up side-card">
          <h2 class="h2">پیغام روزانه برای همه</h2>
          <textarea v-model="broadcastMsg" placeholder="مثلاً: امروز دست‌کم ۸ لیوان آب بنوش…" />
          <label for="art" class="art-lbl">مقالهٔ «امروز حتماً بخون»</label>
          <select id="art" v-model="featuredArticleId">
            <option :value="null">بدون تغییر</option>
            <option v-for="a in dash?.published_articles || []" :key="a.id" :value="a.id">{{ a.title }}</option>
          </select>
          <button type="button" class="btn pri" style="justify-content: center" :disabled="sendingBroadcast" @click="sendBroadcast">
            {{ sentBroadcast ? 'برای همهٔ مراجعان فعال فرستاده شد' : sendingBroadcast ? 'در حال ارسال…' : 'ارسال برای همهٔ مراجعان' }}
          </button>
        </div>

        <!-- expiring soon -->
        <div class="card up side-card">
          <h2 class="h2">اشتراک‌های رو به اتمام</h2>
          <ul class="li-ul">
            <li v-if="!expiringSoon.length" class="sub" style="padding: 12px 0">اشتراک رو به اتمامی در ۷ روز آینده نیست.</li>
            <li v-for="s in expiringSoon" :key="s.client_id" class="li">
              <ClientAvatar class="av" :name="s.full_name" :src="s.avatar_url" :size="32" :shape="8" />
              <router-link :to="`/clients/${s.client_id}`" class="li-mid">
                <b>{{ s.full_name }}</b>
                <span>{{ s.package_name || 'برنامه فعال' }}</span>
              </router-link>
              <span
                class="pill"
                :style="{
                  color: s.days_remaining <= 3 ? '#a4321f' : '#7a5a22',
                  background: s.days_remaining <= 3 ? 'rgb(200 65 47 / 0.1)' : 'rgb(201 162 90 / 0.18)',
                }"
              >
                {{ toFaDigits(s.days_remaining) }} روز مانده
              </span>
            </li>
          </ul>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.dash-wrap { display: flex; flex-direction: column; gap: 16px; }
.top-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top-title { display: flex; flex-direction: column; gap: 2px; }
.top-title h1 { margin: 0; font-size: 26px; font-weight: 900; }
.top-acts { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; flex: 1 1 360px; justify-content: flex-end; }
.search { display: flex; align-items: center; gap: 8px; height: 40px; padding: 0 14px; border-radius: 9px; background: rgb(255 255 255 / 0.6); backdrop-filter: blur(14px); border: 1px solid rgb(255 255 255 / 0.8); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.06); flex: 1 1 220px; max-width: 380px; }
.search input { flex: 1; min-width: 0; border: 0; outline: none; background: transparent; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; }
.icon-btn { width: 40px; height: 40px; border-radius: 9px; display: grid; place-items: center; border: 1px solid rgb(255 255 255 / 0.8); color: #0d2a21; background: rgb(255 255 255 / 0.6); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.06); position: relative; text-decoration: none; }
.red-dot { position: absolute; top: 9px; left: 10px; width: 8px; height: 8px; border-radius: 50%; background: #c8412f; border: 2px solid #ffffff; }
.btn { min-height: 40px; padding: 0 16px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font: 800 13px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 10px 22px -10px rgb(15 74 55 / 0.7); }
.btn.pri:disabled { opacity: 0.55; cursor: not-allowed; }
.card { position: relative; border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.72), rgb(255 255 255 / 0.48)); backdrop-filter: blur(22px) saturate(170%); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 1px 2px rgb(13 42 33 / 0.04), 0 18px 40px -26px rgb(13 42 33 / 0.35); min-width: 0; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; color: #0d2a21; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; }
.kpi { display: flex; flex-direction: column; gap: 6px; }
.kpi-top { display: flex; align-items: center; justify-content: space-between; }
.kpi .t { font-size: 12.5px; font-weight: 700; color: #4f5d56; }
.kpi .v { font-size: 30px; font-weight: 900; line-height: 1.15; color: #0d2a21; }
.kpi .d { font-size: 11.5px; font-weight: 700; }
.kpi i { width: 34px; height: 34px; border-radius: 8px; display: grid; place-items: center; }
.row-2 { display: flex; flex-wrap: wrap; gap: 16px; overflow: visible; }
.align-start { align-items: flex-start; }
.chart-card { flex: 2 1 520px; display: flex; flex-direction: column; gap: 14px; overflow: visible; z-index: 1; }
.chart-card.tip-open { z-index: 8; }
.chart-hdr { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 10px; }
.legend-row { display: flex; flex-wrap: wrap; gap: 12px; }
.lg { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: #34433c; }
.lg i { width: 10px; height: 10px; border-radius: 3px; }
.chart-body { display: flex; gap: 10px; overflow: visible; }
.y-axis { display: flex; flex-direction: column; justify-content: space-between; height: 220px; font-size: 10.5px; font-weight: 600; color: #8a968f; text-align: left; }
.bars-area { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; overflow: visible; }
.bars-plot { position: relative; height: 220px; display: flex; align-items: flex-end; gap: 8px; overflow: visible; background: linear-gradient(rgb(13 42 33 / 0.06) 1px, transparent 1px) 0 0 / 100% 50%; border-bottom: 1px solid rgb(13 42 33 / 0.14); }
.col { position: relative; flex: 1 1 0; min-width: 0; height: 100%; display: flex; flex-direction: column-reverse; gap: 2px; cursor: default; z-index: 0; overflow: visible; }
.col.hi { z-index: 2; }
.seg { border-radius: 2px; width: 100%; }
.col.hi .seg { filter: brightness(1.06); }
.col:not(.hi) .seg { opacity: var(--o); }
.tip { position: absolute; bottom: calc(100% + 8px); left: 50%; transform: translateX(-50%); z-index: 40; width: 168px; padding: 10px 12px; border-radius: 8px; background: #0d2a21; color: #ffffff; font-size: 11.5px; font-weight: 600; line-height: 1.9; box-shadow: 0 16px 30px -12px rgb(0 0 0 / 0.5); pointer-events: none; }
.tip.tip-near-start { left: auto; right: auto; inset-inline-start: 0; inset-inline-end: auto; transform: none; }
.tip.tip-near-end { left: auto; right: auto; inset-inline-start: auto; inset-inline-end: 0; transform: none; }
.tip b { font-weight: 900; }
.tip .r { display: flex; justify-content: space-between; gap: 8px; }
.tip .r span { display: inline-flex; align-items: center; gap: 6px; }
.tip .r i { width: 8px; height: 8px; border-radius: 2px; }
.x-axis { display: flex; gap: 8px; font-size: 10.5px; font-weight: 600; color: #8a968f; }
.x-axis span { flex: 1; text-align: center; }
.donut-card { flex: 1 1 280px; display: flex; flex-direction: column; gap: 14px; position: relative; z-index: 0; }
.donut-box { position: relative; width: 170px; height: 170px; align-self: center; }
.donut-mid { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.donut-pct { font-size: 30px; font-weight: 900; }
.donut-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.donut-list li { display: flex; align-items: center; justify-content: space-between; font-size: 13px; }
.donut-list b { font-weight: 900; }
.donut-list b span { font-size: 11px; font-weight: 600; color: #6a776f; }
.follow-card { flex: 2 1 560px; display: flex; flex-direction: column; gap: 12px; }
.follow-hdr { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chip { min-height: 32px; padding: 0 12px; border-radius: 7px; border: 0; cursor: pointer; font: 700 12px/1 Vazirmatn, sans-serif; color: #4f5d56; background: rgb(13 42 33 / 0.05); }
.chip.on { color: #ffffff; background: #0d2a21; }
.tbl-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { font-size: 11.5px; font-weight: 800; color: #6a776f; text-align: right; padding: 8px 10px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
td { padding: 10px; border-bottom: 1px solid rgb(13 42 33 / 0.05); vertical-align: middle; color: #0d2a21; }
tr:last-child td { border-bottom: 0; }
.empty-td { text-align: center; padding: 24px; color: #6a776f; }
.u-cell { display: flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; }
.av { flex: 0 0 auto; }
.u-txt { display: flex; flex-direction: column; gap: 1px; }
.u-txt b { font-weight: 800; }
.u-txt span { font-size: 11px; color: #6a776f; text-align: right; }
.pill { display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; white-space: nowrap; }
.acts { display: flex; gap: 6px; justify-content: flex-end; }
.act { width: 32px; height: 32px; border-radius: 8px; display: grid; place-items: center; color: #14553f; background: rgb(27 110 82 / 0.08); text-decoration: none; }
.act:hover { background: rgb(27 110 82 / 0.16); }
.side-col { flex: 1 1 300px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.side-card { display: flex; flex-direction: column; gap: 10px; }
.side-hdr { display: flex; align-items: center; justify-content: space-between; }
.li-ul { list-style: none; margin: 0; padding: 0; }
.li { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid rgb(13 42 33 / 0.06); }
.li:last-child { border-bottom: 0; }
.li-mid { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; text-decoration: none; color: inherit; }
.li-mid b { font-size: 13px; font-weight: 800; }
.li-mid span { font-size: 11.5px; color: #5d6a63; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.li-end { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.wait-t { font-size: 10.5px; font-weight: 700; }
.tg { min-height: 30px; padding: 0 10px; border-radius: 7px; border: 0; cursor: pointer; font: 800 11.5px/1 Vazirmatn, sans-serif; }
.tg.open { color: #14553f; background: rgb(27 110 82 / 0.1); }
.tg.closed { color: #6a776f; background: rgb(13 42 33 / 0.06); }
.art-lbl { font-size: 12px; font-weight: 800; color: #4f5d56; }
textarea { width: 100%; min-height: 78px; resize: none; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.1); background: #ffffff; padding: 10px 12px; font: 500 13px/1.8 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
select { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.1); background: #ffffff; padding: 0 10px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.up { animation: up 0.55s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes up { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
@media (max-width: 900px) {
  .top-title h1 { font-size: 20px; }
  .top-acts { flex: 1 1 100%; justify-content: stretch; }
  .search { max-width: none; flex: 1 1 100%; }
  .search input { font-size: 16px; }
  .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .kpi .v { font-size: 24px; }
  .chart-card, .donut-card, .follow-card, .side-col { flex: 1 1 100%; }
  .chart-body { gap: 6px; }
  .bars-plot { gap: 4px; height: 180px; }
  .y-axis { height: 180px; font-size: 10px; }
  .tip { width: min(168px, 70vw); z-index: 50; }
  .tbl-wrap { -webkit-overflow-scrolling: touch; margin-inline: -6px; padding-inline: 6px; }
  table { min-width: 560px; }
  textarea, select { font-size: 16px; }
  .btn, .chip, .tg, .act { min-height: 40px; }
  .act { width: 40px; }
}
@media (max-width: 430px) {
  .kpi-grid { grid-template-columns: 1fr 1fr; gap: 8px; }
  .card { padding: 14px; }
  .x-axis { font-size: 9px; gap: 4px; }
}
</style>
