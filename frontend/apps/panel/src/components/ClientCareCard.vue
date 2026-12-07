<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliInputValue, formatJalaliShort, parseJalaliToIso, toEnDigits, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

/**
 * Client follow-up for secretary / manager:
 *  - جلسات: next/past clinic sessions (shown in the client's app + reminder the day before)
 *  - اندازه‌ها: body circumference per date/area (client sees history + body schematic)
 *  - پیگیری: what the app sent automatically (aftercare, check-ins, day 40, water/walk) + habits
 */
const props = defineProps<{ clientId: number; firstName?: string }>()
const toast = usePanelToastStore()

type Session = { id: number; treatment: string; area: string | null; date: string; time: string; status: string; note: string | null; scheduled_at: string; weight_kg: number | null }
type SReq = { id: number; treatment: string | null; when: string; when_text: string; preferred_date: string | null; time_text: string; note: string | null; created_at: string }
type MeasureDay = { date: string; values: Array<{ id: number; area: string; label: string; value_cm: number }> }
type Area = { key: string; label: string }

const tab = ref<'sessions' | 'sizes' | 'follow'>('sessions')
const loading = ref(true)
const saving = ref(false)
const data = ref<any>(null)

const areas = computed<Area[]>(() => data.value?.areas || [])
const sessions = computed<Session[]>(() => data.value?.sessions || [])
const requests = computed<SReq[]>(() => data.value?.requests || [])
const measurements = computed<MeasureDay[]>(() => data.value?.measurements || [])
const upcoming = computed(() => sessions.value.filter((s) => s.status === 'scheduled' && new Date(s.scheduled_at).getTime() > Date.now() - 2 * 3600e3).sort((a, b) => a.scheduled_at.localeCompare(b.scheduled_at)))
const pastSessions = computed(() => sessions.value.filter((s) => !upcoming.value.includes(s)))

async function load() {
  loading.value = true
  try {
    const { data: d } = await panelApi.get(`/clients/${props.clientId}/care`)
    data.value = d
    waterTarget.value = d.water_target_custom ?? ''
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}
onMounted(load)
watch(() => props.clientId, load)

// ---------- sessions ----------
const todayJ = formatJalaliInputValue(new Date())
const sForm = reactive({ treatment: '', area: '', date: todayJ, time: '17:00', note: '', weight: '' })
const showSessionForm = ref(false)

async function addSession() {
  const iso = parseJalaliToIso(sForm.date)
  const time = toEnDigits(sForm.time.trim())
  if (!sForm.treatment.trim()) return toast.error('نوع درمان را بنویسید.')
  if (!iso) return toast.error('تاریخ را مثل ۱۴۰۵/۰۹/۲۵ وارد کنید.')
  if (!/^\d{1,2}:\d{2}$/.test(time)) return toast.error('ساعت را مثل ۱۷:۰۰ وارد کنید.')
  const w = parseWeight(sForm.weight)
  if (w === false) return toast.error('وزن را مثل ۷۲٫۵ وارد کنید (۲۵ تا ۲۵۰ کیلو).')
  saving.value = true
  try {
    await panelApi.post(`/clients/${props.clientId}/sessions`, {
      treatment: sForm.treatment.trim(),
      area: sForm.area.trim() || null,
      date: iso,
      time: time.padStart(5, '0'),
      note: sForm.note.trim() || null,
      weight_kg: w,
    })
    toast.ok(requests.value.length ? 'جلسه ثبت شد و درخواست مراجع پاسخ گرفت.' : 'جلسه ثبت شد و در اپ مراجع نمایش داده می‌شود.')
    sForm.area = ''
    sForm.note = ''
    sForm.weight = ''
    showSessionForm.value = false
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

/** '' → null (no weight), invalid → false */
function parseWeight(v: string): number | null | false {
  const t = toEnDigits(String(v || '')).replace('٫', '.').replace('/', '.').trim()
  if (!t) return null
  const n = Number(t)
  return Number.isFinite(n) && n >= 25 && n <= 250 ? Math.round(n * 10) / 10 : false
}

// "انجام شد" opens a tiny inline weigh-in row (weight is optional)
const weighFor = ref<number | null>(null)
const weighMode = ref<'done' | 'weight'>('done')
const weighValue = ref('')
function openWeigh(s: Session, mode: 'done' | 'weight') {
  weighFor.value = s.id
  weighMode.value = mode
  weighValue.value = s.weight_kg ? toFaDigits(s.weight_kg) : ''
}
async function confirmWeigh(s: Session) {
  const w = parseWeight(weighValue.value)
  if (w === false) return toast.error('وزن را مثل ۷۲٫۵ وارد کنید (۲۵ تا ۲۵۰ کیلو).')
  if (weighMode.value === 'weight' && w === null) return toast.error('وزن را وارد کنید.')
  const body: Record<string, unknown> = {}
  if (weighMode.value === 'done') body.status = 'done'
  if (w !== null) body.weight_kg = w
  weighFor.value = null
  await setStatus(s, weighMode.value === 'done' ? 'done' : '', body)
}

function scheduleFromRequest(r: SReq) {
  showSessionForm.value = true
  if (r.treatment) sForm.treatment = r.treatment
  if (r.preferred_date) sForm.date = formatJalaliInputValue(new Date(r.preferred_date + 'T12:00:00'))
  sForm.note = ''
}
async function dismissRequest(r: SReq) {
  if (!window.confirm('این درخواست بدون تعیین وقت بسته شود؟')) return
  try {
    await panelApi.post(`/clients/${props.clientId}/session-requests/${r.id}/dismiss`)
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function setStatus(s: Session, status: string, extra: Record<string, unknown> = {}) {
  try {
    const { data: d } = await panelApi.patch(`/clients/${props.clientId}/sessions/${s.id}`, status ? { status, ...extra } : extra)
    if (!status) { toast.ok('وزن جلسه ثبت شد و روی نمودار وزن مراجع هم آمد.'); await load(); return }
    toast.ok(status === 'done' ? (d.aftercare_sent ? 'جلسه انجام شد؛ مراقبت‌های بعد از دستگاه برای مراجع رفت.' : 'جلسه انجام شد.') : 'وضعیت جلسه به‌روز شد.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function removeSession(s: Session) {
  if (!window.confirm(`جلسهٔ «${s.treatment}» در ${formatJalaliShort(s.date)} حذف شود؟`)) return
  try {
    await panelApi.delete(`/clients/${props.clientId}/sessions/${s.id}`)
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function resendAftercare() {
  try {
    const { data: d } = await panelApi.post(`/clients/${props.clientId}/care/aftercare`)
    if (d.ok) toast.ok('مراقبت‌های بعد از دستگاه برای مراجع فرستاده شد.')
    else toast.error('ارسال انجام نشد.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

const statusText: Record<string, string> = { scheduled: 'در انتظار', done: 'انجام شد', cancelled: 'لغو شد', missed: 'نیامد' }

// ---------- sizes ----------
const mDate = ref(todayJ)
const mValues = reactive<Record<string, string>>({})

function fillFromDay(day: MeasureDay) {
  mDate.value = formatJalaliInputValue(day.date)
  for (const a of areas.value) mValues[a.key] = ''
  for (const v of day.values) mValues[v.area] = String(v.value_cm)
}

async function saveSizes() {
  const iso = parseJalaliToIso(mDate.value)
  if (!iso) return toast.error('تاریخ را مثل ۱۴۰۵/۰۹/۱۶ وارد کنید.')
  const values: Record<string, number | null> = {}
  let any = false
  for (const a of areas.value) {
    const raw = toEnDigits(String(mValues[a.key] ?? '').trim()).replace('/', '.')
    if (raw === '') {
      // clear only if this date already had a value
      const had = measurements.value.find((d) => d.date === iso)?.values.some((v) => v.area === a.key)
      if (had) values[a.key] = null
      continue
    }
    const n = Number(raw)
    if (!Number.isFinite(n) || n < 5 || n > 250) return toast.error(`عدد «${a.label}» درست نیست.`)
    values[a.key] = n
    any = true
  }
  if (!any && !Object.keys(values).length) return toast.error('حداقل یک اندازه وارد کنید.')
  saving.value = true
  try {
    await panelApi.post(`/clients/${props.clientId}/measurements`, { date: iso, values })
    toast.ok('اندازه‌ها ثبت شد؛ مراجع در اپ می‌بیند.')
    for (const a of areas.value) mValues[a.key] = ''
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

async function removeSizeDay(day: MeasureDay) {
  if (!window.confirm(`همهٔ اندازه‌های ${formatJalaliShort(day.date)} حذف شود؟`)) return
  try {
    await panelApi.delete(`/clients/${props.clientId}/measurements/${day.date}`)
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

/** change vs. the previous measuring day for the same area */
function deltaFor(dayIdx: number, area: string, value: number): number | null {
  for (let i = dayIdx + 1; i < measurements.value.length; i++) {
    const prev = measurements.value[i].values.find((v) => v.area === area)
    if (prev) return Math.round((value - prev.value_cm) * 10) / 10
  }
  return null
}

// ---------- follow-up ----------
const waterTarget = ref<string | number>('')
async function saveWaterTarget() {
  const raw = toEnDigits(String(waterTarget.value ?? '').trim())
  try {
    const { data: d } = await panelApi.patch(`/clients/${props.clientId}/water-target`, { water_target: raw === '' ? null : Number(raw) })
    toast.ok(`هدف آب: ${toFaDigits(d.water_target)} لیوان در روز`)
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

const answerText: Record<string, string> = { good: 'خوبم 😊', ok: 'معمولی 😐', bad: 'خوب نیستم 😔' }
const quietKinds = new Set(['water', 'walk', 'walk_ask', 'log_meals'])
const showNudges = ref(false)
const timeline = computed(() => (data.value?.timeline || []).filter((r: any) => showNudges.value || !quietKinds.has(r.kind)))

function fmtTime(iso: string | null) {
  if (!iso) return ''
  const d = new Date(iso)
  return toFaDigits(`${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`)
}
</script>

<template>
  <section class="cc card-shell" data-testid="client-care-card">
    <div class="cc-head">
      <div class="cc-t">
        <h2>پیگیری مراجع</h2>
        <span v-if="data?.day_number" class="cc-sub">
          روز {{ toFaDigits(data.day_number) }} برنامه
          <template v-if="data.day_number < data.day40"> · {{ toFaDigits(data.day40 - data.day_number) }} روز تا دعوت ارزیابی (روز {{ toFaDigits(data.day40) }})</template>
        </span>
      </div>
      <div class="cc-tabs" role="tablist">
        <button type="button" role="tab" :class="{ on: tab === 'sessions' }" @click="tab = 'sessions'">جلسات</button>
        <button type="button" role="tab" :class="{ on: tab === 'sizes' }" @click="tab = 'sizes'">اندازه‌ها</button>
        <button type="button" role="tab" :class="{ on: tab === 'follow' }" @click="tab = 'follow'">پیگیری خودکار</button>
      </div>
    </div>

    <p v-if="loading && !data" class="cc-sub">در حال بارگذاری…</p>

    <!-- ===== sessions ===== -->
    <div v-else-if="tab === 'sessions'" class="cc-body">
      <div v-for="r in requests" :key="r.id" class="req-box" data-testid="care-request">
        <div>
          <span class="nb-k">📅 درخواست جلسه از طرف مراجع</span>
          <b>{{ r.treatment || 'نوع درمان: فرقی نمی‌کند' }}</b>
          <span>{{ r.when === 'date' && r.preferred_date ? formatJalaliShort(r.preferred_date) : r.when_text }} · {{ r.time_text }}<template v-if="r.note"> · «{{ r.note }}»</template></span>
        </div>
        <div class="row">
          <button type="button" class="b pri" @click="scheduleFromRequest(r)">تعیین وقت</button>
          <button type="button" class="b gh" @click="dismissRequest(r)">بستن درخواست</button>
        </div>
      </div>

      <div v-if="upcoming.length" class="next-box">
        <span class="nb-k">جلسهٔ بعدی</span>
        <b>{{ upcoming[0].treatment }}{{ upcoming[0].area ? ` – ${upcoming[0].area}` : '' }}</b>
        <span>{{ formatJalaliShort(upcoming[0].date) }} · ساعت {{ toFaDigits(upcoming[0].time) }}</span>
      </div>
      <p v-else class="cc-hint">جلسهٔ بعدی ثبت نشده. بعد از ثبت، در صفحهٔ اول اپ مراجع نمایش داده می‌شود و یک روز قبلش یادآوری می‌رود.</p>

      <div class="row">
        <button type="button" class="b pri" data-testid="care-add-session" @click="showSessionForm = !showSessionForm">{{ showSessionForm ? 'بستن' : '+ ثبت جلسه' }}</button>
        <button type="button" class="b gh" @click="resendAftercare">ارسال مراقبت‌های بعد از دستگاه</button>
      </div>

      <form v-if="showSessionForm" class="s-form" @submit.prevent="addSession">
        <label>
          <span>نوع درمان</span>
          <input v-model="sForm.treatment" list="care-treatments" placeholder="مثلاً کرایولیپولیز" data-testid="care-treatment" />
          <datalist id="care-treatments"><option v-for="t in data?.treatments || []" :key="t" :value="t" /></datalist>
        </label>
        <label>
          <span>ناحیه</span>
          <input v-model="sForm.area" placeholder="مثلاً شکم" />
        </label>
        <label>
          <span>تاریخ</span>
          <input v-model="sForm.date" dir="ltr" placeholder="1405/09/25" data-testid="care-date" />
        </label>
        <label>
          <span>ساعت</span>
          <input v-model="sForm.time" dir="ltr" placeholder="17:00" data-testid="care-time" />
        </label>
        <label>
          <span>وزن (اختیاری، کیلو)</span>
          <input v-model="sForm.weight" dir="ltr" inputmode="decimal" placeholder="72.5" />
        </label>
        <label>
          <span>یادداشت (اختیاری؛ مراجع می‌بیند)</span>
          <input v-model="sForm.note" placeholder="مثلاً ناشتا نباشید" />
        </label>
        <button type="submit" class="b pri wide" :disabled="saving" data-testid="care-save-session">{{ saving ? 'در حال ثبت…' : 'ثبت جلسه' }}</button>
      </form>

      <ul v-if="sessions.length" class="s-list">
        <li v-for="s in [...upcoming, ...pastSessions]" :key="s.id" :class="s.status">
          <div class="s-main">
            <b>{{ s.treatment }}{{ s.area ? ` – ${s.area}` : '' }}</b>
            <span>{{ formatJalaliShort(s.date) }} · {{ toFaDigits(s.time) }}<template v-if="s.weight_kg"> · ⚖️ {{ toFaDigits(s.weight_kg) }} کیلو</template><template v-if="s.note"> · {{ s.note }}</template></span>
          </div>
          <span class="st" :class="s.status">{{ statusText[s.status] || s.status }}</span>
          <div class="s-acts">
            <template v-if="s.status === 'scheduled'">
              <button type="button" class="mini ok" title="انجام شد؛ مراقبت‌ها برای مراجع می‌رود" @click="openWeigh(s, 'done')">انجام شد</button>
              <button type="button" class="mini" @click="setStatus(s, 'missed')">نیامد</button>
              <button type="button" class="mini" @click="setStatus(s, 'cancelled')">لغو</button>
            </template>
            <button v-else-if="s.status === 'done'" type="button" class="mini" @click="openWeigh(s, 'weight')">{{ s.weight_kg ? 'ویرایش وزن' : '+ وزن' }}</button>
            <button type="button" class="mini x" aria-label="حذف جلسه" @click="removeSession(s)">×</button>
          </div>
          <form v-if="weighFor === s.id" class="weigh" @submit.prevent="confirmWeigh(s)">
            <span>{{ weighMode === 'done' ? 'وزن مراجع در این جلسه (اختیاری):' : 'وزن در این جلسه:' }}</span>
            <input v-model="weighValue" dir="ltr" inputmode="decimal" placeholder="72.5" autofocus data-testid="care-weigh" />
            <span>کیلو</span>
            <button type="submit" class="mini ok">{{ weighMode === 'done' ? 'ثبت «انجام شد»' : 'ذخیره' }}</button>
            <button type="button" class="mini" @click="weighFor = null">انصراف</button>
          </form>
        </li>
      </ul>
    </div>

    <!-- ===== sizes ===== -->
    <div v-else-if="tab === 'sizes'" class="cc-body">
      <form class="m-form" @submit.prevent="saveSizes">
        <label class="m-date">
          <span>تاریخ اندازه‌گیری</span>
          <input v-model="mDate" dir="ltr" placeholder="1405/09/16" data-testid="care-m-date" />
        </label>
        <div class="m-grid">
          <label v-for="a in areas" :key="a.key">
            <span>{{ a.label }}</span>
            <span class="m-in"><input v-model="mValues[a.key]" inputmode="decimal" dir="ltr" placeholder="—" :data-testid="`care-m-${a.key}`" /><i>cm</i></span>
          </label>
        </div>
        <button type="submit" class="b pri" :disabled="saving" data-testid="care-save-sizes">{{ saving ? 'در حال ثبت…' : 'ثبت اندازه‌ها' }}</button>
      </form>

      <div v-if="measurements.length" class="m-table-wrap">
        <table class="m-table">
          <thead>
            <tr>
              <th>تاریخ</th>
              <th v-for="a in areas" :key="a.key">{{ a.label }}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="(d, i) in measurements" :key="d.date">
              <td class="dt">{{ formatJalaliShort(d.date) }}</td>
              <td v-for="a in areas" :key="a.key">
                <template v-for="v in d.values.filter((x) => x.area === a.key)" :key="v.id">
                  <b>{{ toFaDigits(v.value_cm) }}</b>
                  <small v-if="deltaFor(i, a.key, v.value_cm) !== null" :class="(deltaFor(i, a.key, v.value_cm) || 0) <= 0 ? 'down' : 'up'" dir="ltr">
                    {{ (deltaFor(i, a.key, v.value_cm) || 0) > 0 ? '+' : '' }}{{ toFaDigits(deltaFor(i, a.key, v.value_cm) || 0) }}
                  </small>
                </template>
              </td>
              <td class="acts">
                <button type="button" class="mini" @click="fillFromDay(d)">ویرایش</button>
                <button type="button" class="mini x" aria-label="حذف" @click="removeSizeDay(d)">×</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="cc-hint">هنوز اندازه‌ای ثبت نشده. اولین اندازه‌گیری، مبنای «پیشرفت از روز اول» در اپ مراجع است.</p>
    </div>

    <!-- ===== follow-up ===== -->
    <div v-else class="cc-body">
      <div class="f-row">
        <label class="wt">
          <span>هدف آب روزانه (لیوان)</span>
          <span class="m-in"><input v-model="waterTarget" inputmode="numeric" dir="ltr" :placeholder="String(data?.water_target || 8)" /><i>لیوان</i></span>
        </label>
        <button type="button" class="b gh" @click="saveWaterTarget">ذخیره</button>
      </div>

      <div v-if="(data?.habits || []).length" class="habits">
        <div v-for="h in data.habits.slice(0, 7)" :key="h.day" class="hb">
          <span class="hd">{{ formatJalaliShort(h.day) }}</span>
          <span class="hw" :class="{ full: h.water_glasses >= h.water_target }">💧 {{ toFaDigits(h.water_glasses) }}/{{ toFaDigits(h.water_target) }}</span>
          <span class="hk">{{ h.walked === true ? '🚶 پیاده‌روی ✓' : h.walked === false ? '🚶 نکرد' : '🚶 —' }}</span>
          <span v-if="h.report_text" class="hr" :class="h.report_tone">{{ h.report_text }}</span>
        </div>
      </div>

      <div class="row-between">
        <b class="tl-t">پیام‌های خودکار ارسال‌شده</b>
        <label class="chk"><input v-model="showNudges" type="checkbox" /> نمایش یادآوری‌های آب و پیاده‌روی</label>
      </div>
      <ul v-if="timeline.length" class="tl">
        <li v-for="r in timeline" :key="r.id">
          <span class="tk" :class="r.kind">{{ r.kind_text }}</span>
          <span class="tt">
            {{ r.title }}
            <em v-if="r.response" :class="r.response">پاسخ: {{ answerText[r.response] }}{{ r.response_note ? ` — ${r.response_note}` : '' }}</em>
            <em v-else-if="r.kind === 'checkin'" class="wait">هنوز پاسخ نداده</em>
          </span>
          <span class="td">{{ formatJalaliShort(r.created_at) }} {{ fmtTime(r.created_at) }}</span>
        </li>
      </ul>
      <p v-else class="cc-hint">هنوز پیام خودکاری برای این مراجع نرفته. تنظیم زمان‌ها و متن‌ها: تنظیمات › پیگیری مراجع.</p>
    </div>
  </section>
</template>

<style scoped>
.cc { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); display: flex; flex-direction: column; gap: 14px; }
.cc-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.cc-t { display: flex; flex-direction: column; gap: 3px; }
.cc-t h2 { margin: 0; font-size: 16px; font-weight: 900; }
.cc-sub { font-size: 12px; font-weight: 700; color: #5d6a63; }
.cc-hint { margin: 0; font-size: 12px; line-height: 1.9; font-weight: 600; color: #5d6a63; }
.cc-tabs { display: inline-flex; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.cc-tabs button { min-height: 34px; padding: 0 12px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.cc-tabs button.on { background: #fff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.cc-body { display: flex; flex-direction: column; gap: 12px; }
.row { display: flex; flex-wrap: wrap; gap: 8px; }
.row-between { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.b { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; }
.b.pri { color: #fff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.b.gh { color: #0d2a21; background: rgb(255 255 255 / 0.8); border: 1px solid rgb(13 42 33 / 0.12); }
.b:disabled { opacity: 0.6; cursor: default; }
.next-box { display: flex; flex-direction: column; gap: 4px; padding: 14px; border-radius: 12px; color: #fff; background: linear-gradient(150deg, #1b6e52, #0b3a2b); }
.next-box .nb-k { font-size: 11px; font-weight: 800; opacity: 0.75; }
.next-box b { font-size: 17px; }
.next-box span:last-child { font-size: 12.5px; font-weight: 700; opacity: 0.9; }
.s-form, .m-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; padding: 12px; border-radius: 12px; background: rgb(255 255 255 / 0.6); border: 1px solid rgb(13 42 33 / 0.07); }
.s-form .wide, .m-form > .b { grid-column: 1 / -1; }
label { display: flex; flex-direction: column; gap: 5px; font-size: 11.5px; font-weight: 800; color: #4f5d56; }
input { min-height: 38px; padding: 0 10px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.14); background: #fff; font: 700 13px Vazirmatn, sans-serif; color: #0d2a21; min-width: 0; }
input:focus { outline: 2px solid rgb(27 110 82 / 0.35); border-color: #1b6e52; }
.m-form { grid-template-columns: 1fr; }
.m-date { max-width: 220px; }
.m-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 8px; }
.m-in { position: relative; display: flex; }
.m-in input { width: 100%; padding-left: 34px; }
.m-in i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-style: normal; font-size: 11px; color: #8a968f; font-weight: 700; }
.s-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.s-list li { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; padding: 10px 12px; border-radius: 11px; background: rgb(255 255 255 / 0.65); border: 1px solid rgb(13 42 33 / 0.06); }
.s-list li.cancelled, .s-list li.missed { opacity: 0.65; }
.s-main { flex: 1 1 200px; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.s-main b { font-size: 13px; }
.s-main span { font-size: 11.5px; color: #5d6a63; font-weight: 600; }
.st { font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 6px; background: #efece5; color: #5d6a63; }
.st.scheduled { background: rgb(201 162 90 / 0.2); color: #7a5a22; }
.st.done { background: rgb(27 110 82 / 0.12); color: #14553f; }
.st.missed, .st.cancelled { background: rgb(200 65 47 / 0.1); color: #a4321f; }
.s-acts { display: flex; gap: 4px; }
.req-box { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 14px; border-radius: 12px; background: #fff7e6; border: 1.5px solid #e8c27a; }
.req-box > div:first-child { display: flex; flex-direction: column; gap: 3px; }
.req-box .nb-k { font-size: 11px; font-weight: 800; color: #9a6a12; }
.req-box b { font-size: 15px; color: #0d2a21; }
.req-box span:last-child { font-size: 12.5px; font-weight: 700; color: #5d6a63; }
.weigh { flex-basis: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding-top: 8px; border-top: 1px dashed rgb(13 42 33 / 0.12); font-size: 12.5px; font-weight: 700; color: #33443c; }
.weigh input { width: 80px; padding: 6px 8px; border-radius: 8px; border: 1px solid rgb(13 42 33 / 0.2); font: inherit; text-align: center; }
.mini { min-height: 28px; padding: 0 9px; border-radius: 7px; border: 1px solid rgb(13 42 33 / 0.12); background: #fff; cursor: pointer; font: 800 11px/1 Vazirmatn, sans-serif; color: #33443c; }
.mini.ok { color: #fff; background: #1b6e52; border-color: #1b6e52; }
.mini.x { font-size: 15px; color: #9aa59f; }
.mini.x:hover { color: #a4321f; background: #f7e2dc; }
.m-table-wrap { overflow-x: auto; }
.m-table { width: 100%; border-collapse: collapse; font-size: 12px; }
.m-table th { text-align: right; font-size: 11px; color: #6a776f; font-weight: 800; padding: 6px 8px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
.m-table td { padding: 8px; border-bottom: 1px solid rgb(13 42 33 / 0.05); white-space: nowrap; }
.m-table td b { font-weight: 900; }
.m-table td small { display: block; margin-top: 2px; font-weight: 800; font-size: 10.5px; text-align: right; }
.m-table td small.down { color: #1b6e52; }
.m-table td small.up { color: #a4321f; }
.m-table td.dt { font-weight: 800; }
.m-table td.acts { display: flex; gap: 4px; justify-content: flex-end; }
.f-row { display: flex; align-items: flex-end; gap: 8px; flex-wrap: wrap; }
.wt { width: 190px; }
.habits { display: flex; flex-direction: column; gap: 5px; }
.hb { display: grid; grid-template-columns: 72px 86px 110px 1fr; gap: 8px; align-items: center; padding: 7px 10px; border-radius: 9px; background: rgb(255 255 255 / 0.6); font-size: 11.5px; font-weight: 700; }
.hd { color: #4f5d56; }
.hw.full { color: #14553f; }
.hr { font-weight: 600; color: #5d6a63; line-height: 1.7; }
.hr.good { color: #14553f; }
.hr.warn { color: #8a5a12; }
.tl-t { font-size: 13px; }
.chk { flex-direction: row; align-items: center; gap: 6px; font-size: 11.5px; }
.chk input { min-height: 0; }
.tl { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; max-height: 340px; overflow: auto; }
.tl li { display: grid; grid-template-columns: 128px 1fr auto; gap: 8px; align-items: center; padding: 7px 10px; border-radius: 9px; background: rgb(255 255 255 / 0.55); font-size: 12px; }
.tk { font-size: 10.5px; font-weight: 800; padding: 3px 7px; border-radius: 6px; background: #efece5; color: #5d6a63; justify-self: start; }
.tk.aftercare, .tk.day40 { background: rgb(27 110 82 / 0.12); color: #14553f; }
.tk.checkin { background: rgb(201 162 90 / 0.2); color: #7a5a22; }
.tt { font-weight: 700; display: flex; flex-direction: column; gap: 2px; }
.tt em { font-style: normal; font-size: 11px; font-weight: 800; }
.tt em.good { color: #14553f; }
.tt em.ok { color: #8a5a12; }
.tt em.bad { color: #a4321f; }
.tt em.wait { color: #8a968f; }
.td { font-size: 10.5px; color: #7a8a82; font-weight: 700; white-space: nowrap; }
@media (max-width: 640px) {
  .hb { grid-template-columns: 1fr 1fr; }
  .hr { grid-column: 1 / -1; }
  .tl li { grid-template-columns: 1fr; }
}
</style>
