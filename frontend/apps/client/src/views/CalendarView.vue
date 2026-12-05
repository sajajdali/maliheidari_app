<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import {
  buildJalaliMonthGrid,
  formatJalaliFull,
  formatJalaliShort,
  formatNumber,
  gregorianToJalali,
  toFaDigits,
} from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import ClientTabBar from '../components/ClientTabBar.vue'
import LogDayGatePanel from '../components/LogDayGatePanel.vue'
import { evaluateLogDay } from '../utils/programDay'

const toast = useClientToastStore()

const now = new Date()
const initJ = gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate())

const jYear = ref(initJ.jy)
const jMonth = ref(initJ.jm)
const todayIso = ref('')
const selectedIso = ref('')
const dayMap = ref<Record<string, any>>({})
const kcalTarget = ref(1400)
const programBounds = ref<{ starts_on?: string; ends_on?: string }>({})
const openMealIdx = ref<number | null>(null)
const unreadChat = ref(0)

const grid = computed(() => buildJalaliMonthGrid(jYear.value, jMonth.value))

async function loadMonth() {
  const g = grid.value
  try {
    const { data } = await clientApi.get('/calendar/month', {
      params: { from: g.firstIso, to: g.lastIso },
    })
    todayIso.value = data.today || g.lastIso
    kcalTarget.value = Number(data.program?.daily_kcal || 1400)
    programBounds.value = {
      starts_on: data.program?.starts_on,
      ends_on: data.program?.ends_on,
    }
    const map: Record<string, any> = {}
    for (const d of data.days || []) {
      map[d.day] = d
    }
    dayMap.value = map
    if (!selectedIso.value || !map[selectedIso.value]) {
      selectedIso.value = map[todayIso.value] ? todayIso.value : g.firstIso
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(loadMonth)

function shiftMonth(delta: number) {
  let m = jMonth.value + delta
  let y = jYear.value
  if (m < 1) { m = 12; y-- }
  if (m > 12) { m = 1; y++ }
  jYear.value = y
  jMonth.value = m
  openMealIdx.value = null
  loadMonth()
}

function goToday() {
  jYear.value = initJ.jy
  jMonth.value = initJ.jm
  openMealIdx.value = null
  loadMonth().then(() => {
    if (todayIso.value) selectedIso.value = todayIso.value
  })
}

const monthCounts = computed(() => {
  const counts = { ok: 0, over: 0, partial: 0, none: 0 }
  for (const c of grid.value.cells) {
    if (c.blank || !c.iso) continue
    const st = dayMap.value[c.iso]?.status
    if (st === 'ok') counts.ok++
    else if (st === 'over') counts.over++
    else if (st === 'partial' || st === 'near') counts.partial++
    else if (st === 'none') counts.none++
  }
  return counts
})

const LABELS: Record<string, string> = {
  ok: 'طبق برنامه',
  over: 'بیشتر از سقف',
  partial: 'ثبت ناقص',
  near: 'نزدیک سقف',
  none: 'ثبت نشده',
  today: 'امروز',
  future: 'هنوز نرسیده',
}

const BADGE: Record<string, [string, string]> = {
  ok: ['#14553f', 'rgb(27 110 82 / 0.12)'],
  over: ['#ffffff', '#c8412f'],
  partial: ['#7a5410', 'rgb(217 166 43 / 0.2)'],
  near: ['#7a5410', 'rgb(217 166 43 / 0.2)'],
  none: ['#4f5d56', 'rgb(13 42 33 / 0.08)'],
  today: ['#ffffff', '#0d2a21'],
  future: ['#4f5d56', 'rgb(13 42 33 / 0.06)'],
}

const renderCells = computed(() => {
  return grid.value.cells.map((c, idx) => {
    if (c.blank || !c.iso) {
      return { key: `b-${idx}`, blank: true, num: '', cls: 'cell blank', iso: '', selectable: false }
    }
    const info = dayMap.value[c.iso]
    const isToday = c.iso === todayIso.value
    const rawStatus = info?.status || (todayIso.value && c.iso > todayIso.value ? 'future' : 'none')
    const visualStatus = isToday ? 'today' : rawStatus === 'near' ? 'partial' : rawStatus
    const sel = c.iso === selectedIso.value
    return {
      key: c.iso,
      blank: false,
      num: toFaDigits(c.jDay),
      iso: c.iso,
      selectable: true,
      future: rawStatus === 'future',
      sel,
      cls: `cell ${visualStatus}${sel ? ' sel' : ''}`,
    }
  })
})

const selectedLogGate = computed(() =>
  evaluateLogDay({
    day: selectedIso.value || todayIso.value,
    today: todayIso.value || selectedIso.value,
    startsOn: programBounds.value.starts_on,
    endsOn: programBounds.value.ends_on,
  }),
)

const selectedInfo = computed(() => {
  const iso = selectedIso.value
  const d = dayMap.value[iso]
  const isToday = iso === todayIso.value
  const isFuture = Boolean(todayIso.value && iso > todayIso.value)
  const st = isToday ? 'today' : isFuture ? 'future' : d?.status || 'none'
  const kcal = Math.round(Number(d?.kcal_consumed || 0))
  const target = Number(d?.kcal_target || kcalTarget.value || 1400)
  const diff = Math.abs(target - kcal)
  const logged = Number(d?.meals_logged || 0)
  const expected = Number(d?.meals_expected || 4)
  const canLog = selectedLogGate.value.canLog
  const note =
    st === 'future'
      ? selectedLogGate.value.title
      : !canLog && selectedLogGate.value.reason === 'before_start'
        ? selectedLogGate.value.title
        : !canLog && selectedLogGate.value.reason === 'after_end'
          ? selectedLogGate.value.title
          : st === 'ok'
            ? `${formatNumber(diff)} کالری زیر سقف ماندی؛ عالی بود.`
            : st === 'over'
              ? `${formatNumber(diff)} کالری بیشتر از سقف خوردی.`
              : st === 'partial' || st === 'near'
                ? `فقط ${toFaDigits(logged)} از ${toFaDigits(expected)} وعده ثبت شد؛ حساب این روز کامل نیست.`
                : st === 'today'
                  ? `${formatNumber(Math.max(0, target - kcal))} کالری تا سقف امروز جا داری.`
                  : 'هیچ وعده‌ای ثبت نشد.'
  const meals = (d?.meals || []).map((m: any) => {
    const has = Boolean(m.logged)
    const loggedKcal = Math.round(Number(m.logged_kcal ?? m.kcal_consumed ?? m.kcal ?? 0))
    const stateTxt = has
      ? `${formatNumber(loggedKcal)} کالری`
      : isFuture
        ? 'هنوز نرسیده'
        : isToday
          ? 'هنوز ثبت نشده'
          : 'ثبت نشده'
    return {
      id: m.id,
      name: m.name,
      has,
      kcal: loggedKcal,
      logs: m.logs || [],
      ico: has ? '✓' : '–',
      icoCls: has ? 'mi y' : 'mi n',
      stateTxt,
      subColor: has ? '#4f5d56' : isFuture ? '#6a776f' : '#8f3f2a',
    }
  })
  return {
    iso,
    isToday,
    isFuture,
    canLog,
    st,
    dateLabel: iso ? formatJalaliFull(iso) : '',
    shortLabel: iso ? formatJalaliShort(iso) : '',
    badge: LABELS[st] || 'ثبت نشده',
    badgeColor: (BADGE[st] || BADGE.none)[0],
    badgeBg: (BADGE[st] || BADGE.none)[1],
    kcal: st === 'none' || st === 'future' ? '—' : formatNumber(kcal),
    target: formatNumber(target),
    kcalColor: st === 'over' ? '#c8412f' : '#0d2a21',
    note,
    noteColor:
      st === 'over'
        ? '#c8412f'
        : st === 'partial'
          ? '#8a5a12'
          : st === 'none' || st === 'future' || !canLog
            ? '#6a776f'
            : '#14553f',
    meals,
  }
})

const activeMealSheet = computed(() => {
  if (openMealIdx.value == null) return null
  return selectedInfo.value.meals[openMealIdx.value] || null
})
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <header class="hdr up">
        <router-link to="/home" class="icon-btn" aria-label="بازگشت به خانه">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </router-link>
        <div class="month-nav">
          <button type="button" class="icon-btn sm" aria-label="ماه قبل" @click="shiftMonth(-1)">
            <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
          </button>
          <h1>{{ grid.monthName }} {{ toFaDigits(grid.jy) }}</h1>
          <button type="button" class="icon-btn sm" aria-label="ماه بعد" @click="shiftMonth(1)">
            <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6" /></svg>
          </button>
        </div>
        <button v-if="selectedIso !== todayIso" type="button" class="today-btn" @click="goToday">امروز</button>
        <span v-else style="width: 64px" />
      </header>

      <!-- month stats -->
      <dl class="glass up stats-bar" style="animation-delay: 0.05s">
        <div class="stat"><dd><b style="color: #1b6e52">{{ toFaDigits(monthCounts.ok) }}</b></dd><dt><span><i style="background: #1b6e52" />طبق برنامه</span></dt></div>
        <div class="stat"><dd><b style="color: #c8412f">{{ toFaDigits(monthCounts.over) }}</b></dd><dt><span><i style="background: #c8412f" />بیشتر از سقف</span></dt></div>
        <div class="stat"><dd><b style="color: #b9861d">{{ toFaDigits(monthCounts.partial) }}</b></dd><dt><span><i style="background: #d9a62b" />ناقص</span></dt></div>
        <div class="stat"><dd><b style="color: #6a776f">{{ toFaDigits(monthCounts.none) }}</b></dd><dt><span><i style="background: #b9c2bd" />ثبت نشده</span></dt></div>
      </dl>

      <!-- month grid -->
      <section class="glass up grid-card" :aria-label="`روزهای ${grid.monthName}`" style="animation-delay: 0.1s">
        <div class="wd-row">
          <span class="wd">ش</span><span class="wd">ی</span><span class="wd">د</span><span class="wd">س</span><span class="wd">چ</span><span class="wd">پ</span><span class="wd">ج</span>
        </div>
        <div class="days-grid">
          <button
            v-for="c in renderCells"
            :key="c.key"
            type="button"
            :class="c.cls"
            :disabled="c.blank || !c.selectable"
            @click="!c.blank && c.selectable && (selectedIso = c.iso, openMealIdx = null)"
          >
            {{ c.num }}
          </button>
        </div>
        <div class="legend">
          <span class="lg"><i style="background: rgb(27 110 82 / 0.5)" />طبق برنامه</span>
          <span class="lg"><i style="background: rgb(200 65 47 / 0.5)" />بیشتر از سقف</span>
          <span class="lg"><i style="background: rgb(217 166 43 / 0.6)" />ناقص</span>
          <span class="lg"><i style="box-shadow: inset 0 0 0 1.5px rgb(13 42 33 / 0.3)" />ثبت نشده</span>
        </div>
      </section>

      <!-- day detail -->
      <section class="glass detail-card" aria-live="polite">
        <div class="det-top">
          <h2>{{ selectedInfo.dateLabel }}</h2>
          <span class="badge" :style="{ color: selectedInfo.badgeColor, background: selectedInfo.badgeBg }">{{ selectedInfo.badge }}</span>
        </div>
        <div class="det-kcal">
          <span class="dk-num" :style="{ color: selectedInfo.kcalColor }">{{ selectedInfo.kcal }}</span>
          <span class="dk-cap">از {{ selectedInfo.target }} کالری ·</span>
          <span class="dk-note" :style="{ color: selectedInfo.noteColor }">{{ selectedInfo.note }}</span>
        </div>
        <div class="meals-2x2">
          <button
            v-for="(m, idx) in selectedInfo.meals"
            :key="m.id"
            type="button"
            class="mbtn"
            aria-haspopup="dialog"
            @click="openMealIdx = idx"
          >
            <span :class="m.icoCls" aria-hidden="true">{{ m.ico }}</span>
            <span class="mbtn-txt">
              <span class="mbtn-n">{{ m.name }}</span>
              <span class="mbtn-s" :style="{ color: m.subColor }">{{ m.stateTxt }}</span>
            </span>
          </button>
        </div>
        <router-link
          v-if="selectedInfo.canLog"
          :to="{ path: '/log', query: selectedInfo.iso ? { day: selectedInfo.iso } : {} }"
          class="cta"
          data-testid="calendar-add-food"
        >
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round">
            <path d="M12 5v14M5 12h14" />
          </svg>
          {{ selectedInfo.isToday ? 'ثبت غذا برای امروز' : `ثبت غذا برای ${selectedInfo.shortLabel}` }}
        </router-link>
        <LogDayGatePanel v-else :gate="selectedLogGate" @go-today="goToday" />
      </section>

      <!-- meal detail sheet -->
      <div v-if="activeMealSheet" class="modal-root">
        <button type="button" class="scrim" aria-label="بستن" @click="openMealIdx = null" />
        <section role="dialog" aria-modal="true" class="sheet">
          <span aria-hidden="true" class="handle" />
          <div class="sheet-hdr">
            <div>
              <h2>{{ activeMealSheet.name }}</h2>
              <span :style="{ color: activeMealSheet.has ? '#14553f' : '#8f3f2a' }">{{ selectedInfo.dateLabel }} · {{ activeMealSheet.stateTxt }}</span>
            </div>
            <button type="button" class="icon-btn" aria-label="بستن" @click="openMealIdx = null">
              <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
            </button>
          </div>
          <template v-if="activeMealSheet.has">
            <ul class="f-ul">
              <li v-for="l in activeMealSheet.logs" :key="l.id" class="frow">
                <i aria-hidden="true" />
                <span>{{ l.title }}</span>
                <b>{{ formatNumber(l.total_kcal) }} کالری</b>
              </li>
            </ul>
            <div class="sheet-sum">
              <span>جمع این وعده</span>
              <strong>{{ formatNumber(activeMealSheet.kcal) }} <span>کالری</span></strong>
            </div>
          </template>
          <template v-else-if="selectedInfo.canLog">
            <div class="empty-dash">برای این وعده چیزی ثبت نشده.</div>
            <router-link :to="{ path: '/log', query: { day: selectedInfo.iso, meal: String(activeMealSheet.id) } }" class="cta">
              ثبت {{ activeMealSheet.name }} این روز
            </router-link>
          </template>
          <template v-else>
            <LogDayGatePanel :gate="selectedLogGate" @go-today="openMealIdx = null; goToday()" />
          </template>
        </section>
      </div>

      <ClientTabBar :unread-chat="unreadChat" />
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen {
  position: relative;
  width: 100%;
  max-width: 420px;
  min-height: 100dvh;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  padding: 20px 16px 104px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.glass {
  position: relative;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.86), rgb(255 255 255 / 0.6));
  backdrop-filter: blur(26px) saturate(160%);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04);
}
.hdr { display: flex; align-items: center; justify-content: space-between; padding: 0 4px; }
.month-nav { display: flex; align-items: center; gap: 6px; }
.month-nav h1 { margin: 0; min-width: 96px; text-align: center; font-size: 17px; font-weight: 900; }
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
.icon-btn.sm { width: 36px; height: 36px; border-radius: 11px; }
.today-btn {
  min-width: 64px;
  height: 40px;
  padding: 0 14px;
  border-radius: 13px;
  border: 0;
  cursor: pointer;
  font: 800 13px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: #0d2a21;
  box-shadow: 0 8px 18px -8px rgb(13 42 33 / 0.6);
}
.stats-bar { margin: 0; border-radius: 20px; padding: 10px 4px; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); }
.stat { display: flex; flex-direction: column; align-items: center; gap: 2px; position: relative; }
.stat + .stat::before { content: ''; position: absolute; right: 0; top: 15%; bottom: 15%; width: 1px; background: rgb(13 42 33 / 0.08); }
.stat dd { margin: 0; }
.stat b { font-size: 17px; font-weight: 900; }
.stat span { font-size: 10px; font-weight: 600; color: #5d6a63; display: inline-flex; align-items: center; gap: 4px; }
.stat span i { width: 6px; height: 6px; border-radius: 2px; }
.grid-card { border-radius: 26px; padding: 14px 12px; display: flex; flex-direction: column; gap: 8px; }
.wd-row, .days-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
.wd { font-size: 11px; font-weight: 700; color: #6a776f; text-align: center; }
.cell {
  height: 42px;
  border-radius: 13px;
  border: 0;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  font: 800 14px/1 Vazirmatn, sans-serif;
  background: transparent;
  color: #0d2a21;
  transition: transform 0.15s;
}
.cell:hover:not(:disabled) { transform: scale(1.06); }
.cell.blank { visibility: hidden; }
.cell.ok { background: rgb(27 110 82 / 0.13); color: #14553f; }
.cell.over { background: rgb(200 65 47 / 0.14); color: #a4321f; }
.cell.partial { background: rgb(217 166 43 / 0.18); color: #7a5410; }
.cell.none { background: transparent; color: #6a776f; box-shadow: inset 0 0 0 1.5px rgb(13 42 33 / 0.14); }
.cell.future { color: #a7b0ab; }
.cell.today { box-shadow: inset 0 0 0 2px #0d2a21; }
.cell.sel.ok { background: #1b6e52; color: #ffffff; }
.cell.sel.over { background: #c8412f; color: #ffffff; }
.cell.sel.partial { background: #c9951f; color: #ffffff; }
.cell.sel.none { background: #7d8a83; color: #ffffff; box-shadow: none; }
.cell.sel.today { background: #0d2a21; color: #ffffff; }
.cell.sel.future { background: #7d8a83; color: #ffffff; }
.legend { display: flex; justify-content: center; flex-wrap: wrap; gap: 12px; padding-top: 4px; }
.lg { display: inline-flex; align-items: center; gap: 5px; font-size: 10.5px; font-weight: 600; color: #4f5d56; }
.lg i { width: 9px; height: 9px; border-radius: 3px; }
.detail-card { border-radius: 26px; padding: 14px 16px; display: flex; flex-direction: column; gap: 8px; }
.det-top { display: flex; align-items: center; justify-content: space-between; }
.det-top h2 { margin: 0; font-size: 16px; font-weight: 900; }
.badge { font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 999px; }
.det-kcal { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
.dk-num { font-size: 24px; font-weight: 900; }
.dk-cap { font-size: 12px; font-weight: 600; color: #5d6a63; }
.dk-note { font-size: 12px; font-weight: 700; }
.meals-2x2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; }
.mbtn {
  min-height: 46px;
  border: 0;
  border-radius: 14px;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 10px;
  font-family: Vazirmatn, sans-serif;
  background: rgb(255 255 255 / 0.75);
  box-shadow: 0 0 0 1px rgb(13 42 33 / 0.07);
}
.mi { width: 24px; height: 24px; border-radius: 8px; display: grid; place-items: center; flex: 0 0 auto; font-size: 12px; font-weight: 900; }
.mi.y { color: #ffffff; background: #1b6e52; }
.mi.n { color: #8f3f2a; background: rgb(196 109 85 / 0.14); }
.mbtn-txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; text-align: right; }
.mbtn-n { font-size: 12.5px; font-weight: 800; color: #0d2a21; }
.mbtn-s { font-size: 10.5px; font-weight: 700; }
.cta {
  height: 44px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 800;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  text-decoration: none;
  margin-top: 4px;
}
.modal-root { position: fixed; inset: 0; z-index: 50; display: flex; justify-content: center; align-items: flex-end; }
.scrim { position: absolute; inset: 0; border: 0; padding: 0; cursor: pointer; background: rgb(13 42 33 / 0.38); backdrop-filter: blur(3px); }
.sheet {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 420px;
  border-radius: 34px 34px 0 0;
  padding: 12px 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  background: #ffffff;
  box-shadow: 0 -24px 60px -20px rgb(13 42 33 / 0.4);
}
.handle { align-self: center; width: 40px; height: 5px; border-radius: 999px; background: rgb(13 42 33 / 0.15); }
.sheet-hdr { display: flex; align-items: center; justify-content: space-between; }
.sheet-hdr h2 { margin: 0; font-size: 19px; font-weight: 900; }
.sheet-hdr span { font-size: 12px; font-weight: 700; }
.f-ul { list-style: none; margin: 0; padding: 0; }
.frow { display: flex; align-items: center; gap: 10px; padding: 9px 2px; border-bottom: 1px solid rgb(13 42 33 / 0.06); font-size: 13.5px; }
.frow i { width: 7px; height: 7px; border-radius: 2px; background: #c9a25a; flex: 0 0 auto; }
.frow span { flex: 1; font-weight: 700; }
.frow b { font-weight: 600; color: #5d6a63; font-size: 12px; }
.sheet-sum { display: flex; justify-content: space-between; align-items: baseline; padding-top: 8px; border-top: 1px solid rgb(13 42 33 / 0.08); font-size: 13px; font-weight: 700; color: #4f5d56; }
.sheet-sum strong { font-size: 19px; font-weight: 900; color: #0d2a21; }
.sheet-sum strong span { font-size: 11px; font-weight: 600; color: #5d6a63; }
.empty-dash { border-radius: 18px; border: 1.5px dashed rgb(196 109 85 / 0.4); padding: 20px; text-align: center; font-size: 13px; font-weight: 700; color: #8f3f2a; }
.up { animation: up 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes up { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
</style>
