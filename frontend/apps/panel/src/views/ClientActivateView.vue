<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { addDaysIso, formatJalaliShort, formatNumber, toEnDigits, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const route = useRoute()
const toast = usePanelToastStore()
const clientId = computed(() => Number(route.params.id))

const client = ref<any>(null)
const latestScan = ref<any>(null)
/** No InBody: numbers estimated from height/weight/age/gender/wrist */
const estimate = ref<any>(null)
const packages = ref<any[]>([])
const diets = ref<any[]>([])

const goal = ref<'loss' | 'gain' | 'maintain'>('loss')
const speed = ref<0 | 1 | 2>(1)
const selectedPkgId = ref<number | null>(null)
const selectedDietId = ref<number | null>(null)
const paidInClinic = ref(true)
const sendSms = ref(true)
const customKcal = ref<number | null>(null)
const customProtein = ref<number | null>(null)
const customCarbs = ref<number | null>(null)
const customFat = ref<number | null>(null)
const customFiber = ref<number | null>(null)
const activating = ref(false)
const done = ref(false)
/** Mobile wizard focus: 0 goal, 1 package, 2 diet, 3 summary */
const mobileStep = ref(0)
const MOBILE_STEPS = ['هدف', 'بسته', 'رژیم', 'فعال‌سازی'] as const

const todayIso = new Date().toISOString().slice(0, 10)

async function load() {
  try {
    const [cRes, pRes, dRes] = await Promise.all([
      panelApi.get(`/clients/${clientId.value}`),
      panelApi.get('/packages'),
      panelApi.get('/diet-templates'),
    ])
    client.value = cRes.data.client
    const scans = cRes.data.client?.inbody_scans || cRes.data.inbody_scans || []
    const wantScan = Number(route.query.scan || 0)
    const fromEstimate = route.query.source === 'estimate'
    latestScan.value = fromEstimate ? null : (wantScan && scans.find((x: any) => x.id === wantScan)) || scans[0] || null
    estimate.value = latestScan.value ? null : cRes.data.body_estimate || null
    // targets the expert approved on the no-device step
    if (estimate.value?.confirmed) {
      customKcal.value = Number(estimate.value.daily_kcal) || null
      customProtein.value = Number(estimate.value.protein_g) || null
      customCarbs.value = Number(estimate.value.carbs_g) || null
      customFat.value = Number(estimate.value.fat_g) || null
      customFiber.value = Number(estimate.value.fiber_g) || null
    }
    packages.value = (pRes.data.packages || []).filter((p: any) => p.is_active !== false && p.active !== false)
    diets.value = (dRes.data.templates || dRes.data.diet_templates || []).filter((d: any) => d.is_active !== false && d.active !== false)
    if (packages.value.length) selectedPkgId.value = packages.value[0].id
    if (diets.value.length) selectedDietId.value = diets.value[0].id
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)

const bmr = computed(() => Number(latestScan.value?.bmr_kcal || estimate.value?.bmr_kcal || 1650))
const ffm = computed(() => Number(latestScan.value?.ffm_kg || latestScan.value?.slm_kg || estimate.value?.ffm_kg || 55))
const curWeight = computed(() => latestScan.value?.weight_kg || estimate.value?.weight_kg || null)
const targetWeight = computed(() => latestScan.value?.target_weight_kg || estimate.value?.target_weight_kg || null)
/** maintenance = the InBody sheet's «Recommended calorie» (no device: estimated maintenance) */
const deviceRecommended = computed(() => Number(latestScan.value?.recommended_kcal || 0) || null)
const tdee = computed(() => deviceRecommended.value || Number(estimate.value?.maintenance_kcal || 0) || Math.round(bmr.value * 1.32))
/** clinic rule: women −300, men −500 */
const isFemale = computed(() => (client.value?.gender || estimate.value?.gender) === 'female')
const lossDeficit = computed(() => (isFemale.value ? 300 : 500))

const speedDeltasGain = [300, 500, 700]

const diffKcal = computed(() => {
  if (goal.value === 'maintain') return 0
  return goal.value === 'loss' ? -lossDeficit.value : speedDeltasGain[speed.value]
})

const dailyKcal = computed(() => customKcal.value ?? Math.max(1100, tdee.value + diffKcal.value))
const proteinG = computed(() => customProtein.value ?? Math.round(ffm.value * 1.6))
const fatG = computed(() => customFat.value ?? Math.round((dailyKcal.value * 0.27) / 9))
const fiberG = computed(() => customFiber.value ?? Math.round((dailyKcal.value / 1000) * 14))
const carbsG = computed(() => customCarbs.value ?? Math.max(40, Math.round((dailyKcal.value - proteinG.value * 4 - fatG.value * 9) / 4)))

const macroTotalKcal = computed(() => Math.max(1, carbsG.value * 4 + proteinG.value * 4 + fatG.value * 9))
const splitPct = computed(() => ({
  c: Math.round((carbsG.value * 400) / macroTotalKcal.value),
  p: Math.round((proteinG.value * 400) / macroTotalKcal.value),
  f: Math.round((fatG.value * 900) / macroTotalKcal.value),
}))

const selectedPkg = computed(() => packages.value.find((p) => p.id === selectedPkgId.value) || packages.value[0] || null)
const selectedDiet = computed(() => diets.value.find((d) => d.id === selectedDietId.value) || diets.value[0] || null)
const endDateIso = computed(() => addDaysIso(todayIso, Number(selectedPkg.value?.duration_days || 30)))

/**
 * New calorie total → every macro follows in proportion (same energy split), fiber 14 g / 1000 kcal.
 * Pure formula, instant, no AI.
 */
function applyKcal(n: number) {
  n = Math.round(Math.min(6000, Math.max(800, n)))
  const old = dailyKcal.value
  if (!old || n === old) {
    customKcal.value = n
    return
  }
  const r = n / old
  const p = proteinG.value * r, c = carbsG.value * r, f = fatG.value * r
  customKcal.value = n
  customProtein.value = Math.round(p)
  customFat.value = Math.round(f)
  // carbs absorb rounding so grams add up to the calories
  customCarbs.value = Math.max(0, Math.round((n - Math.round(p) * 4 - Math.round(f) * 9) / 4)) || Math.round(c)
  customFiber.value = Math.max(5, Math.round((n / 1000) * 14))
}
const kcalFocused = ref(false)
const kcalDraft = ref('')
function onKcalInput(ev: Event) {
  kcalDraft.value = (ev.target as HTMLInputElement).value
  const n = parseInt(toEnDigits(kcalDraft.value).replace(/\D/g, ''), 10)
  if (!Number.isNaN(n) && n >= 800 && n <= 6000) applyKcal(n)
}
function onKcalChange() {
  kcalFocused.value = false
}
/** goal changed → back to the formula (device recommended − deficit) */
watch(goal, () => {
  customKcal.value = customProtein.value = customCarbs.value = customFat.value = customFiber.value = null
})

async function activate() {
  if (!selectedPkg.value || !selectedDiet.value) {
    toast.error('لطفاً بسته و الگوی رژیم را انتخاب کنید.')
    return
  }
  activating.value = true
  try {
    const paceMap = ['slow', 'medium', 'fast'] as const
    await panelApi.post(`/clients/${clientId.value}/programs/activate`, {
      package_id: selectedPkg.value.id,
      diet_template_id: selectedDiet.value.id,
      inbody_scan_id: latestScan.value?.id || undefined,
      goal: goal.value === 'loss' ? 'lose' : goal.value,
      pace: paceMap[speed.value],
      daily_kcal: dailyKcal.value,
      protein_g: proteinG.value,
      carbs_g: carbsG.value,
      fat_g: fatG.value,
      fiber_g: fiberG.value,
      starts_on: todayIso,
      duration_days: Number(selectedPkg.value.duration_days || 30),
      bmr_override_confirmed: dailyKcal.value < bmr.value,
      send_sms: sendSms.value,
    })
    done.value = true
    toast.ok('برنامه با موفقیت فعال شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    activating.value = false
  }
}
</script>

<template>
  <div class="act-wrap">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان › {{ (client?.programs || []).length ? 'مراجعهٔ جدید' : 'مراجع جدید' }} › {{ client?.full_name || '…' }}</span>
        <h1>بسته، رژیم و فعال‌سازی</h1>
      </div>
      <div class="steps flow-steps" aria-label="مراحل">
        <template v-if="!(client?.programs || []).length"><span class="st done"><i>✓</i>اطلاعات</span><span class="sep" /></template>
        <span class="st done"><i>✓</i>دستگاه InBody</span><span class="sep" />
        <span class="st done"><i>✓</i>{{ estimate ? 'محاسبه و تأیید' : 'برگهٔ InBody' }}</span><span class="sep" />
        <span class="st on"><i>{{ (client?.programs || []).length ? '۳' : '۴' }}</i>بسته و فعال‌سازی</span>
      </div>
    </header>

    <nav v-if="!done" class="m-wiz" aria-label="مراحل فعال‌سازی در موبایل">
      <button
        v-for="(label, i) in MOBILE_STEPS"
        :key="label"
        type="button"
        class="m-wiz-i"
        :class="{ on: mobileStep === i, done: mobileStep > i }"
        @click="mobileStep = i"
      >
        <span class="m-wiz-n">{{ mobileStep > i ? '✓' : toFaDigits(i + 1) }}</span>
        <span class="m-wiz-t">{{ label }}</span>
      </button>
    </nav>

    <div v-if="!done" class="layout">
      <div class="col-main">
        <!-- goal -->
        <section class="card up" :class="{ 'm-step-hide': mobileStep !== 0 }">
          <div class="row-between">
            <div>
              <h2 class="h2">هدف مراجع چیست؟</h2>
              <span class="sub">از پرسش‌نامه و InBody آمده؛ می‌توانی عوضش کنی.</span>
            </div>
            <div class="seg" role="radiogroup">
              <button type="button" :class="{ on: goal === 'loss' }" @click="goal = 'loss'; customKcal = null">کاهش وزن</button>
              <button type="button" :class="{ on: goal === 'gain' }" @click="goal = 'gain'; customKcal = null">افزایش وزن</button>
              <button type="button" :class="{ on: goal === 'maintain' }" @click="goal = 'maintain'; customKcal = null">تثبیت وزن</button>
            </div>
          </div>

          <div v-if="goal === 'loss'" class="rule-note">
            کالری کاهش وزن = کالری پیشنهادی {{ deviceRecommended ? 'دستگاه InBody' : 'نگهداری' }} ({{ formatNumber(tdee) }}) − {{ toFaDigits(lossDeficit) }} ({{ isFemale ? 'خانم‌ها ۳۰۰' : 'آقایان ۵۰۰' }})
          </div>
          <div v-if="goal === 'gain'" class="row-between">
            <span class="sub" style="font-weight: 800; color: #34433c">
              {{ goal === 'gain' ? 'می‌خواهد چقدر وزن اضافه کند؟ (کیلو در هفته)' : 'می‌خواهد هفته‌ای چقدر وزن کم کند؟ (کیلو در هفته)' }}
            </span>
            <div class="seg" role="radiogroup">
              <button type="button" :class="{ on: speed === 0 }" @click="speed = 0; customKcal = null">آهسته (۰٫۵)</button>
              <button type="button" :class="{ on: speed === 1 }" @click="speed = 1; customKcal = null">متعادل (۱)</button>
              <button type="button" :class="{ on: speed === 2 }" @click="speed = 2; customKcal = null">سریع (۱٫۵)</button>
            </div>
          </div>

          <div class="chips-row">
            <span class="mchip">وزن فعلی {{ curWeight ? `${toFaDigits(curWeight)} کیلو` : '—' }}</span>
            <span class="mchip">وزن هدف {{ targetWeight ? `${toFaDigits(targetWeight)} کیلو` : '—' }}</span>
            <span class="mchip">BMR {{ formatNumber(bmr) }}</span>
            <span v-if="estimate" class="mchip est-chip" data-testid="estimate-chip">{{ estimate.confirmed ? (estimate.edited ? 'بدون InBody · ویرایش‌شده توسط کارشناس' : 'بدون InBody · تأییدشده') : 'بر اساس اطلاعات بدنی (بدون InBody)' }}</span>
          </div>
          <div class="m-step-nav">
            <span />
            <button type="button" class="btn pri" @click="mobileStep = 1">بعدی · بسته</button>
          </div>
        </section>

        <!-- package -->
        <section class="card up" :class="{ 'm-step-hide': mobileStep !== 1 }">
          <div class="row-between">
            <h2 class="h2">به این مراجع بستهٔ چند ماهه بدهیم؟</h2>
            <router-link to="/packages" class="sub link-green">مدیریت بسته‌ها</router-link>
          </div>
          <div class="pkg-grid" role="radiogroup">
            <button
              v-for="p in packages"
              :key="p.id"
              type="button"
              class="pick"
              :class="{ on: selectedPkgId === p.id }"
              @click="selectedPkgId = p.id"
            >
              <b>{{ p.name || p.name_fa }}</b>
              <span class="sub">{{ toFaDigits(p.duration_days) }} روز</span>
              <span class="price">{{ formatNumber(p.discount_price_toman || p.price_toman) }} تومان</span>
            </button>
          </div>
          <div class="dates-row">
            <span class="sub">شروع: <b style="color: #0d2a21">امروز {{ formatJalaliShort(todayIso) }}</b></span>
            <span class="sub">پایان: <b style="color: #0d2a21">{{ formatJalaliShort(endDateIso) }}</b></span>
            <label class="chk-row"><input v-model="paidInClinic" type="checkbox" /> پرداخت حضوری در کلینیک انجام شد</label>
          </div>
          <div class="m-step-nav">
            <button type="button" class="btn gh" @click="mobileStep = 0">قبلی</button>
            <button type="button" class="btn pri" :disabled="!selectedPkgId" @click="mobileStep = 2">بعدی · رژیم</button>
          </div>
        </section>

        <!-- diet template -->
        <section class="card up" :class="{ 'm-step-hide': mobileStep !== 2 }">
          <div class="row-between">
            <h2 class="h2">چه رژیمی برایش فعال باشد؟</h2>
            <router-link to="/diets" class="sub link-green">مدیریت الگوها</router-link>
          </div>
          <div class="diet-grid" role="radiogroup">
            <button
              v-for="d in diets"
              :key="d.id"
              type="button"
              class="pick"
              :class="{ on: selectedDietId === d.id }"
              @click="selectedDietId = d.id"
            >
              <b>{{ d.name || d.name_fa }}</b>
              <span class="sub">{{ d.description || `${toFaDigits((d.meals || []).length)} وعده در روز` }}</span>
              <span class="chips-row" style="margin-top: 4px">
                <span v-for="(m, j) in d.meals || []" :key="j" class="mchip">
                  <i>{{ toFaDigits(j + 1) }}</i>{{ m.meal_type?.name || m.name_fa || m.name }}
                </span>
              </span>
            </button>
          </div>
          <div class="m-step-nav">
            <button type="button" class="btn gh" @click="mobileStep = 1">قبلی</button>
            <button type="button" class="btn pri" :disabled="!selectedDietId" @click="mobileStep = 3">بعدی · فعال‌سازی</button>
          </div>
        </section>
      </div>

      <!-- sticky system summary -->
      <aside class="card up summary-aside" :class="{ 'm-step-hide': mobileStep !== 3 }" aria-label="خلاصهٔ برنامه">
        <h2 class="h2">پیشنهاد سیستم</h2>
        <div class="sum-lines">
          <div><span class="sub">هدف مراجع</span><b>{{ goal === 'loss' ? 'کاهش وزن' : goal === 'gain' ? 'افزایش وزن' : 'تثبیت وزن' }}</b></div>
          <div><span class="sub">{{ deviceRecommended ? 'کالری پیشنهادی دستگاه (Recommended)' : 'کالری نگهداری (تخمینی)' }}</span><b>{{ formatNumber(tdee) }}</b></div>
          <div>
            <span class="sub">{{ goal === 'loss' ? 'کسری کالری روزانه' : goal === 'gain' ? 'مازاد کالری روزانه' : 'تغییر کالری' }}</span>
            <b :style="{ color: diffKcal < 0 ? '#a4321f' : '#14553f' }">
              {{ diffKcal === 0 ? 'بدون تغییر' : `${diffKcal > 0 ? '+' : '−'}${formatNumber(Math.abs(diffKcal))}` }}
            </b>
          </div>
        </div>

        <div class="fld">
          <label for="kc" class="sub" style="font-weight: 800; color: #34433c">
            {{ goal === 'loss' ? 'کالری کاهش وزن (سقف روزانه)' : goal === 'gain' ? 'کالری افزایش وزن (روزانه)' : 'کالری تثبیت (روزانه)' }}
          </label>
          <div class="kc-row">
            <button type="button" class="kc-step" aria-label="۵۰ کالری کمتر" @click="applyKcal(dailyKcal - 50)">−</button>
            <input
              id="kc"
              class="ni big-kc"
              inputmode="numeric"
              :value="kcalFocused ? kcalDraft : formatNumber(dailyKcal)"
              data-testid="activate-kcal"
              @focus="kcalFocused = true; kcalDraft = String(dailyKcal)"
              @input="onKcalInput"
              @change="onKcalChange"
              @blur="onKcalChange"
            />
            <button type="button" class="kc-step" aria-label="۵۰ کالری بیشتر" @click="applyKcal(dailyKcal + 50)">+</button>
          </div>
          <span class="sub" style="font-size: 11px">با تغییر کالری، کربوهیدرات، پروتئین، چربی و فیبر همان لحظه به همان نسبت عوض می‌شوند.</span>
        </div>

        <div v-if="dailyKcal < bmr" class="warn">کمتر از متابولیسم پایه ({{ formatNumber(bmr) }}) است؛ با احتیاط.</div>

        <span class="sub" style="font-weight: 800; color: #34433c">درشت‌مغذی‌های روزانه</span>
        <div class="mac-grid">
          <div class="mac" style="--c: #d4a24c">
            <span class="lb">کربوهیدرات</span>
            <span class="mac-in"><input class="ni sm-in" :value="carbsG" @input="customCarbs = Number(($event.target as HTMLInputElement).value) || 0" /><span class="sub">گرم</span></span>
            <span class="sub" style="font-size: 11px">باقی کالری</span>
          </div>
          <div class="mac" style="--c: #1b6e52">
            <span class="lb">پروتئین</span>
            <span class="mac-in"><input class="ni sm-in" :value="proteinG" @input="customProtein = Number(($event.target as HTMLInputElement).value) || 0" /><span class="sub">گرم</span></span>
            <span class="sub" style="font-size: 11px">۱٫۶ گرم به ازای توده بدون چربی</span>
          </div>
          <div class="mac" style="--c: #c46d55">
            <span class="lb">چربی</span>
            <span class="mac-in"><input class="ni sm-in" :value="fatG" @input="customFat = Number(($event.target as HTMLInputElement).value) || 0" /><span class="sub">گرم</span></span>
            <span class="sub" style="font-size: 11px">۲۷٪ کالری</span>
          </div>
          <div class="mac" style="--c: #7aa88a">
            <span class="lb">فیبر</span>
            <span class="mac-in"><input class="ni sm-in" :value="fiberG" @input="customFiber = Number(($event.target as HTMLInputElement).value) || 0" /><span class="sub">گرم</span></span>
            <span class="sub" style="font-size: 11px">۱۴ گرم هر ۱۰۰۰ کالری</span>
          </div>
        </div>

        <div aria-hidden="true" class="split-bar">
          <span :style="{ flex: carbsG * 4, background: '#d4a24c' }" />
          <span :style="{ flex: proteinG * 4, background: '#1b6e52' }" />
          <span :style="{ flex: fatG * 9, background: '#c46d55' }" />
        </div>
        <span class="sub" style="font-size: 11px">
          سهم کالری: کربو {{ toFaDigits(splitPct.c) }}٪ · پروتئین {{ toFaDigits(splitPct.p) }}٪ · چربی {{ toFaDigits(splitPct.f) }}٪
        </span>

        <div class="sum-foot">
          <div><span class="sub">بسته</span><b>{{ selectedPkg?.name || selectedPkg?.name_fa || '—' }}</b></div>
          <div><span class="sub">الگوی رژیم</span><b>{{ selectedDiet?.name || selectedDiet?.name_fa || '—' }}</b></div>
          <label class="chk-row"><input v-model="sendSms" type="checkbox" /> پیامک فعال‌سازی برای مراجع ارسال شود</label>
        </div>

        <div class="act-foot">
          <button type="button" class="btn gh m-only-prev" @click="mobileStep = 2">قبلی</button>
          <button type="button" class="btn pri big-btn" :disabled="activating || !selectedPkg || !selectedDiet" data-testid="activate-submit" @click="activate">
            {{ activating ? 'در حال فعال‌سازی…' : 'تأیید و فعال‌سازی برنامه' }}
          </button>
          <router-link :to="`/clients/${clientId}/inbody`" class="btn gh desk-back">مرحلهٔ قبل · InBody</router-link>
        </div>
      </aside>
    </div>

    <!-- success -->
    <section v-else class="card up done-card">
      <span aria-hidden="true" class="ok-box">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
      </span>
      <h2>برنامهٔ {{ client?.full_name }} فعال شد</h2>
      <p class="sub">
        {{ selectedPkg?.name || selectedPkg?.name_fa }} · {{ selectedDiet?.name || selectedDiet?.name_fa }} · روزانه {{ formatNumber(dailyKcal) }} کالری. مراجع به «مراجعان و برنامه‌ها» اضافه شد.
      </p>
      <div class="done-acts">
        <router-link :to="`/clients/${clientId}`" class="btn pri">رفتن به پروندهٔ مراجع</router-link>
        <router-link to="/programs" class="btn gh">فهرست برنامه‌ها</router-link>
      </div>
    </section>
  </div>
</template>

<style scoped>
.est-chip { background: rgb(215 154 43 / 0.14) !important; color: #7a5410 !important; }
.act-wrap { display: flex; flex-direction: column; gap: 16px; }
.top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.steps { display: flex; align-items: center; gap: 10px; }
.st { display: flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 800; color: #8a968f; white-space: nowrap; }
.st i { width: 26px; height: 26px; border-radius: 7px; display: grid; place-items: center; font-style: normal; font-size: 12px; background: rgb(13 42 33 / 0.07); color: #6a776f; }
.st.on { color: #0d2a21; }
.st.on i { background: #0f4a37; color: #ffffff; }
.st.done i { background: #c9a25a; color: #ffffff; }
.sep { width: 40px; height: 2px; background: rgb(13 42 33 / 0.12); border-radius: 2px; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.col-main { flex: 2 1 560px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); display: flex; flex-direction: column; gap: 14px; }
.row-between { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.link-green { color: #14553f; font-weight: 800; text-decoration: none; }
.seg { display: inline-flex; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.seg button { min-height: 36px; padding: 0 14px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.seg button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.chips-row { display: flex; flex-wrap: wrap; gap: 6px; }
.mchip { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; padding: 4px 9px; border-radius: 6px; background: rgb(13 42 33 / 0.06); color: #34433c; }
.mchip i { font-style: normal; width: 16px; height: 16px; border-radius: 4px; display: grid; place-items: center; background: #0f4a37; color: #ffffff; font-size: 10px; }
.pkg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
.diet-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
.pick { border: 1px solid rgb(13 42 33 / 0.1); border-radius: 12px; background: rgb(255 255 255 / 0.75); padding: 14px; cursor: pointer; text-align: right; font-family: Vazirmatn, sans-serif; display: flex; flex-direction: column; gap: 6px; }
.pick.on { background: #ffffff; border-color: #1b6e52; box-shadow: 0 0 0 2px #1b6e52, 0 14px 26px -18px rgb(15 74 55 / 0.6); }
.pick b { font-size: 15px; font-weight: 900; color: #0d2a21; }
.price { font-size: 13px; font-weight: 800; color: #14553f; }
.dates-row { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.chk-row { display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 700; cursor: pointer; }
.chk-row input { width: 17px; height: 17px; accent-color: #1b6e52; }
.summary-aside { flex: 1 1 340px; position: sticky; top: 16px; }
.sum-lines, .sum-foot { display: flex; flex-direction: column; gap: 8px; }
.sum-lines > div, .sum-foot > div { display: flex; justify-content: space-between; font-size: 13px; }
.sum-foot { border-top: 1px solid rgb(13 42 33 / 0.08); padding-top: 12px; }
.fld { display: flex; flex-direction: column; gap: 6px; }
.ni { width: 100%; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.9); padding: 0 12px; font: 900 18px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; text-align: center; }
.big-kc { height: 56px; font-size: 26px; }
.sm-in { height: 38px; font-size: 17px; }
.warn { display: flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 700; padding: 9px 12px; border-radius: 9px; color: #7a5410; background: rgb(210 154 30 / 0.14); }
.mac-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.mac { display: flex; flex-direction: column; gap: 6px; border-radius: 12px; padding: 12px; background: rgb(255 255 255 / 0.6); border: 1px solid rgb(13 42 33 / 0.07); }
.mac .lb { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.mac .lb::before { content: ''; width: 8px; height: 8px; border-radius: 2px; background: var(--c); }
.mac-in { display: flex; align-items: baseline; gap: 4px; }
.split-bar { display: flex; height: 8px; border-radius: 4px; overflow: hidden; gap: 2px; }
.btn { min-height: 40px; padding: 0 16px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 13px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 10px 22px -12px rgb(15 74 55 / 0.8); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.big-btn { min-height: 50px; font-size: 15px; }
.done-card { align-self: center; max-width: 560px; width: 100%; margin-top: 40px; align-items: center; text-align: center; padding: 36px; }
.ok-box { width: 84px; height: 84px; border-radius: 22px; display: grid; place-items: center; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.done-card h2 { margin: 0; font-size: 22px; font-weight: 900; }
.done-acts { display: flex; gap: 8px; margin-top: 6px; }
.m-wiz, .m-step-nav, .m-only-prev { display: none; }
.act-foot { display: flex; flex-direction: column; gap: 8px; }
.m-step-hide { display: flex; } /* desktop: always show; overridden on mobile */
@media (max-width: 900px) {
  .top h1 { font-size: 20px; }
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
    grid-template-columns: repeat(4, minmax(0, 1fr));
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
    padding-top: 4px;
  }
  .m-step-nav .btn { flex: 1; min-height: 44px; }
  .m-only-prev { display: inline-flex; flex: 1; min-height: 44px; }
  .desk-back { display: none; }
  .act-foot { flex-direction: row; flex-wrap: wrap; }
  .act-foot .big-btn { flex: 2 1 160px; }
  .layout { flex-direction: column; }
  .col-main, .summary-aside { flex: 1 1 auto; width: 100%; position: static; }
  .row-between { flex-direction: column; align-items: stretch; }
  .seg { width: 100%; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .seg button { min-height: 44px; padding: 0 8px; font-size: 12px; }
  .pkg-grid { grid-template-columns: 1fr 1fr; }
  .diet-grid { grid-template-columns: 1fr; }
  .mac-grid { grid-template-columns: 1fr 1fr; }
  .ni { font-size: 16px; }
  .big-btn { width: 100%; min-height: 52px; }
  .done-acts { width: 100%; flex-direction: column; }
  .done-acts .btn { width: 100%; min-height: 44px; }
  .done-card { margin-top: 16px; padding: 22px 16px; }
}
@media (max-width: 430px) {
  .pkg-grid { grid-template-columns: 1fr; }
  .mac-grid { grid-template-columns: 1fr; }
  .m-wiz-t { font-size: 10.5px; }
}
.rule-note { padding: 9px 12px; border-radius: 12px; background: rgb(201 162 90 / 0.13); color: #6b4f1d; font-size: 12.5px; font-weight: 800; line-height: 1.9; }
.kc-row { display: flex; align-items: center; gap: 8px; }
.kc-row .big-kc { flex: 1; min-width: 0; }
.kc-step { width: 44px; height: 44px; flex: 0 0 auto; border-radius: 12px; border: 1px solid rgb(13 42 33 / 0.12); background: #fff; font: inherit; font-size: 22px; font-weight: 900; color: #0f4a37; cursor: pointer; }
.kc-step:hover { background: rgb(27 110 82 / 0.08); }
</style>
