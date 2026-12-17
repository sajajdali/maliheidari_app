<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatNumber, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import PastDayConfirmModal from '../components/PastDayConfirmModal.vue'
import { evaluateLogDay, isPastLogDay, pastDayConfirmCopy } from '../utils/programDay'

interface ManualRow {
  id: number
  name: string
  ingredients: string[]
  unit: string
  recommended_qty: number
  qty: number
  kcal_per_unit: number
  carbs_per_unit: number
  protein_per_unit: number
  fat_per_unit: number
  fiber_per_unit: number
}

const route = useRoute()
const router = useRouter()
const toast = useClientToastStore()

const phase = ref<'input' | 'scan' | 'result'>('input')
const mealSlotId = ref<number | null>(route.query.meal ? Number(route.query.meal) : null)
const mealName = ref('شام')
const day = ref(String(route.query.day || ''))
const today = ref('')
const remainingBefore = ref(640)

const draft = ref('')
const suggestions = ref<Array<{ id: number; name: string; name_fa?: string; kcal?: number; kcal_per_unit?: number }>>([])
const logId = ref<number | null>(null)
const items = ref<ManualRow[]>([])
const confirmRemove = ref<{ id: number; name: string; kcal: number } | null>(null)
const pastDayPrompt = ref<{ title: string; body: string } | null>(null)
const pastDayAcked = ref(false)
const saving = ref(false)
let pendingPastAction: (() => void) | null = null
let searchTimer: number | undefined

onMounted(async () => {
  try {
    const { data } = await clientApi.get('/home/today', { params: day.value ? { day: day.value } : {} })
    day.value = data.day
    today.value = data.today || data.day || ''
    remainingBefore.value = Math.max(0, Number(data.summary?.kcal_remaining ?? 640))
    const meals = data.meals || []
    const matched = meals.find((m: any) => m.id === mealSlotId.value) || meals.find((m: any) => m.state === 'due' || m.state === 'missed') || meals[0]
    if (matched) {
      mealSlotId.value = matched.id
      mealName.value = matched.name
    }
    const gate = evaluateLogDay({
      day: data.day || day.value,
      today: data.today || data.day,
      startsOn: data.program?.starts_on,
      endsOn: data.program?.ends_on,
    })
    if (!gate.canLog) {
      toast.error(gate.title)
      router.replace('/home')
    }
  } catch {}
})

function withPastDayConfirm(action: () => void) {
  if (!isPastLogDay(day.value, today.value) || pastDayAcked.value) {
    action()
    return
  }
  pastDayPrompt.value = pastDayConfirmCopy(day.value)
  pendingPastAction = action
}

function acceptPastDay() {
  pastDayAcked.value = true
  pastDayPrompt.value = null
  const next = pendingPastAction
  pendingPastAction = null
  next?.()
}

function cancelPastDay() {
  pastDayPrompt.value = null
  pendingPastAction = null
}

watch(draft, (val) => {
  if (searchTimer) window.clearTimeout(searchTimer)
  const lastToken = val.split(/\s+و\s+|،|,|\n/).pop()?.trim() || ''
  if (lastToken.length < 2) {
    suggestions.value = []
    return
  }
  searchTimer = window.setTimeout(async () => {
    try {
      const { data } = await clientApi.get('/food-catalog/search', { params: { q: lastToken } })
      suggestions.value = (data.items || data.foods || []).slice(0, 5)
    } catch {
      suggestions.value = []
    }
  }, 240)
})

function pickSuggestion(name: string) {
  const parts = draft.value.split(/\s+و\s+|،|,|\n/)
  parts[parts.length - 1] = name
  draft.value = parts.filter((p) => p.trim()).join(' و ')
  suggestions.value = []
}

async function analyze() {
  if (!draft.value.trim()) return
  withPastDayConfirm(() => {
    void runAnalyze()
  })
}

/** analysis failed (AI unreachable / nothing found) → offer «تحلیل مجدد» instead of a 0-calorie result */
const analysisFailed = ref(false)

async function runAnalyze() {
  phase.value = 'scan'
  analysisFailed.value = false
  try {
    const { data } = await clientApi.post('/food-logs', {
      raw_input: draft.value.trim(),
      program_meal_id: mealSlotId.value,
      day: day.value || undefined,
    })
    const log = data.log || data.food_log || data
    logId.value = log.id
    items.value = (log.items || []).map((it: any, idx: number) => {
      const qty = Math.max(0.5, Number(it.amount ?? it.quantity ?? it.qty ?? 1))
      const rec = Math.max(0.5, Number(it.recommended_qty ?? qty))
      return {
        id: it.id || idx + 1,
        name: String(it.name || it.name_fa || 'غذا'),
        ingredients: Array.isArray(it.ingredients) && it.ingredients.length ? it.ingredients : ['محاسبه بر اساس الگوی غذایی کلینیک'],
        unit: String(it.unit || it.unit_fa || 'کفگیر'),
        recommended_qty: rec,
        qty: rec,
        kcal_per_unit: qty > 0 ? Number(it.kcal || 120) / qty : 120,
        carbs_per_unit: qty > 0 ? Number(it.carbs_g || 0) / qty : 0,
        protein_per_unit: qty > 0 ? Number(it.protein_g || 0) / qty : 0,
        fat_per_unit: qty > 0 ? Number(it.fat_g || 0) / qty : 0,
        fiber_per_unit: qty > 0 ? Number(it.fiber_g || 0) / qty : 0,
      }
    })
    analysisFailed.value = log.status === 'failed' || !items.value.length
    phase.value = 'result'
  } catch (err) {
    toast.error(extractErrorMessage(err))
    phase.value = 'input'
  }
}

function setQty(id: number, delta: number) {
  const row = items.value.find((r) => r.id === id)
  if (!row) return
  row.qty = Math.max(0.5, Math.round((row.qty + delta) * 2) / 2)
}

function askRemove(row: ManualRow) {
  confirmRemove.value = { id: row.id, name: row.name, kcal: Math.round(row.kcal_per_unit * row.qty) }
}

function doRemove() {
  if (!confirmRemove.value) return
  items.value = items.value.filter((x) => x.id !== confirmRemove.value!.id)
  confirmRemove.value = null
  if (!items.value.length) phase.value = 'input'
}

const totals = computed(() => {
  return items.value.reduce(
    (acc, it) => ({
      kcal: acc.kcal + Math.round(it.kcal_per_unit * it.qty),
      c: acc.c + it.carbs_per_unit * it.qty,
      p: acc.p + it.protein_per_unit * it.qty,
      f: acc.f + it.fat_per_unit * it.qty,
      fi: acc.fi + it.fiber_per_unit * it.qty,
    }),
    { kcal: 0, c: 0, p: 0, f: 0, fi: 0 }
  )
})

const leftAfter = computed(() => remainingBefore.value - totals.value.kcal)

async function confirmLog() {
  if (!logId.value || !items.value.length) return
  withPastDayConfirm(() => {
    void runConfirmLog()
  })
}

async function runConfirmLog() {
  if (!logId.value || !items.value.length) return
  saving.value = true
  try {
    await clientApi.post(`/food-logs/${logId.value}/confirm`, {
      title: items.value.map((x) => x.name).join(' و '),
      items: items.value.map((it) => ({
        name: it.name,
        amount: it.qty,
        unit: it.unit,
        kcal: Math.round(it.kcal_per_unit * it.qty),
        protein_g: Math.round(it.protein_per_unit * it.qty * 10) / 10,
        carbs_g: Math.round(it.carbs_per_unit * it.qty * 10) / 10,
        fat_g: Math.round(it.fat_per_unit * it.qty * 10) / 10,
        fiber_g: Math.round(it.fiber_per_unit * it.qty * 10) / 10,
      })),
    })
    toast.ok('وعده با موفقیت ثبت شد.')
    router.replace('/home')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

// each step of this page starts at the top
watch(phase, () => window.scrollTo({ top: 0, behavior: 'smooth' }))
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <div aria-hidden="true" class="glow" />

      <header class="hdr up">
        <router-link to="/home" class="icon-btn" aria-label="بازگشت">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </router-link>
        <h1>{{ phase === 'result' ? 'مقدار مناسب تو' : 'ثبت با نوشتن' }}</h1>
        <span class="meal-pill">{{ mealName }}</span>
      </header>

      <!-- 1. what do you want to eat -->
      <form v-if="phase === 'input'" class="input-form" @submit.prevent="analyze">
        <div class="up intro" style="animation-delay: 0.05s">
          <label for="want">چه می‌خواهی بخوری؟</label>
          <p>فقط اسم غذا را بنویس. ما می‌گوییم چه چیزهایی دارد و چقدر از آن بخوری.</p>
        </div>

        <textarea
          id="want"
          v-model="draft"
          class="big-in up"
          style="animation-delay: 0.1s"
          placeholder="مثلاً املت و نان سنگک"
          data-testid="manual-food-input"
        />

        <!-- inline autocomplete chips under textarea -->
        <div v-if="suggestions.length" class="sugg-row">
          <button v-for="s in suggestions" :key="s.id" type="button" class="sugg-chip" @click="pickSuggestion(s.name || s.name_fa || '')">
            {{ s.name || s.name_fa }}
          </button>
        </div>

        <div class="up hint-row" style="animation-delay: 0.15s">
          <span>چند غذا را با «و» جدا کن.</span>
        </div>

        <div class="glass up cap-card" style="animation-delay: 0.2s">
          <span class="cap-lbl">تا سقف امروز جا داری</span>
          <span class="cap-val">{{ formatNumber(remainingBefore) }} <span>کالری</span></span>
        </div>

        <button type="submit" class="btn-primary" style="flex: 0 0 auto" :disabled="!draft.trim()" data-testid="manual-ask-btn">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="sparkle">
            <path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z" />
          </svg>
          چقدر بخورم؟
        </button>
      </form>

      <!-- 2. analyzing -->
      <div v-if="phase === 'scan'" class="glass scan-card">
        <div class="scan-status">
          <span aria-hidden="true" class="spinner" />
          <span>در حال محاسبهٔ مقدار مناسب برای تو…</span>
        </div>
        <div class="skel" style="width: 70%" />
        <div class="skel" style="width: 90%" />
        <div class="skel" style="height: 54px; border-radius: 16px" />
        <div class="skel" style="width: 60%" />
      </div>

      <!-- 3. recommendation -->
      <div v-if="phase === 'result'" class="result-wrap">
        <section v-if="analysisFailed" class="retry-card" role="alert" data-testid="manual-retry-card">
          <span class="rt-ic" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7" /><path d="M21 4v5h-5" /></svg>
          </span>
          <div class="rt-t">
            <b>تحلیل «{{ draft }}» کامل نشد</b>
            <span>ارتباط با سرویس تحلیل لحظه‌ای قطع شد. یک بار دیگر امتحان کن.</span>
          </div>
          <button type="button" class="rt-btn" data-testid="manual-retry" @click="analyze">تحلیل مجدد</button>
        </section>
        <section v-if="!analysisFailed" aria-labelledby="rec-title" class="rec-sec">
          <div class="rec-hdr">
            <h2 id="rec-title">پیشنهاد ما برای این وعده</h2>
            <span>بر اساس برنامهٔ تو</span>
          </div>
          <div class="rec-list">
            <article v-for="r in items" :key="r.id" class="glass food">
              <div class="food-top">
                <div class="food-head">
                  <span class="f-name">{{ r.name }}</span>
                  <div class="ing" aria-label="مواد تشکیل‌دهنده">
                    <span class="ing-lbl">شامل:</span>
                    <span v-for="(g, i) in r.ingredients" :key="i">{{ g }}</span>
                  </div>
                </div>
                <button type="button" class="del" :aria-label="`حذف ${r.name}`" @click="askRemove(r)">
                  <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
                  </svg>
                </button>
              </div>
              <div class="rec">
                <div class="rec-left">
                  <span class="rec-k">
                    <svg aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="currentColor">
                      <path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z" />
                    </svg>
                    {{
                      r.qty > r.recommended_qty
                        ? `بیشتر از پیشنهاد ما (${toFaDigits(r.recommended_qty)})`
                        : r.qty < r.recommended_qty
                          ? 'کمتر از پیشنهاد ما؛ عالیه'
                          : 'پیشنهاد ما'
                    }}
                  </span>
                  <span class="rec-v">{{ toFaDigits(r.qty) }}<small>{{ r.unit }}</small></span>
                  <span class="rec-kcal" :style="{ color: r.qty > r.recommended_qty ? '#a4321f' : '#14553f' }">
                    ≈ {{ formatNumber(Math.round(r.kcal_per_unit * r.qty)) }} کالری
                  </span>
                </div>
                <div class="step" :aria-label="`تغییر مقدار ${r.name}`">
                  <button type="button" aria-label="بیشتر" @click="setQty(r.id, 0.5)">
                    <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
                  </button>
                  <output>{{ toFaDigits(r.qty) }}</output>
                  <button type="button" aria-label="کمتر" @click="setQty(r.id, -0.5)">
                    <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M5 12h14" /></svg>
                  </button>
                </div>
              </div>
            </article>
          </div>
        </section>

        <section class="glass up sum-card" :class="{ failed: analysisFailed }" aria-label="جمع این وعده">
          <div class="sum-top">
            <span class="sum-lbl">جمع این وعده</span>
            <span class="sum-kcal">{{ formatNumber(totals.kcal) }} <span>کالری</span></span>
          </div>
          <div class="mac-row">
            <span class="mac" style="--c: #d4a24c">کربو <b>{{ toFaDigits(Math.round(totals.c)) }}</b></span>
            <span class="mac" style="--c: #1b6e52">پروتئین <b>{{ toFaDigits(Math.round(totals.p)) }}</b></span>
            <span class="mac" style="--c: #c46d55">چربی <b>{{ toFaDigits(Math.round(totals.f)) }}</b></span>
            <span class="mac" style="--c: #7aa88a">فیبر <b>{{ toFaDigits(Math.round(totals.fi)) }}</b></span>
          </div>
          <div
            aria-live="polite"
            class="verdict-bar"
            :style="{
              background: leftAfter < 0 ? 'rgb(196 109 85 / 0.12)' : 'rgb(27 110 82 / 0.09)',
              color: leftAfter < 0 ? '#8f3f2a' : '#14553f',
            }"
          >
            {{ leftAfter < 0 ? 'با این مقدار ' : 'با این مقدار، بعدش ' }}
            <b>{{ formatNumber(Math.abs(leftAfter)) }}</b>
            {{ leftAfter < 0 ? ' کالری از سقف امروز بیشتر می‌شود.' : ' کالری تا سقف امروز جا داری.' }}
          </div>
          <div class="sum-acts">
            <button v-if="!analysisFailed" type="button" class="btn-primary" :disabled="saving" data-testid="manual-confirm" @click="confirmLog">
              {{ saving ? 'در حال ثبت…' : 'تأیید و ثبت' }}
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                <path d="M5 12.5l4.5 4.5L19 7.5" />
              </svg>
            </button>
            <button type="button" class="btn-ghost" @click="phase = 'input'">تغییر غذا</button>
          </div>
        </section>
      </div>

      <!-- delete confirmation -->
      <div v-if="confirmRemove" class="modal-root">
        <button type="button" class="scrim" aria-label="انصراف" @click="confirmRemove = null" />
        <section role="alertdialog" aria-modal="true" class="confirm">
          <span aria-hidden="true" class="cf-ico">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" />
            </svg>
          </span>
          <h2>«{{ confirmRemove.name }}» از این وعده حذف شود؟</h2>
          <p>{{ formatNumber(confirmRemove.kcal) }} کالری از جمع این وعده کم می‌شود.</p>
          <div class="cf-acts">
            <button type="button" class="cf-del" @click="doRemove">بله، حذف کن</button>
            <button type="button" class="cf-cancel" @click="confirmRemove = null">انصراف</button>
          </div>
        </section>
      </div>

      <PastDayConfirmModal
        v-if="pastDayPrompt"
        :title="pastDayPrompt.title"
        :body="pastDayPrompt.body"
        @confirm="acceptPastDay"
        @cancel="cancelPastDay"
      />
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
  overflow: hidden;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  padding: 20px 16px 18px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.glow {
  position: absolute;
  bottom: -260px;
  left: 50%;
  width: 620px;
  height: 520px;
  margin-left: -310px;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(27 110 82 / 0.14), rgb(27 110 82 / 0));
  pointer-events: none;
}
.glass {
  position: relative;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.9), rgb(255 255 255 / 0.66));
  backdrop-filter: blur(26px) saturate(160%);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04);
}
.hdr { position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between; padding: 0 4px; }
.hdr h1 { margin: 0; font-size: 17px; font-weight: 900; }
.meal-pill {
  height: 32px;
  padding: 0 12px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  font-size: 12px;
  font-weight: 800;
  color: #ffffff;
  background: #0d2a21;
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
  text-decoration: none;
}
.input-form { position: relative; z-index: 1; flex: 1; display: flex; flex-direction: column; gap: 14px; margin: 0; }
.intro { display: flex; flex-direction: column; gap: 4px; padding: 0 4px; }
.intro label { font-size: 22px; font-weight: 900; }
.intro p { margin: 0; font-size: 12.5px; line-height: 1.85; font-weight: 500; color: #4f5d56; }
.big-in {
  width: 100%;
  min-height: 120px;
  resize: none;
  border-radius: 20px;
  border: 1px solid rgb(13 42 33 / 0.1);
  background: #ffffff;
  padding: 16px;
  font: 700 16px/1.8 Vazirmatn, sans-serif;
  color: #0d2a21;
  outline: none;
}
.big-in::placeholder { color: #8a968f; font-weight: 500; }
.big-in:focus { border-color: #1b6e52; box-shadow: 0 0 0 4px rgb(27 110 82 / 0.12); }
.sugg-row { display: flex; flex-wrap: wrap; gap: 6px; }
.sugg-chip {
  border: 1px solid rgb(27 110 82 / 0.2);
  background: rgb(255 255 255 / 0.85);
  color: #14553f;
  border-radius: 999px;
  padding: 5px 12px;
  font: 700 11.5px/1.4 Vazirmatn, sans-serif;
  cursor: pointer;
}
.hint-row { font-size: 11px; font-weight: 700; color: #5d6a63; }
.cap-card {
  margin-top: auto;
  border-radius: 18px;
  padding: 12px 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.cap-lbl { font-size: 12px; font-weight: 700; color: #4f5d56; }
.cap-val { font-size: 18px; font-weight: 900; color: #1b6e52; }
.cap-val span { font-size: 11px; font-weight: 600; color: #5d6a63; }
.btn-primary {
  flex: 1 1 auto;
  height: 54px;
  border: 0;
  border-radius: 18px;
  cursor: pointer;
  font: 700 15px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52 0%, #0f4a37 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 14px 28px -10px rgb(15 74 55 / 0.7);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}
.btn-primary:disabled { opacity: 0.4; cursor: not-allowed; }
.btn-ghost {
  flex: 0 0 auto;
  height: 54px;
  padding: 0 16px;
  border: 1px solid rgb(13 42 33 / 0.1);
  border-radius: 18px;
  cursor: pointer;
  font: 700 13px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
  background: #ffffff;
}
.sparkle { animation: sparkle 2.4s ease-in-out infinite; }
.scan-card { border-radius: 26px; padding: 20px; display: flex; flex-direction: column; gap: 16px; }
.scan-status { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 800; }
.spinner { width: 22px; height: 22px; border-radius: 50%; border: 2.5px solid rgb(27 110 82 / 0.2); border-top-color: #1b6e52; animation: spin 0.9s linear infinite; }
.skel { height: 14px; border-radius: 7px; background: linear-gradient(90deg, rgb(13 42 33 / 0.06), rgb(13 42 33 / 0.12), rgb(13 42 33 / 0.06)); background-size: 200% 100%; animation: skel 1.2s linear infinite; }
.result-wrap { position: relative; z-index: 1; flex: 1; display: flex; flex-direction: column; gap: 12px; }
.rec-sec { flex: 1; display: flex; flex-direction: column; gap: 8px; }
.rec-hdr { display: flex; align-items: baseline; justify-content: space-between; padding: 0 4px; }
.rec-hdr h2 { margin: 0; font-size: 15px; font-weight: 900; }
.rec-hdr span { font-size: 11px; font-weight: 700; color: #5d6a63; }
.rec-list { display: flex; flex-direction: column; gap: 8px; }
.food { border-radius: 22px; padding: 14px; display: flex; flex-direction: column; gap: 10px; animation: up 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
.food-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.food-head { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.f-name { font-size: 16px; font-weight: 900; color: #0d2a21; }
.ing { display: flex; flex-wrap: wrap; gap: 5px; }
.ing span { font-size: 11px; font-weight: 700; color: #4f5d56; background: rgb(13 42 33 / 0.05); padding: 4px 9px; border-radius: 999px; }
.ing .ing-lbl { background: none; padding: 4px 0; color: #6a776f; }
.del { width: 34px; height: 34px; border-radius: 11px; border: 0; cursor: pointer; display: grid; place-items: center; color: #8f3f2a; background: rgb(196 109 85 / 0.08); flex: 0 0 auto; }
.rec { display: flex; align-items: center; justify-content: space-between; gap: 10px; border-radius: 16px; padding: 10px 12px; background: linear-gradient(160deg, rgb(27 110 82 / 0.1), rgb(201 162 90 / 0.1)); border: 1px solid rgb(27 110 82 / 0.15); }
.rec-left { display: flex; flex-direction: column; gap: 2px; }
.rec-k { font-size: 10.5px; font-weight: 800; color: #14553f; display: inline-flex; align-items: center; gap: 4px; }
.rec-v { font-size: 20px; font-weight: 900; color: #0d2a21; }
.rec-v small { font-size: 12px; font-weight: 700; color: #4f5d56; margin-right: 3px; }
.rec-kcal { font-size: 11px; font-weight: 700; }
.step { display: flex; align-items: center; gap: 2px; background: #ffffff; border-radius: 13px; padding: 3px; box-shadow: 0 0 0 1px rgb(13 42 33 / 0.08); }
.step button { width: 32px; height: 32px; border: 0; border-radius: 10px; background: rgb(13 42 33 / 0.05); cursor: pointer; display: grid; place-items: center; color: #0d2a21; }
.step output { min-width: 34px; text-align: center; font: 900 14px/1 Vazirmatn, sans-serif; color: #0d2a21; }
.sum-card { margin-top: auto; border-radius: 32px; padding: 16px 18px; display: flex; flex-direction: column; gap: 10px; }
.sum-top { display: flex; align-items: center; justify-content: space-between; }
.sum-lbl { font-size: 13px; font-weight: 700; color: #4f5d56; }
.sum-kcal { font-size: 24px; font-weight: 900; letter-spacing: -0.02em; }
.sum-kcal span { font-size: 12px; font-weight: 600; color: #5d6a63; }
.mac-row { display: flex; justify-content: space-between; }
.mac { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; color: #4f5d56; }
.mac::before { content: ''; width: 6px; height: 6px; border-radius: 2px; background: var(--c); }
.mac b { color: #0d2a21; font-weight: 800; }
.verdict-bar { border-radius: 14px; padding: 9px 14px; font-size: 12px; font-weight: 600; line-height: 1.7; }
.sum-acts { display: flex; gap: 8px; }
.modal-root { position: fixed; inset: 0; z-index: 55; display: flex; align-items: center; justify-content: center; padding: 24px; }
.scrim { position: absolute; inset: 0; border: 0; padding: 0; cursor: pointer; background: rgb(13 42 33 / 0.38); backdrop-filter: blur(3px); }
.confirm { position: relative; z-index: 2; width: 100%; max-width: 330px; border-radius: 28px; padding: 22px 18px 16px; display: flex; flex-direction: column; align-items: center; gap: 10px; text-align: center; background: #ffffff; box-shadow: 0 40px 80px -30px rgb(0 0 0 / 0.5); }
.cf-ico { width: 52px; height: 52px; border-radius: 18px; display: grid; place-items: center; color: #c8412f; background: rgb(200 65 47 / 0.1); }
.confirm h2 { margin: 0; font-size: 17px; font-weight: 900; }
.confirm p { margin: 0; font-size: 12.5px; line-height: 1.9; font-weight: 500; color: #4f5d56; }
.cf-acts { display: flex; gap: 8px; width: 100%; margin-top: 4px; }
.cf-del { flex: 1; height: 48px; border: 0; border-radius: 15px; cursor: pointer; font: 800 14px/1 Vazirmatn, sans-serif; color: #ffffff; background: linear-gradient(180deg, #d4513d, #b8382a); }
.cf-cancel { flex: 1; height: 48px; border: 1px solid rgb(13 42 33 / 0.1); border-radius: 15px; cursor: pointer; font: 700 14px/1 Vazirmatn, sans-serif; color: #0d2a21; background: #ffffff; }
.up { animation: up 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes up { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
@keyframes skel { from { background-position: 200% 0; } to { background-position: 0 0; } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes sparkle { 0%, 100% { transform: scale(1) rotate(0); } 50% { transform: scale(1.15) rotate(12deg); } }
.retry-card { display: flex; align-items: center; gap: 10px; padding: 14px; border-radius: 18px; border: 1.5px solid rgb(201 150 42 / 0.45); background: #fff8ea; margin-bottom: 12px; }
.rt-ic { width: 40px; height: 40px; flex: 0 0 auto; border-radius: 13px; display: grid; place-items: center; color: #9c6e0e; background: rgb(201 150 42 / 0.16); }
.rt-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.rt-t b { font-size: 13.5px; font-weight: 900; color: #5c3f06; }
.rt-t span { font-size: 11.5px; line-height: 1.8; color: #7a5a1c; }
.rt-btn { flex: 0 0 auto; border: 0; padding: 9px 13px; border-radius: 12px; background: #c9962a; color: #fff; font: inherit; font-size: 12.5px; font-weight: 900; cursor: pointer; }
.sum-card.failed > *:not(:last-child) { display: none; }
</style>
