<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliFull, formatJalaliShort, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import { goAppBack } from '../utils/navigation'
import BodySchematic from '../components/BodySchematic.vue'
import ClientTabBar from '../components/ClientTabBar.vue'

/** «وزن و اندازه‌ها»: body schematic, tape sizes entered by the secretary, InBody sheets. */
const router = useRouter()
const route = useRoute()
const toast = useClientToastStore()

const loading = ref(true)
const data = ref<any>(null)
const queryTab = (['body', 'sizes', 'inbody'] as const).find((t) => t === route.query.tab)
const tab = ref<'body' | 'sizes' | 'inbody'>(queryTab || 'body')
const ibIdx = ref(0)

onMounted(async () => {
  try {
    const { data: d } = await clientApi.get('/care/progress')
    data.value = d
    // default: InBody analysis when there is one, otherwise «بدن من»
    if (!queryTab) tab.value = (d?.inbody || []).length ? 'inbody' : 'body'
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
})

const body = computed(() => data.value?.body || {})
const progress = computed(() => data.value?.progress || {})
const measurements = computed<any[]>(() => data.value?.measurements || [])
const inbody = computed<any[]>(() => data.value?.inbody || [])

const IB_BENEFITS = [
  { ic: '🔬', t: 'درصد چربی و عضلهٔ واقعی', d: 'نه فقط وزن؛ دقیق می‌فهمی چقدر چربی و چقدر عضله داری.' },
  { ic: '🫀', t: 'چربی احشایی', d: 'خطرناک‌ترین چربیِ دور اندام‌های داخلی را اندازه می‌گیرد.' },
  { ic: '🔥', t: 'متابولیسم پایه (BMR)', d: 'کالری برنامه‌ات دقیقاً بر اساس بدن خودت تنظیم می‌شود.' },
  { ic: '📈', t: 'پیشرفت قابل‌اندازه‌گیری', d: 'هر بار مقایسه می‌کنی چقدر چربی کم و عضله حفظ شده.' },
]
function requestInbody() {
  router.push({ path: '/sessions', query: { request: 'inbody' } })
}

const bmi = computed(() => {
  const h = Number(body.value.height_cm || 0) / 100
  const w = Number(body.value.weight_kg || 0)
  return h && w ? Math.round((w / (h * h)) * 10) / 10 : null
})

function signed(v: number | null | undefined, unit: string) {
  if (v === null || v === undefined) return '—'
  return `${v > 0 ? '+' : v < 0 ? '−' : ''}${toFaDigits(Math.abs(v))} ${unit}`
}

/** per area: first value, latest value, change */
const areaSummary = computed(() => {
  const labels: Record<string, string> = {}
  for (const a of data.value?.areas || []) labels[a.key] = a.label
  const firstSeen: Record<string, number> = {}
  const latest: Record<string, number> = {}
  // measurements are newest-first
  for (const day of [...measurements.value].reverse()) {
    for (const v of day.values) {
      if (firstSeen[v.area] === undefined) firstSeen[v.area] = v.value_cm
      latest[v.area] = v.value_cm
    }
  }
  return Object.keys(latest).map((k) => ({
    key: k,
    label: labels[k] || k,
    first: firstSeen[k],
    latest: latest[k],
    delta: Math.round((latest[k] - firstSeen[k]) * 10) / 10,
  }))
})

const totalCm = computed(() => Math.round(areaSummary.value.reduce((s, a) => s + Math.min(0, a.delta), 0) * 10) / 10)

// InBody analysis
const ib = computed<any>(() => inbody.value[ibIdx.value] || null)
const ibDateLabel = computed(() => (ib.value?.scan_date ? formatJalaliFull(ib.value.scan_date) : ''))
const ibMain = computed<any[]>(() => (ib.value?.metrics || []).filter((m: any) => ['weight', 'fat', 'muscle'].includes(m.key)))
const fatMetric = computed<any>(() => (ib.value?.metrics || []).find((m: any) => m.key === 'fat'))
const fatRange = computed<any>(() => fatMetric.value?.range || null)
const pct = (v: number, max: number) => Math.max(0, Math.min(100, (v / max) * 100))
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen" data-testid="client-progress">
      <header class="hdr">
        <button type="button" class="icon-btn" aria-label="بازگشت" @click="goAppBack(router, '/home')">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
        </button>
        <h1>وزن و اندازه‌ها</h1>
        <span class="icon-btn ghost" aria-hidden="true" />
      </header>

      <div class="tabs" role="tablist">
        <button type="button" role="tab" :class="{ on: tab === 'body' }" @click="tab = 'body'">بدن من</button>
        <button type="button" role="tab" :class="{ on: tab === 'sizes' }" @click="tab = 'sizes'">اندازه‌ها</button>
        <button type="button" role="tab" :class="{ on: tab === 'inbody' }" @click="tab = 'inbody'">تحلیل InBody</button>
      </div>

      <p v-if="loading" class="muted">در حال بارگذاری…</p>

      <!-- body -->
      <template v-else-if="tab === 'body'">
        <section class="body-card">
          <BodySchematic
            :gender="body.gender"
            :height-cm="body.height_cm"
            :weight-kg="body.weight_kg"
            :start-weight-kg="body.start_weight_kg"
            :first="body.first"
            :latest="body.latest"
          />
          <p v-if="!measurements.length" class="muted center est">بعد از اندازه‌گیری دور کمر، شکم، باسن و ران در کلینیک، شکل دقیق‌تر می‌شود و نوار اندازه‌ها روی بدنت نمایش داده می‌شود.</p>
        </section>
        <dl class="stats">
          <div><dt>قد</dt><dd>{{ body.height_cm ? toFaDigits(body.height_cm) : '—' }} <small>سانت</small></dd></div>
          <div><dt>وزن فعلی</dt><dd>{{ body.weight_kg ? toFaDigits(body.weight_kg) : '—' }} <small>کیلو</small></dd></div>
          <div><dt>BMI</dt><dd>{{ bmi ? toFaDigits(bmi) : '—' }}</dd></div>
          <div><dt>درصد چربی</dt><dd>{{ body.pbf ? toFaDigits(body.pbf) : '—' }} <small>٪</small></dd></div>
        </dl>
        <button v-if="!inbody.length" type="button" class="ib-promo" data-testid="inbody-promo" @click="tab = 'inbody'">
          <span aria-hidden="true">🔬</span>
          <div><b>هنوز تحلیل InBody نداری</b><small>درصد چربی، عضله و متابولیسمت را دقیق بسنج · درخواست نوبت</small></div>
          <i aria-hidden="true">‹</i>
        </button>
        <section class="card prog">
          <h2>از روز اول تا امروز</h2>
          <div class="pg-row"><span>وزن</span><b :class="(progress.weight?.delta || 0) < 0 ? 'down' : ''">{{ signed(progress.weight?.delta, 'کیلو') }}</b></div>
          <div class="pg-row"><span>{{ progress.waist?.label || 'دور کمر' }}</span><b :class="(progress.waist?.delta || 0) < 0 ? 'down' : ''">{{ signed(progress.waist?.delta, 'سانت') }}</b></div>
          <div class="pg-row"><span>درصد چربی</span><b :class="(progress.pbf?.delta || 0) < 0 ? 'down' : ''">{{ signed(progress.pbf?.delta, '٪') }}</b></div>
          <div v-if="totalCm < 0" class="pg-row total"><span>مجموع سانت‌های کم‌شده</span><b class="down">{{ toFaDigits(Math.abs(totalCm)) }} سانت</b></div>
        </section>
      </template>

      <!-- sizes -->
      <template v-else-if="tab === 'sizes'">
        <section v-if="areaSummary.length" class="card">
          <h2>خلاصهٔ تغییرات</h2>
          <ul class="area-list">
            <li v-for="a in areaSummary" :key="a.key">
              <span class="al-n">{{ a.label }}</span>
              <span class="al-v">{{ toFaDigits(a.first) }} ← <b>{{ toFaDigits(a.latest) }}</b> سانت</span>
              <span class="al-d" :class="a.delta < 0 ? 'down' : a.delta > 0 ? 'up' : ''">{{ a.delta === 0 ? 'بدون تغییر' : signed(a.delta, '') }}</span>
            </li>
          </ul>
        </section>
        <section v-for="d in measurements" :key="d.date" class="card day">
          <h3>{{ formatJalaliShort(d.date) }}</h3>
          <div class="chips">
            <span v-for="v in d.values" :key="v.id" class="chip">{{ v.label }} <b>{{ toFaDigits(v.value_cm) }}</b></span>
          </div>
        </section>
        <p v-if="!measurements.length" class="empty">هنوز اندازه‌ای ثبت نشده. در جلسهٔ بعدی، منشی کلینیک سایزهایت را اینجا وارد می‌کند.</p>
      </template>

      <!-- InBody analysis (no sheet image) -->
      <template v-else>
        <div v-if="inbody.length > 1" class="ib-dates" role="tablist" aria-label="تاریخ InBody">
          <button v-for="(s, i) in inbody" :key="s.id" type="button" role="tab" :class="{ on: ibIdx === i }" @click="ibIdx = i">
            {{ formatJalaliShort(s.scan_date) }}<small v-if="i === 0">آخرین</small>
          </button>
        </div>

        <template v-if="ib">
          <!-- hero: date + score -->
          <section class="ib-hero" data-testid="inbody-hero">
            <div class="ibh-t">
              <span class="ibh-k">تحلیل InBody</span>
              <b>وضعیت شما در تاریخ {{ ibDateLabel }}</b>
              <span v-if="ib.has_previous" class="ibh-cmp">مقایسه با {{ formatJalaliShort(ib.previous_date) }}</span>
            </div>
            <div v-if="ib.score != null" class="ibh-score" :aria-label="`امتیاز ${ib.score} از ۱۰۰`">
              <svg viewBox="0 0 100 100" aria-hidden="true">
                <circle cx="50" cy="50" r="42" fill="none" stroke="rgb(255 255 255 / 0.16)" stroke-width="9" />
                <circle cx="50" cy="50" r="42" fill="none" stroke="#bff0d6" stroke-width="9" stroke-linecap="round" :stroke-dasharray="`${(Math.min(100, ib.score) / 100) * 263.9} 263.9`" transform="rotate(-90 50 50)" />
              </svg>
              <span class="ibs-n">{{ toFaDigits(ib.score) }}</span>
              <span class="ibs-l">امتیاز شما · {{ ib.score_label }}</span>
            </div>
          </section>

          <!-- the 3 big numbers -->
          <div class="ib-trio">
            <div v-for="m in ibMain" :key="m.key" class="ib-tile" :class="m.status">
              <span class="it-l">{{ m.label }}</span>
              <span class="it-v"><b>{{ toFaDigits(m.value ?? '—') }}</b> {{ m.unit }}</span>
              <span class="it-s"><i aria-hidden="true" />{{ m.status_text }}</span>
              <span v-if="m.delta !== null && m.delta !== 0" class="it-d" :class="m.trend">{{ m.delta > 0 ? '+' : '−' }}{{ toFaDigits(Math.abs(m.delta)) }} {{ m.unit }}</span>
              <span v-else-if="m.extra" class="it-x">{{ m.extra }}</span>
            </div>
          </div>

          <!-- body fat % on a normal-range bar -->
          <section v-if="fatRange" class="card ib-card">
            <div class="ibc-h"><b>درصد چربی بدن</b><span class="pill" :class="fatMetric?.status">{{ fatMetric?.status_text }}</span></div>
            <div class="range">
              <div class="rg-track">
                <span class="rg-ok" :style="{ right: pct(fatRange.min, fatRange.scale_max) + '%', width: pct(fatRange.max - fatRange.min, fatRange.scale_max) + '%' }" />
                <span class="rg-dot" :style="{ right: `calc(${pct(Math.min(fatRange.value, fatRange.scale_max), fatRange.scale_max)}% - 9px)` }"><em>{{ toFaDigits(fatRange.value) }}٪</em></span>
              </div>
              <div class="rg-lbl"><span>۰</span><span :style="{ right: pct(fatRange.min, fatRange.scale_max) + '%' }">{{ toFaDigits(fatRange.min) }}</span><span :style="{ right: pct(fatRange.max, fatRange.scale_max) + '%' }">{{ toFaDigits(fatRange.max) }}</span></div>
              <p class="rg-note">محدودهٔ سبز ({{ toFaDigits(fatRange.min) }} تا {{ toFaDigits(fatRange.max) }}٪) درصد چربی طبیعی است.</p>
            </div>
          </section>

          <!-- visceral fat -->
          <section v-if="ib.visceral?.level != null" class="card ib-card" data-testid="inbody-visceral">
            <div class="ibc-h"><b>چربی احشایی</b><span class="pill" :class="ib.visceral.status">سطح {{ toFaDigits(ib.visceral.level) }} · {{ ib.visceral.label }}</span></div>
            <div class="vis-scale" aria-hidden="true">
              <span v-for="n in 20" :key="n" :class="['vz', n <= 9 ? 'g' : n <= 14 ? 'w' : 'b', { on: n === ib.visceral.level, past: n < ib.visceral.level }]" />
            </div>
            <div class="vis-lbl"><span>۱ تا ۹ طبیعی</span><span>۱۰ تا ۱۴ بالا</span><span>۱۵+ خیلی بالا</span></div>
            <p class="ib-p">{{ ib.visceral.description }}</p>
          </section>

          <!-- body water -->
          <section v-if="ib.water?.liters != null" class="card ib-card water-card">
            <span class="wc-ic" aria-hidden="true">💧</span>
            <div class="wc-t">
              <div class="ibc-h"><b>آب بدن: {{ toFaDigits(ib.water.liters) }} لیتر</b><span class="pill" :class="ib.water.status">{{ ib.water.label }}</span></div>
              <p class="ib-p">{{ ib.water.description }}</p>
            </div>
          </section>

          <!-- goals -->
          <section class="card ib-card">
            <div class="ibc-h"><b>هدف‌های تو</b></div>
            <div class="goals">
              <div v-if="ib.goals.target_weight_kg" class="goal">
                <span class="g-ic" aria-hidden="true">🎯</span>
                <span class="g-l">وزن هدف</span>
                <b>{{ toFaDigits(ib.goals.target_weight_kg) }} <small>کیلو</small></b>
                <span class="g-s">{{ ib.goals.to_target_kg > 0 ? `${toFaDigits(ib.goals.to_target_kg)} کیلو تا هدف` : 'به هدف رسیدی 🎉' }}</span>
              </div>
              <div v-if="ib.goals.protein_g" class="goal">
                <span class="g-ic" aria-hidden="true">🥚</span>
                <span class="g-l">پروتئین روزانه</span>
                <b>{{ toFaDigits(ib.goals.protein_g) }} <small>گرم</small></b>
                <span class="g-s">در وعده‌ها پخش کن</span>
              </div>
            </div>
          </section>

          <!-- muscle deficit + tips -->
          <section v-for="(t, i) in ib.tips" :key="i" class="tip" :class="t.tone">
            <span class="tp-ic" aria-hidden="true">{{ t.icon }}</span>
            <div><b>{{ t.title }}</b><p>{{ t.text }}</p></div>
          </section>
        </template>
        <section v-if="!inbody.length" class="ib-none" data-testid="inbody-empty">
          <div class="ibn-top">
            <span class="ibn-ic" aria-hidden="true">
              <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2.5" width="12" height="19" rx="3" /><path d="M9 6.5h6M9 10h6" /><circle cx="12" cy="15.5" r="2.4" /></svg>
            </span>
            <b>هنوز تحلیل InBody برای شما ثبت نشده</b>
            <p>InBody در چند ثانیه ترکیب بدنت را می‌سنجد تا برنامه‌ات دقیق و شخصی شود.</p>
          </div>
          <ul class="ibn-list">
            <li v-for="b in IB_BENEFITS" :key="b.t">
              <span aria-hidden="true">{{ b.ic }}</span>
              <div><b>{{ b.t }}</b><small>{{ b.d }}</small></div>
            </li>
          </ul>
          <button type="button" class="ibn-cta" data-testid="inbody-request" @click="requestInbody">درخواست نوبت تحلیل InBody</button>
          <small class="ibn-note">درخواستت مستقیم به کلینیک می‌رسد و برای تعیین وقت با تو هماهنگ می‌کنند.</small>
        </section>
      </template>

      <ClientTabBar />
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen { position: relative; width: 100%; max-width: 420px; min-height: 100dvh; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%); padding: 18px 16px 110px; display: flex; flex-direction: column; gap: 12px; box-sizing: border-box; }
.hdr { display: flex; align-items: center; justify-content: space-between; }
.hdr h1 { margin: 0; font-size: 17px; font-weight: 900; }
.icon-btn { width: 40px; height: 40px; border-radius: 12px; border: 0; display: grid; place-items: center; background: rgb(255 255 255 / 0.8); color: #0d2a21; cursor: pointer; box-shadow: 0 0 0 1px rgb(13 42 33 / 0.06); }
.icon-btn.ghost { background: transparent; box-shadow: none; }
.tabs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; padding: 4px; border-radius: 14px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 38px; border: 0; border-radius: 10px; background: transparent; font: 800 12px Vazirmatn, sans-serif; color: #4f5d56; cursor: pointer; }
.tabs button.on { background: #fff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.card { display: flex; flex-direction: column; gap: 10px; padding: 14px; border-radius: 18px; background: rgb(255 255 255 / 0.82); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05), 0 14px 30px -22px rgb(40 34 20 / 0.45); }
.card h2 { margin: 0; font-size: 14px; font-weight: 900; }
.card h3 { margin: 0; font-size: 13px; font-weight: 900; }
.body-card { display: flex; flex-direction: column; gap: 8px; }
.body-card .est { margin: 0; padding: 0 8px; line-height: 1.9; }
.muted { margin: 0; font-size: 12px; color: #6a776f; font-weight: 600; line-height: 1.8; }
.center { text-align: center; padding: 0 10px; }
.stats { margin: 0; display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
.stats > div { display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 10px 4px; border-radius: 14px; background: rgb(255 255 255 / 0.8); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05); }
.stats dt { font-size: 10.5px; font-weight: 700; color: #6a776f; }
.stats dd { margin: 0; font-size: 15px; font-weight: 900; }
.stats small { font-size: 9.5px; color: #6a776f; }
.prog { gap: 8px; }
.pg-row { display: flex; justify-content: space-between; align-items: center; font-size: 13px; font-weight: 700; padding: 6px 0; border-bottom: 1px dashed rgb(13 42 33 / 0.08); }
.pg-row:last-child { border-bottom: 0; }
.pg-row b { font-weight: 900; direction: ltr; }
.pg-row b.down { color: #1b6e52; }
.pg-row.total { color: #0f4a37; }
.area-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.area-list li { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; align-items: center; font-size: 12.5px; padding: 8px 10px; border-radius: 12px; background: #f7f5f0; }
.al-n { font-weight: 800; }
.al-v { font-weight: 600; color: #4f5d56; }
.al-d { font-weight: 900; font-size: 12px; direction: ltr; min-width: 46px; text-align: left; }
.al-d.down { color: #1b6e52; }
.al-d.up { color: #b0573f; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chip { font-size: 11.5px; font-weight: 700; color: #4f5d56; padding: 5px 9px; border-radius: 9px; background: #f3f0e9; }
.chip b { color: #0d2a21; margin-inline-start: 3px; }
.ib-promo { display: flex; align-items: center; gap: 12px; width: 100%; text-align: start; padding: 12px 14px; border-radius: 18px; border: 1px solid rgb(201 162 75 / 0.35); background: linear-gradient(150deg, #fffaf0, #fbf1dc); cursor: pointer; font-family: Vazirmatn, sans-serif; }
.ib-promo > span { font-size: 24px; }
.ib-promo div { flex: 1; display: flex; flex-direction: column; gap: 2px; }
.ib-promo b { font-size: 13px; font-weight: 900; color: #5c4210; }
.ib-promo small { font-size: 11.5px; color: #806a3c; }
.ib-promo i { font-style: normal; font-size: 22px; color: #a8843a; }
.ib-none { display: flex; flex-direction: column; gap: 14px; padding: 20px 16px 18px; border-radius: 22px; background: linear-gradient(165deg, #ffffff 0%, #f1f7f3 100%); border: 1px solid rgb(13 42 33 / 0.08); box-shadow: 0 18px 36px -26px rgb(13 42 33 / 0.45); }
.ibn-top { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 6px; }
.ibn-ic { width: 62px; height: 62px; border-radius: 20px; display: grid; place-items: center; color: #fff; background: radial-gradient(120% 120% at 30% 20%, #2f9b74, #0f4a37); box-shadow: 0 12px 24px -12px rgb(15 74 55 / 0.7); margin-bottom: 4px; }
.ibn-top b { font-size: 15.5px; font-weight: 900; color: #0d2a21; }
.ibn-top p { margin: 0; font-size: 12.5px; line-height: 1.9; color: #5d6a63; }
.ibn-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.ibn-list li { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border-radius: 14px; background: rgb(255 255 255 / 0.85); border: 1px solid rgb(13 42 33 / 0.06); }
.ibn-list li > span { font-size: 20px; line-height: 1.3; }
.ibn-list b { display: block; font-size: 13px; font-weight: 900; color: #16342a; }
.ibn-list small { display: block; font-size: 11.5px; line-height: 1.8; color: #66736c; }
.ibn-cta { height: 50px; border: 0; border-radius: 16px; font: 900 14px Vazirmatn, sans-serif; color: #fff; cursor: pointer; background: linear-gradient(150deg, #1b6e52, #0f4a37); box-shadow: 0 14px 26px -14px rgb(15 74 55 / 0.8); }
.ibn-note { text-align: center; font-size: 11px; color: #7a877f; }
.empty { margin: 8px 0 0; padding: 18px; border-radius: 16px; text-align: center; font-size: 12.5px; line-height: 1.9; font-weight: 600; color: #5d6a63; background: rgb(255 255 255 / 0.6); border: 1px dashed rgb(13 42 33 / 0.14); }
.ib { flex-direction: row; align-items: flex-start; }
.ib-img { width: 84px; height: 110px; flex: 0 0 auto; border: 0; padding: 0; border-radius: 12px; overflow: hidden; background: #eef2ef; cursor: zoom-in; display: grid; place-items: center; text-decoration: none; color: #0f4a37; font-weight: 900; }
.ib-img img { width: 100%; height: 100%; object-fit: cover; object-position: top; }
.ib-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 8px; }
.lnk { align-self: flex-start; border: 0; background: none; padding: 0; font: 800 12px Vazirmatn, sans-serif; color: #1b6e52; cursor: pointer; }
.ib-dates { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; }
.ib-dates button { flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; gap: 1px; min-height: 40px; padding: 4px 14px; border-radius: 12px; border: 1px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.7); font: 800 12px Vazirmatn, sans-serif; color: #33443c; cursor: pointer; }
.ib-dates button small { font-size: 9.5px; font-weight: 700; color: #6a776f; }
.ib-dates button.on { background: #0f4a37; color: #fff; border-color: #0f4a37; }
.ib-dates button.on small { color: rgb(255 255 255 / 0.75); }
.ib-hero { display: flex; align-items: center; gap: 12px; padding: 18px 16px; border-radius: 22px; color: #fff; background: radial-gradient(120% 130% at 90% 0%, #2a8a66, #0b3a2b); box-shadow: 0 22px 44px -24px rgb(11 58 43 / 0.8); }
.ibh-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.ibh-k { font-size: 11px; font-weight: 800; color: rgb(255 255 255 / 0.7); letter-spacing: 0.02em; }
.ibh-t b { font-size: 16px; line-height: 1.6; font-weight: 900; }
.ibh-cmp { font-size: 11px; font-weight: 700; color: rgb(255 255 255 / 0.75); }
.ibh-score { position: relative; width: 96px; flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; }
.ibh-score svg { width: 84px; height: 84px; }
.ibs-n { position: absolute; top: 24px; left: 0; right: 0; text-align: center; font-size: 26px; font-weight: 900; }
.ibs-l { margin-top: 4px; font-size: 10.5px; font-weight: 800; color: rgb(255 255 255 / 0.85); white-space: nowrap; }
.ib-trio { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.ib-tile { display: flex; flex-direction: column; gap: 4px; padding: 12px 10px; border-radius: 16px; background: rgb(255 255 255 / 0.86); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05), 0 12px 26px -20px rgb(40 34 20 / 0.5); border-top: 3px solid #2a8a66; }
.ib-tile.warn { border-top-color: #d4a24c; }
.ib-tile.bad { border-top-color: #c8412f; }
.it-l { font-size: 11px; font-weight: 800; color: #5d6a63; }
.it-v { font-size: 11px; font-weight: 700; color: #5d6a63; }
.it-v b { font-size: 21px; font-weight: 900; color: #0d2a21; }
.it-s { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; font-weight: 800; }
.it-s i { width: 7px; height: 7px; border-radius: 50%; background: #2a8a66; }
.good .it-s { color: #14553f; }
.warn .it-s { color: #8a5a12; }
.warn .it-s i { background: #d4a24c; }
.bad .it-s { color: #a4321f; }
.bad .it-s i { background: #c8412f; }
.it-d, .it-x { font-size: 10.5px; font-weight: 700; color: #6a776f; direction: rtl; }
.it-d.better { color: #14553f; }
.it-d.worse { color: #a4321f; }
.ib-card { gap: 10px; }
.ibc-h { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.ibc-h b { font-size: 14px; font-weight: 900; }
.pill { font-size: 11px; font-weight: 800; padding: 4px 9px; border-radius: 8px; white-space: nowrap; }
.pill.good { color: #14553f; background: rgb(27 110 82 / 0.12); }
.pill.warn { color: #8a5a12; background: rgb(212 162 76 / 0.2); }
.pill.bad { color: #a4321f; background: rgb(200 65 47 / 0.12); }
.ib-p { margin: 0; font-size: 12px; line-height: 2; font-weight: 600; color: #3f5049; }
.range { display: flex; flex-direction: column; gap: 6px; padding-top: 18px; }
.rg-track { position: relative; height: 12px; border-radius: 999px; background: linear-gradient(to left, #e9e3d4, #f3d5c8); }
.rg-ok { position: absolute; top: 0; bottom: 0; border-radius: 999px; background: #8fcfae; }
.rg-dot { position: absolute; top: -3px; width: 18px; height: 18px; border-radius: 50%; background: #0f4a37; border: 3px solid #fff; box-shadow: 0 2px 6px rgb(0 0 0 / 0.25); box-sizing: border-box; }
.rg-dot em { position: absolute; bottom: 20px; left: 50%; transform: translateX(-50%); font-style: normal; font-size: 11px; font-weight: 900; color: #0d2a21; white-space: nowrap; }
.rg-lbl { position: relative; height: 14px; font-size: 10px; font-weight: 700; color: #6a776f; }
.rg-lbl span { position: absolute; transform: translateX(50%); }
.rg-lbl span:first-child { right: 0; transform: none; }
.rg-note { margin: 0; font-size: 11px; font-weight: 600; color: #6a776f; }
.vis-scale { display: grid; grid-template-columns: repeat(20, 1fr); gap: 3px; direction: rtl; }
.vz { height: 14px; border-radius: 4px; opacity: 0.35; }
.vz.g { background: #2a8a66; }
.vz.w { background: #d4a24c; }
.vz.b { background: #c8412f; }
.vz.past { opacity: 0.75; }
.vz.on { opacity: 1; transform: scaleY(1.6); box-shadow: 0 0 0 2px #fff, 0 0 0 3.5px #0d2a21; }
.vis-lbl { display: grid; grid-template-columns: 9fr 5fr 6fr; font-size: 10px; font-weight: 700; color: #6a776f; }
.vis-lbl span:nth-child(2) { text-align: center; }
.vis-lbl span:nth-child(3) { text-align: left; }
.water-card { flex-direction: row; align-items: flex-start; }
.wc-ic { font-size: 26px; }
.wc-t { flex: 1; display: flex; flex-direction: column; gap: 6px; }
.goals { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.goal { display: flex; flex-direction: column; gap: 3px; padding: 12px; border-radius: 14px; background: linear-gradient(160deg, #f4f9f6, #e5f1ea); }
.g-ic { font-size: 20px; }
.g-l { font-size: 11px; font-weight: 800; color: #5d6a63; }
.goal b { font-size: 22px; font-weight: 900; color: #0f4a37; }
.goal b small { font-size: 11px; font-weight: 700; color: #5d6a63; }
.g-s { font-size: 11px; font-weight: 700; color: #3f5049; }
.tip { display: flex; gap: 10px; align-items: flex-start; padding: 14px; border-radius: 16px; }
.tip.warn { background: rgb(212 162 76 / 0.15); color: #5a3f0e; }
.tip.bad { background: rgb(200 65 47 / 0.1); color: #7a2416; }
.tip.good { background: rgb(27 110 82 / 0.1); color: #0f4a37; }
.tp-ic { font-size: 22px; }
.tip b { font-size: 13px; }
.tip p { margin: 3px 0 0; font-size: 12px; line-height: 1.95; font-weight: 600; }
</style>
