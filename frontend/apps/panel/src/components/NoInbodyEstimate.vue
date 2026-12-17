<script setup lang="ts">
/**
 * «تحلیل InBody ندارم» — the client has no InBody sheet.
 * First time: gender, age, height, wrist + today's weight. Later visits: only today's weight.
 * Server returns BMR, suggested calories and macros; staff confirms and goes on to activation.
 */
import { computed, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliInputValue, parseJalaliToIso, toEnDigits, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const props = defineProps<{ clientId: number; client: any }>()
const emit = defineEmits<{ (e: 'cancel'): void }>()
const router = useRouter()
const toast = usePanelToastStore()

const profile = computed(() => props.client?.body_profile || {})
const editing = ref(!profile.value.complete)
const saving = ref(false)
const result = ref<any>(null)
const weightUsed = ref<number | null>(null)
/** editable targets (expert can change before confirming) */
const tgt = reactive({ bmr_kcal: '', maintenance_kcal: '', daily_kcal: '', protein_g: '', carbs_g: '', fat_g: '', fiber_g: '' })
const editMode = ref(false)
const confirming = ref(false)
const TGT_KEYS = ['bmr_kcal', 'maintenance_kcal', 'daily_kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g'] as const
function fillTargets(e: any) {
  for (const k of TGT_KEYS) tgt[k] = e?.[k] != null ? String(Math.round(Number(e[k]))) : ''
}
/** editing daily calories rescales protein/carbs/fat/fiber in the same proportion (formula, instant) */
let scaling = false
let lastKcal = 0 // last valid daily kcal (typing "1400" passes through "1", "14", "140")
watch(
  () => tgt.daily_kcal,
  (now) => {
    const b = n(String(now ?? ''))
    if (scaling) {
      if (b && b >= 800) lastKcal = b
      return
    }
    const a = lastKcal
    if (!b || b < 800 || b > 6000) return
    lastKcal = b
    if (!a || a === b) return
    const r = b / a
    scaling = true
    const p = Math.round((n(tgt.protein_g) || 0) * r)
    const f = Math.round((n(tgt.fat_g) || 0) * r)
    tgt.protein_g = String(p)
    tgt.fat_g = String(f)
    tgt.carbs_g = String(Math.max(0, Math.round((b - p * 4 - f * 9) / 4)))
    tgt.fiber_g = String(Math.max(5, Math.round((b / 1000) * 14)))
    scaling = false
  },
)
function fillTargetsQuiet(e: any) {
  scaling = true
  fillTargets(e)
  scaling = false
}
const isEdited = computed(() => !!result.value && TGT_KEYS.some((k) => n(tgt[k]) !== Math.round(Number(result.value[k] ?? 0))))
const ageFromBirth = computed(() => {
  const iso = parseJalaliToIso(toEnDigits(String(f.birth || '').trim()))
  if (!iso) return null
  const b = new Date(iso + 'T00:00:00'), t = new Date()
  let a = t.getFullYear() - b.getFullYear()
  if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) a--
  return a > 0 && a < 120 ? a : null
})

const f = reactive({
  gender: profile.value.gender || props.client?.gender || '',
  birth: profile.value.birth_date ? formatJalaliInputValue(profile.value.birth_date) : '',
  height_cm: profile.value.height_cm ? String(profile.value.height_cm) : '',
  wrist_cm: profile.value.wrist_cm ? String(profile.value.wrist_cm) : '',
  weight_kg: '',
})

function n(v: string): number | null {
  const s = toEnDigits(String(v ?? '')).replace(/[٫,]/g, '.').trim()
  if (!s) return null
  const x = Number(s)
  return Number.isFinite(x) ? x : null
}

const fa = (v: number | null | undefined, d = 0) =>
  v === null || v === undefined ? '—' : toFaDigits(Number(v).toFixed(d).replace(/\.0+$/, ''))

async function submit() {
  const weight = n(f.weight_kg)
  if (!weight) {
    toast.error('وزن امروز را وارد کنید.')
    return
  }
  const payload: Record<string, any> = { weight_kg: weight }
  if (editing.value) {
    const birthIso = parseJalaliToIso(toEnDigits(f.birth.trim()))
    if (!f.gender || !birthIso || !n(f.height_cm)) {
      toast.error(!birthIso && f.birth ? 'تاریخ تولد را مثل ۱۳۶۸/۰۵/۲۱ بنویس.' : 'جنسیت، تاریخ تولد و قد لازم است.')
      return
    }
    payload.gender = f.gender
    payload.birth_date = birthIso
    payload.height_cm = n(f.height_cm)
    if (n(f.wrist_cm)) payload.wrist_cm = n(f.wrist_cm)
  }
  saving.value = true
  try {
    const { data } = await panelApi.post(`/clients/${props.clientId}/body-estimate`, payload)
    result.value = data.estimate
    weightUsed.value = weight
    fillTargetsQuiet(data.estimate)
    editMode.value = false
    if (props.client) props.client.body_profile = data.profile
    if (props.client) props.client.body_estimate = data.estimate
    editing.value = false
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

async function confirm() {
  const body: Record<string, any> = { weight_kg: weightUsed.value, edited: isEdited.value }
  for (const k of TGT_KEYS) {
    const v = n(tgt[k])
    if (v == null && k !== 'maintenance_kcal') {
      toast.error('همهٔ مقادیر را کامل کنید.')
      return
    }
    if (v != null) body[k] = Math.round(v)
  }
  if (body.daily_kcal < body.bmr_kcal && !window.confirm('کالری روزانه کمتر از کالری پایه است. همین را تأیید می‌کنید؟')) return
  confirming.value = true
  try {
    await panelApi.post(`/clients/${props.clientId}/body-estimate/confirm`, body)
    router.push({ name: 'client-activate', params: { id: String(props.clientId) }, query: { source: 'estimate' } })
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    confirming.value = false
  }
}

const genderLabel = computed(() => (profile.value.gender === 'female' ? 'زن' : profile.value.gender === 'male' ? 'مرد' : '—'))
</script>

<template>
  <section class="nib up" data-testid="no-inbody">
    <header class="nib-head">
      <span class="nib-ico" aria-hidden="true">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3v3M5 12H2M22 12h-3M6 6l2 2M18 6l-2 2" />
          <circle cx="12" cy="14" r="6" />
          <path d="M12 14l2.5-2.5" />
        </svg>
      </span>
      <div>
        <h2>محاسبه بدون InBody</h2>
        <p>با قد، وزن، تاریخ تولد، جنسیت و دور مچ، کالری پایه و برنامهٔ غذایی پیشنهادی محاسبه می‌شود.</p>
      </div>
      <button type="button" class="lnk" @click="emit('cancel')">تغییر به «با دستگاه InBody»</button>
    </header>

    <!-- step 1: inputs -->
    <div v-if="!result" class="nib-form">
      <template v-if="editing">
        <div class="fld">
          <label>جنسیت</label>
          <div class="seg">
            <button type="button" :class="{ on: f.gender === 'female' }" data-testid="nib-female" @click="f.gender = 'female'">زن</button>
            <button type="button" :class="{ on: f.gender === 'male' }" data-testid="nib-male" @click="f.gender = 'male'">مرد</button>
          </div>
        </div>
        <div class="fld">
          <label for="nib-age">تاریخ تولد <small>(شمسی)</small></label>
          <input id="nib-age" v-model="f.birth" inputmode="numeric" placeholder="مثلاً ۱۳۶۸/۰۵/۲۱" dir="ltr" class="ltr-in" data-testid="nib-birth" />
          <span class="hint">{{ ageFromBirth ? `${toFaDigits(ageFromBirth)} سال — سن هر بار خودکار حساب می‌شود.` : 'سن هر بار از روی تاریخ تولد حساب می‌شود.' }}</span>
        </div>
        <div class="fld">
          <label for="nib-h">قد <small>(سانتی‌متر)</small></label>
          <input id="nib-h" v-model="f.height_cm" inputmode="decimal" placeholder="مثلاً ۱۶۴" data-testid="nib-height" />
        </div>
        <div class="fld">
          <label for="nib-w">دور مچ <small>(سانتی‌متر · اختیاری)</small></label>
          <input id="nib-w" v-model="f.wrist_cm" inputmode="decimal" placeholder="مثلاً ۱۵" data-testid="nib-wrist" />
          <span class="hint">دور مچ دست راست، درست بالای استخوان مچ — برای تشخیص جثه (ریز، متوسط، درشت).</span>
        </div>
      </template>
      <div v-else class="prof">
        <span><b>{{ genderLabel }}</b> جنسیت</span>
        <span><b>{{ fa(profile.age) }}</b> سال <small v-if="profile.birth_date">({{ toFaDigits(formatJalaliInputValue(profile.birth_date)) }})</small></span>
        <span><b>{{ fa(profile.height_cm) }}</b> سانتی‌متر قد</span>
        <span><b>{{ fa(profile.wrist_cm, 1) }}</b> سانتی‌متر دور مچ</span>
        <button type="button" class="lnk" data-testid="nib-edit" @click="editing = true">ویرایش اطلاعات</button>
      </div>

      <div class="fld wt">
        <label for="nib-kg">وزن امروز <small>(کیلوگرم)</small></label>
        <input id="nib-kg" v-model="f.weight_kg" inputmode="decimal" placeholder="مثلاً ۷۷٫۲" data-testid="nib-weight" @keyup.enter="submit" />
      </div>

      <div class="nib-actions">
        <button type="button" class="btn pri" :disabled="saving" data-testid="nib-calc" @click="submit">
          <span v-if="saving" class="spin" aria-hidden="true" />
          {{ saving ? 'در حال محاسبه…' : 'محاسبهٔ کالری و برنامهٔ غذایی' }}
        </button>
      </div>
    </div>

    <!-- step 2: result -->
    <div v-else class="nib-res" data-testid="nib-result">
      <div class="res-bar">
        <span>{{ isEdited ? 'مقادیر توسط کارشناس ویرایش شد' : 'پیشنهاد محاسبه‌شده' }}</span>
        <button type="button" class="lnk" data-testid="nib-edit-targets" @click="editMode = !editMode">{{ editMode ? 'پایان ویرایش' : 'ویرایش مقادیر' }}</button>
      </div>
      <div class="hero">
        <div class="hero-main">
          <span class="lbl">کالری پیشنهادی روزانه</span>
          <input v-if="editMode" v-model="tgt.daily_kcal" class="hin big" inputmode="numeric" data-testid="nib-t-daily" />
          <b v-else>{{ fa(n(tgt.daily_kcal)) }}</b>
          <span class="unit">کیلوکالری</span>
        </div>
        <div class="hero-side">
          <div><span>کالری پایه (BMR)</span><input v-if="editMode" v-model="tgt.bmr_kcal" class="hin" inputmode="numeric" /><b v-else>{{ fa(n(tgt.bmr_kcal)) }}</b></div>
          <div><span>کالری نگهداری</span><input v-if="editMode" v-model="tgt.maintenance_kcal" class="hin" inputmode="numeric" /><b v-else>{{ fa(n(tgt.maintenance_kcal)) }}</b></div>
        </div>
      </div>

      <div class="macros">
        <div class="mc p"><span>پروتئین</span><input v-if="editMode" v-model="tgt.protein_g" class="min" inputmode="numeric" /><b v-else>{{ fa(n(tgt.protein_g)) }}</b><small>گرم</small></div>
        <div class="mc c"><span>کربوهیدرات</span><input v-if="editMode" v-model="tgt.carbs_g" class="min" inputmode="numeric" /><b v-else>{{ fa(n(tgt.carbs_g)) }}</b><small>گرم</small></div>
        <div class="mc f"><span>چربی</span><input v-if="editMode" v-model="tgt.fat_g" class="min" inputmode="numeric" /><b v-else>{{ fa(n(tgt.fat_g)) }}</b><small>گرم</small></div>
        <div class="mc fi"><span>فیبر</span><input v-if="editMode" v-model="tgt.fiber_g" class="min" inputmode="numeric" /><b v-else>{{ fa(n(tgt.fiber_g)) }}</b><small>گرم</small></div>
      </div>

      <div class="facts">
        <span>BMI <b>{{ fa(result.bmi, 1) }}</b> · {{ result.bmi_label }}</span>
        <span>جثه <b>{{ result.frame_label }}</b></span>
        <span>تودهٔ بدون چربی تخمینی <b>{{ fa(result.ffm_kg, 1) }}</b> کیلو</span>
        <span>وزن هدف <b>{{ fa(result.target_weight_kg, 1) }}</b> کیلو<template v-if="result.to_target_kg > 0"> · {{ fa(result.to_target_kg, 1) }} کیلو تا هدف</template></span>
      </div>

      <p v-if="(n(tgt.daily_kcal) || 0) < (n(tgt.bmr_kcal) || 0)" class="warn">کالری روزانه کمتر از کالری پایه است؛ فقط با نظر کارشناس.</p>
      <p v-else-if="result.below_bmr_warning && !isEdited" class="warn">کالری پیشنهادی به حداقل امن رسیده؛ کمتر از کالری پایه پیشنهاد نمی‌شود.</p>
      <p class="note">این اعداد تخمینی‌اند (فرمول میفلین و فعالیت سبک). با «ویرایش مقادیر» هر عدد را می‌توانید عوض کنید؛ با تأیید، این مراجعه با همین مقادیر در پروندهٔ مراجع ثبت می‌شود.</p>

      <div class="nib-actions">
        <button type="button" class="btn gh" @click="result = null">تغییر اطلاعات</button>
        <button type="button" class="btn pri" :disabled="confirming" data-testid="nib-confirm" @click="confirm">{{ confirming ? 'در حال ثبت…' : 'تأیید و ادامه به فعال‌سازی' }}</button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.nib {
  border-radius: 16px;
  padding: 20px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.8), rgb(255 255 255 / 0.55));
  backdrop-filter: blur(22px) saturate(170%);
  border: 1px solid rgb(255 255 255 / 0.75);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35);
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.nib-head { display: flex; align-items: flex-start; gap: 12px; flex-wrap: wrap; }
.nib-head > div { flex: 1 1 260px; }
.nib-head h2 { margin: 0; font-size: 18px; font-weight: 900; color: #0d2a21; }
.nib-head p { margin: 4px 0 0; font-size: 12.5px; color: #5d6b63; line-height: 1.8; }
.nib-ico {
  width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center;
  background: linear-gradient(150deg, #1b6e52, #0f4a37); color: #fff; flex: 0 0 auto;
}
.lnk { background: none; border: 0; color: #1b6e52; font: inherit; font-size: 12.5px; font-weight: 800; cursor: pointer; padding: 4px 0; text-decoration: underline; text-underline-offset: 4px; }
.nib-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; }
.fld { display: flex; flex-direction: column; gap: 6px; }
.fld label { font-size: 12.5px; font-weight: 800; color: #24362e; }
.fld small { font-weight: 600; color: #7a877f; }
.fld input {
  height: 44px; border-radius: 11px; border: 1px solid rgb(13 42 33 / 0.14); background: #fff;
  padding: 0 12px; font: inherit; font-size: 15px; font-weight: 700; outline: none;
}
.fld input:focus { border-color: #1b6e52; box-shadow: 0 0 0 3px rgb(27 110 82 / 0.15); }
.hint { font-size: 11px; color: #7a877f; line-height: 1.7; }
.seg { display: flex; gap: 6px; background: rgb(13 42 33 / 0.06); border-radius: 12px; padding: 4px; }
.seg button { flex: 1; height: 36px; border: 0; border-radius: 9px; background: transparent; font: inherit; font-weight: 800; color: #4b5a52; cursor: pointer; }
.seg button.on { background: #fff; color: #0f4a37; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.prof {
  grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 18px;
  padding: 12px 14px; border-radius: 12px; background: rgb(27 110 82 / 0.07); font-size: 12.5px; color: #4b5a52;
}
.prof b { color: #0d2a21; font-size: 15px; margin-inline-end: 4px; }
.prof .lnk { margin-inline-start: auto; }
.fld.wt input { border-color: rgb(27 110 82 / 0.45); background: #f7fbf9; font-size: 17px; }
.nib-actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }
.btn { height: 44px; padding: 0 18px; border-radius: 12px; font: inherit; font-weight: 800; font-size: 13.5px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; border: 1px solid transparent; }
.btn.pri { background: linear-gradient(150deg, #1b6e52, #0f4a37); color: #fff; box-shadow: 0 10px 22px -12px rgb(15 74 55 / 0.7); }
.btn.pri:disabled { opacity: 0.6; cursor: wait; }
.btn.gh { background: #fff; border-color: rgb(13 42 33 / 0.14); color: #24362e; }
.spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid rgb(255 255 255 / 0.4); border-top-color: #fff; animation: sp 0.8s linear infinite; }
@keyframes sp { to { transform: rotate(360deg); } }

.nib-res { display: flex; flex-direction: column; gap: 14px; }
.hero {
  display: flex; flex-wrap: wrap; gap: 14px; padding: 18px; border-radius: 14px;
  background: radial-gradient(120% 140% at 100% 0%, #2a8a68 0%, #0f4a37 60%, #0b3729 100%); color: #fff;
}
.hero-main { flex: 1 1 200px; display: flex; flex-direction: column; }
.hero-main .lbl { font-size: 12.5px; opacity: 0.85; font-weight: 700; }
.hero-main b { font-size: 44px; font-weight: 900; line-height: 1.15; }
.hero-main .unit { font-size: 12px; opacity: 0.8; }
.hero-side { display: flex; flex-direction: column; gap: 8px; flex: 0 1 220px; }
.hero-side div { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; padding: 9px 12px; border-radius: 10px; background: rgb(255 255 255 / 0.1); font-size: 12px; }
.hero-side b { font-size: 17px; }
.macros { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
.mc { border-radius: 12px; padding: 12px; background: #fff; border: 1px solid rgb(13 42 33 / 0.08); display: flex; flex-direction: column; gap: 2px; border-top: 3px solid; }
.mc span { font-size: 12px; font-weight: 800; color: #4b5a52; }
.mc b { font-size: 24px; font-weight: 900; color: #0d2a21; }
.mc small { font-size: 11px; color: #7a877f; }
.mc.p { border-top-color: #1b6e52; }
.mc.c { border-top-color: #d79a2b; }
.mc.f { border-top-color: #c8603f; }
.mc.fi { border-top-color: #6c8f3a; }
.facts { display: flex; flex-wrap: wrap; gap: 8px; }
.facts span { padding: 7px 11px; border-radius: 999px; background: rgb(13 42 33 / 0.06); font-size: 12px; color: #4b5a52; }
.facts b { color: #0d2a21; }
.warn { margin: 0; padding: 10px 12px; border-radius: 10px; background: #fff4e5; color: #8a5a12; font-size: 12.5px; font-weight: 700; }
.res-bar { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 12.5px; font-weight: 800; color: #4b5a52; }
.hin { width: 96px; height: 34px; border-radius: 9px; border: 1px solid rgb(255 255 255 / 0.4); background: rgb(255 255 255 / 0.16); color: #fff; font: inherit; font-size: 16px; font-weight: 900; text-align: center; outline: none; }
.hin.big { width: 150px; height: 54px; font-size: 32px; margin: 4px 0; }
.hin:focus { border-color: #f0cf86; background: rgb(255 255 255 / 0.24); }
.min { width: 100%; height: 38px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.18); font: inherit; font-size: 20px; font-weight: 900; text-align: center; outline: none; margin: 2px 0; }
.min:focus { border-color: #1b6e52; box-shadow: 0 0 0 3px rgb(27 110 82 / 0.15); }
.ltr-in { text-align: right; }
.note { margin: 0; font-size: 11.5px; color: #7a877f; line-height: 1.8; }
@media (max-width: 640px) {
  .macros { grid-template-columns: repeat(2, 1fr); }
  .nib { padding: 16px; }
}
</style>
