<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { jalaliToIso, normalizeMobile, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const router = useRouter()
const toast = usePanelToastStore()

const firstName = ref('')
const lastName = ref('')
const mobile = ref('')
const email = ref('')
const nationalCode = ref('')
const city = ref('')
const occupation = ref('')
const saving = ref(false)

const qOn = ref(false)
const qIdx = ref(0)
const ans = reactive<Record<string, any>>({})
const noneFlags = reactive<Record<number, boolean>>({})

const birthJ = reactive({ y: 1370, m: 6, d: 15 })
const heightCm = ref('165')
const curWeight = reactive({ kg: '78', gr: '0' })
const tgtWeight = reactive({ kg: '66', gr: '0' })
const disease = reactive({ name: '', status: 'فعلی', start: '', end: '', ongoing: true, note: '' })

const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند']
const YEARS = Array.from({ length: 80 }, (_, i) => 1405 - i)
const DAYS = Array.from({ length: 31 }, (_, i) => i + 1)

interface QDef {
  s: string
  short: string
  t: string
  hint?: string
  type: 'choice' | 'date' | 'number' | 'weight' | 'text' | 'disease'
  unit?: string
  range?: string
  none?: string
  groups?: Array<{ l?: string; o: string[] }>
}

const QUESTIONS: QDef[] = [
  { s: 'اطلاعات پایه', short: 'هدف از رژیم', t: 'هدف شما از رژیم چیست؟', type: 'choice', groups: [{ o: ['کاهش وزن', 'افزایش وزن', 'تثبیت وزن'] }] },
  { s: 'اطلاعات پایه', short: 'جنسیت', t: 'جنسیت خود را انتخاب کنید.', type: 'choice', groups: [{ o: ['مرد', 'زن'] }] },
  { s: 'اطلاعات پایه', short: 'میزان فعالیت', t: 'میزان فعالیت شما چقدر است؟', type: 'choice', groups: [{ l: 'ورزشکار هستی؟', o: ['ورزشکار نیستم', 'ورزشکار هستم'] }, { l: 'شدت فعالیت', o: ['خیلی کم', 'متوسط', 'زیاد', 'شدید'] }] },
  { s: 'اطلاعات پایه', short: 'تاریخ تولد', t: 'تاریخ تولد خود را انتخاب کنید.', type: 'date' },
  { s: 'اطلاعات پایه', short: 'قد', t: 'قدت چقدره؟', type: 'number', unit: 'سانتی‌متر', range: 'از ۸۰ تا ۲۵۰ سانتی‌متر' },
  { s: 'اطلاعات پایه', short: 'وزن فعلی', t: 'وزن فعلی شما چقدر است؟', type: 'weight' },
  { s: 'اطلاعات پایه', short: 'وزن هدف', t: 'به چه وزنی می‌خوای برسی؟', type: 'weight' },
  { s: 'اطلاعات پایه', short: 'سرعت', t: 'می‌خوای هفته‌ای چقدر وزن کم کنی؟', type: 'choice', groups: [{ o: ['آهسته و پایدار (۰٫۵ کیلو)', 'متعادل (۱ کیلو)', 'سریع (۱٫۵ کیلو)'] }] },
  { s: 'سلامت', short: 'بیماری', t: 'بیماری خاصی داری؟', type: 'disease' },
  { s: 'سلامت', short: 'دارو و مکمل', t: 'اگر دارو یا مکمل خاصی مصرف می‌کنید، بنویسید.', type: 'text', none: 'دارویی مصرف نمی‌کنم' },
  { s: 'سلامت', short: 'حساسیت غذایی', t: 'به چه مواد غذایی حساسیت دارید؟', type: 'text', none: 'به غذا یا میوه حساسیت ندارم' },
  { s: 'سلامت', short: 'غذاهای نامحبوب', t: 'چه غذاهایی را دوست ندارید در رژیم شما باشد؟', type: 'text', none: 'همه غذاها را دوست دارم' },
  { s: 'سؤالات مهم قبل از رژیم', short: 'دلیل اصلی', t: 'مهم‌ترین دلیل شما برای رسیدن به این وزن هدف چیست؟', type: 'choice', groups: [{ o: ['سلامتی و نتایج آزمایش', 'افزایش اعتمادبه‌نفس', 'سبک شدن و انرژی بیشتر', 'آمادگی برای مراسم یا رویداد', 'زیبایی اندام و تناسب بیشتر', 'هیچ‌کدام'] }] },
  { s: 'سؤالات مهم قبل از رژیم', short: 'مانع رژیم‌های قبلی', t: 'بزرگ‌ترین مانع شما در رژیم‌های قبلی چه بوده است؟', type: 'choice', groups: [{ o: ['گرسنگی و میل شدید به خوردن', 'نداشتن برنامه منظم', 'مهمانی و بیرون‌خوری', 'استرس و پرخوری عصبی', 'کمبود زمان برای تهیه غذا', 'هیچ‌کدام'] }] },
  { s: 'سؤالات مهم قبل از رژیم', short: 'استرس و اشتها', t: 'وقتی استرس می‌گیرید، اشتهای شما بیشتر می‌شود یا کمتر؟', type: 'choice', groups: [{ o: ['بیشتر می‌شود', 'کمتر می‌شود', 'تقریباً فرقی نمی‌کند', 'گاهی بیشتر و گاهی کمتر', 'هیچ‌کدام'] }] },
  { s: 'سؤالات مهم قبل از رژیم', short: 'زمان سخت', t: 'بیشتر در چه زمانی از روز کنترل اشتها برایتان سخت‌تر است؟', type: 'choice', groups: [{ o: ['صبح‌ها', 'ظهر', 'عصر', 'شب', 'نیمه‌شب', 'هیچ‌کدام'] }] },
  { s: 'سؤالات مهم قبل از رژیم', short: 'سخت‌گیر یا منعطف', t: 'دوست دارید برنامه غذایی شما سخت‌گیرانه باشد یا منعطف؟', type: 'choice', groups: [{ o: ['خیلی منعطف', 'نسبتاً منعطف', 'متعادل', 'نسبتاً سخت‌گیرانه', 'کاملاً سخت‌گیرانه', 'هیچ‌کدام'] }] },
  { s: 'نوع رژیم', short: 'چه رژیمی؟', t: 'چه رژیمی می‌خواهید؟', hint: 'رژیم اختصاصی: الگو از «الگوهای رژیم» انتخاب می‌شود · توسط کارشناس: توضیحات آزاد', type: 'choice', groups: [{ o: ['رژیم اختصاصی', 'رژیم توسط کارشناس'] }] },
]

const SECS = ['اطلاعات پایه', 'سلامت', 'سؤالات مهم قبل از رژیم', 'نوع رژیم']
const curQ = computed(() => QUESTIONS[qIdx.value])

function isAnswered(i: number) {
  return Boolean(ans[String(i)] || noneFlags[i])
}

const doneCount = computed(() => QUESTIONS.filter((_, i) => isAnswered(i)).length)
const progressPct = computed(() => Math.round((doneCount.value / QUESTIONS.length) * 100))

const sections = computed(() => {
  return SECS.map((s, idx) => {
    const indices = QUESTIONS.map((q, j) => (q.s === s ? j : -1)).filter((j) => j >= 0)
    const done = indices.every(isAnswered)
    const on = indices.includes(qIdx.value)
    return {
      t: s,
      icon: done && !on ? '✓' : toFaDigits(idx + 1),
      n: `${toFaDigits(indices.filter(isAnswered).length)} از ${toFaDigits(indices.length)}`,
      cls: 'sec-i' + (on ? ' on' : '') + (done || indices[0] < qIdx.value ? ' done' : ''),
      firstIdx: indices[0],
      indices,
    }
  })
})

function pickChoice(gi: number, text: string) {
  const q = curQ.value
  const key = (q.groups?.length || 1) > 1 ? `${qIdx.value}-${gi}` : String(qIdx.value)
  ans[key] = text
  if ((q.groups?.length || 1) > 1) ans[String(qIdx.value)] = 'ok'
}

function isChoiceSelected(gi: number, text: string) {
  const q = curQ.value
  const key = (q.groups?.length || 1) > 1 ? `${qIdx.value}-${gi}` : String(qIdx.value)
  return ans[key] === text
}

async function submitClient() {
  const cleanMob = normalizeMobile(mobile.value)
  if (!firstName.value.trim() || !lastName.value.trim() || !/^09\d{9}$/.test(cleanMob)) {
    toast.error('نام، نام خانوادگی و شماره موبایل معتبر را وارد کنید.')
    return
  }
  saving.value = true
  try {
    const genderVal = ans['1'] === 'مرد' ? 'male' : ans['1'] === 'زن' ? 'female' : undefined
    const payload: Record<string, any> = {
      first_name: firstName.value.trim(),
      last_name: lastName.value.trim(),
      mobile: cleanMob,
      email: email.value.trim() || undefined,
      national_code: nationalCode.value.trim() || undefined,
      city: city.value.trim() || undefined,
      occupation: occupation.value.trim() || undefined,
      gender: genderVal,
      birth_date: qOn.value ? jalaliToIso(birthJ.y, birthJ.m, birthJ.d) : undefined,
      questionnaire: qOn.value
        ? {
            answers: { ...ans },
            none_flags: { ...noneFlags },
            height_cm: Number(heightCm.value) || undefined,
            current_weight_kg: Number(curWeight.kg) + Number(curWeight.gr) / 1000,
            target_weight_kg: Number(tgtWeight.kg) + Number(tgtWeight.gr) / 1000,
            disease: noneFlags[8] ? null : disease.name ? { ...disease } : null,
          }
        : undefined,
    }
    const { data } = await panelApi.post('/clients', payload)
    const id = data.client?.id || data.id
    toast.ok('پروندهٔ مراجع ثبت شد.')
    router.push(`/clients/${id}/inbody`)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="new-wrap">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان › مراجع جدید</span>
        <h1>تعریف مراجع جدید</h1>
      </div>
      <div class="steps" aria-label="مراحل">
        <span class="st on"><i>۱</i>اطلاعات</span><span class="sep" />
        <span class="st"><i>۲</i>فایل InBody</span><span class="sep" />
        <span class="st"><i>۳</i>بسته و فعال‌سازی</span>
      </div>
    </header>

    <!-- required fields -->
    <section class="card up form-card" aria-labelledby="req-t">
      <div class="card-hdr">
        <h2 id="req-t" class="h2">اطلاعات اصلی</h2>
        <span class="sub">فقط سه مورد ستاره‌دار الزامی است</span>
      </div>
      <div class="grid-fields">
        <div class="fld"><label class="lbl" for="fn">نام <em>*</em></label><input id="fn" v-model="firstName" class="in" placeholder="مثلاً سارا" data-testid="new-client-first" /></div>
        <div class="fld"><label class="lbl" for="ln">نام خانوادگی <em>*</em></label><input id="ln" v-model="lastName" class="in" placeholder="مثلاً محمدی" data-testid="new-client-last" /></div>
        <div class="fld"><label class="lbl" for="mb">شماره موبایل <em>*</em></label><input id="mb" v-model="mobile" class="in" dir="ltr" inputmode="numeric" placeholder="0912 000 0000" data-testid="new-client-mobile" /></div>
        <div class="fld"><label class="lbl" for="em">ایمیل</label><input id="em" v-model="email" class="in" dir="ltr" placeholder="اختیاری" /></div>
        <div class="fld"><label class="lbl" for="nc">کد ملی</label><input id="nc" v-model="nationalCode" class="in" dir="ltr" inputmode="numeric" placeholder="اختیاری" /></div>
        <div class="fld"><label class="lbl" for="ct">استان و شهر</label><input id="ct" v-model="city" class="in" placeholder="اختیاری" /></div>
        <div class="fld"><label class="lbl" for="jb">شغل</label><input id="jb" v-model="occupation" class="in" placeholder="اختیاری" /></div>
      </div>
      <span class="sub" style="font-size: 11px">فیلدهای ایمیل، کد ملی، شهر و شغل از «تنظیمات › برنامه» روشن یا خاموش می‌شوند.</span>
    </section>

    <!-- optional 18-question questionnaire -->
    <section class="card up q-wrap" aria-labelledby="opt-t">
      <button type="button" class="qopt" :class="{ on: qOn }" role="checkbox" :aria-checked="qOn" @click="qOn = !qOn">
        <span class="qbox" aria-hidden="true">✓</span>
        <span class="qopt-txt">
          <b id="opt-t">پرسش‌نامه را تکمیل می‌کنم <span class="sub" style="font-weight: 700">(اختیاری)</span></b>
          <span class="sub">۱۸ سؤال در ۴ مرحله: اطلاعات پایه، سلامت، سؤالات مهم، نوع رژیم. می‌توانی بعداً از پروندهٔ مراجع هم کاملش کنی.</span>
        </span>
        <span v-if="qOn" class="q-badge">{{ toFaDigits(doneCount) }} از ۱۸ پاسخ داده شده</span>
      </button>

      <div v-if="qOn" class="q-body">
        <nav class="sec" aria-label="مراحل پرسش‌نامه">
          <button v-for="c in sections" :key="c.t" type="button" :class="c.cls" @click="qIdx = c.firstIdx">
            <span class="sec-c">{{ c.icon }}</span>
            <span class="sec-t">{{ c.t }}</span>
            <span class="sec-n">{{ c.n }}</span>
          </button>
        </nav>

        <div class="dots" aria-label="شماره سؤال‌ها">
          <div
            v-for="c in sections"
            :key="c.t"
            class="dg"
            :class="{ on: c.t === curQ.s, 'dg-hide-idle': c.t !== curQ.s }"
          >
            <span class="dg-l">{{ c.t }}</span>
            <div class="dg-chips">
              <button
                v-for="idx in c.indices"
                :key="idx"
                type="button"
                class="dot"
                :class="{ on: idx === qIdx, done: idx !== qIdx && isAnswered(idx) }"
                :aria-label="`سؤال ${toFaDigits(idx + 1)}: ${QUESTIONS[idx].short}`"
                @click="qIdx = idx"
              >
                <span class="dot-n">{{ toFaDigits(idx + 1) }}</span>
                <span v-if="idx === qIdx" class="dot-short">{{ QUESTIONS[idx].short }}</span>
              </button>
            </div>
          </div>
        </div>

        <div class="bar"><span :style="{ width: progressPct + '%' }" /></div>

        <div class="qcard">
          <div class="qcard-hdr">
            <span class="qnum" aria-hidden="true">{{ toFaDigits(qIdx + 1) }}</span>
            <div class="qcard-title">
              <span class="sub" style="color: #8a6a32; font-weight: 800">{{ curQ.s }} · سؤال {{ toFaDigits(qIdx + 1) }} از ۱۸</span>
              <h3>{{ curQ.t }}</h3>
              <span v-if="curQ.hint" class="sub">{{ curQ.hint }}</span>
            </div>
          </div>

          <div v-if="curQ.type === 'choice'" class="q-groups">
            <div v-for="(g, gi) in curQ.groups" :key="gi" class="q-grp">
              <span v-if="g.l" class="lbl">{{ g.l }}</span>
              <div class="opts">
                <button
                  v-for="o in g.o"
                  :key="o"
                  type="button"
                  class="opt"
                  :class="{ on: isChoiceSelected(gi, o) }"
                  @click="pickChoice(gi, o)"
                >
                  <i aria-hidden="true" />{{ o }}
                </button>
              </div>
            </div>
          </div>

          <div v-else-if="curQ.type === 'date'" class="date-3">
            <div class="fld"><label class="lbl">سال</label><select v-model="birthJ.y" class="in"><option v-for="y in YEARS" :key="y" :value="y">{{ toFaDigits(y) }}</option></select></div>
            <div class="fld"><label class="lbl">ماه</label><select v-model="birthJ.m" class="in"><option v-for="(m, i) in MONTHS" :key="m" :value="i + 1">{{ m }}</option></select></div>
            <div class="fld"><label class="lbl">روز</label><select v-model="birthJ.d" class="in"><option v-for="d in DAYS" :key="d" :value="d">{{ toFaDigits(d) }}</option></select></div>
          </div>

          <div v-else-if="curQ.type === 'number'" class="num-row">
            <input v-model="heightCm" class="in big-num" inputmode="numeric" placeholder="۱۶۵" @input="ans[String(qIdx)] = heightCm" />
            <span class="unit-lbl">{{ curQ.unit }}</span>
          </div>

          <div v-else-if="curQ.type === 'weight'" class="wt-row">
            <div class="fld">
              <label class="lbl">کیلوگرم</label>
              <input v-if="qIdx === 5" v-model="curWeight.kg" class="in big-num" inputmode="numeric" @input="ans['5'] = curWeight.kg" />
              <input v-else v-model="tgtWeight.kg" class="in big-num" inputmode="numeric" @input="ans['6'] = tgtWeight.kg" />
            </div>
            <div class="fld">
              <label class="lbl">گرم</label>
              <select v-if="qIdx === 5" v-model="curWeight.gr" class="in big-num"><option value="0">۰</option><option value="100">۱۰۰</option><option value="500">۵۰۰</option><option value="900">۹۰۰</option></select>
              <select v-else v-model="tgtWeight.gr" class="in big-num"><option value="0">۰</option><option value="100">۱۰۰</option><option value="500">۵۰۰</option><option value="900">۹۰۰</option></select>
            </div>
          </div>

          <div v-else-if="curQ.type === 'text'" class="q-grp">
            <textarea v-model="ans[String(qIdx)]" class="in" placeholder="بنویس…" />
            <button v-if="curQ.none" type="button" class="opt" :class="{ on: noneFlags[qIdx] }" style="align-self: flex-start" @click="noneFlags[qIdx] = !noneFlags[qIdx]">
              <i aria-hidden="true" />{{ curQ.none }}
            </button>
          </div>

          <div v-else-if="curQ.type === 'disease'" class="dz">
            <div class="dz-grid">
              <div class="fld"><label class="lbl">نام بیماری</label><input v-model="disease.name" class="in" placeholder="مثلاً کم‌کاری تیروئید" @input="ans['8'] = disease.name" /></div>
              <div class="fld"><label class="lbl">وضعیت</label><select v-model="disease.status" class="in"><option>فعلی</option><option>موقت</option><option>بیماری گذشته</option></select></div>
              <div class="fld"><label class="lbl">تاریخ شروع (شمسی)</label><input v-model="disease.start" class="in" placeholder="مثلاً ۱۴۰۲/۰۵" /></div>
              <div class="fld"><label class="lbl">تاریخ پایان</label><input v-model="disease.end" class="in" placeholder="اختیاری" /></div>
            </div>
            <label class="chk-line"><input v-model="disease.ongoing" type="checkbox" /> این بیماری هنوز ادامه دارد</label>
            <button type="button" class="opt" :class="{ on: noneFlags[8] }" style="align-self: flex-start" @click="noneFlags[8] = !noneFlags[8]">
              <i aria-hidden="true" />بیماری خاصی ندارم
            </button>
          </div>

          <div class="q-foot">
            <button type="button" class="btn gh" :disabled="qIdx === 0" @click="qIdx = Math.max(0, qIdx - 1)">قبلی</button>
            <div class="q-foot-r">
              <button type="button" class="btn gh" @click="qIdx = Math.min(QUESTIONS.length - 1, qIdx + 1)">رد کردن</button>
              <button type="button" class="btn pri" @click="qIdx = Math.min(QUESTIONS.length - 1, qIdx + 1)">
                {{ qIdx === QUESTIONS.length - 1 ? 'پایان پرسش‌نامه' : 'بعدی' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <div class="foot-bar up">
      <span class="sub">پرسش‌نامه بعداً از پروندهٔ مراجع هم قابل تکمیل است.</span>
      <div class="foot-acts">
        <router-link to="/programs" class="btn gh">انصراف</router-link>
        <button type="button" class="btn pri" :disabled="saving" data-testid="new-client-submit" @click="submitClient">
          {{ saving ? 'در حال ذخیره…' : 'ذخیره و رفتن به InBody' }}
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M19 12H5M11 6l-6 6 6 6" />
          </svg>
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.new-wrap { display: flex; flex-direction: column; gap: 16px; }
.top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.steps { display: flex; align-items: center; gap: 10px; }
.st { display: flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 800; color: #8a968f; white-space: nowrap; }
.st i { width: 26px; height: 26px; border-radius: 7px; display: grid; place-items: center; font-style: normal; font-size: 12px; background: rgb(13 42 33 / 0.07); color: #6a776f; }
.st.on { color: #0d2a21; }
.st.on i { background: #0f4a37; color: #ffffff; }
.sep { width: 40px; height: 2px; background: rgb(13 42 33 / 0.12); border-radius: 2px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.form-card { display: flex; flex-direction: column; gap: 14px; }
.card-hdr { display: flex; align-items: baseline; justify-content: space-between; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.grid-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.fld { display: flex; flex-direction: column; gap: 6px; }
.lbl { font-size: 12px; font-weight: 800; color: #34433c; }
.lbl em { font-style: normal; color: #c8412f; }
.in { width: 100%; height: 42px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 14px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.in:focus { border-color: #1b6e52; box-shadow: 0 0 0 3px rgb(27 110 82 / 0.14); background: #ffffff; }
textarea.in { height: auto; min-height: 84px; padding: 10px 12px; line-height: 1.8; resize: vertical; }
.big-num { height: 54px; font-size: 20px; font-weight: 900; text-align: center; }
.q-wrap { display: flex; flex-direction: column; gap: 18px; }
.qopt { display: flex; align-items: center; gap: 14px; width: 100%; text-align: right; padding: 16px 18px; border-radius: 12px; border: 1.5px dashed rgb(13 42 33 / 0.18); background: rgb(255 255 255 / 0.5); cursor: pointer; color: #0d2a21; font-family: Vazirmatn, sans-serif; }
.qopt.on { border-style: solid; border-color: #1b6e52; background: #ffffff; box-shadow: 0 12px 26px -18px rgb(15 74 55 / 0.7); }
.qbox { width: 24px; height: 24px; border-radius: 7px; flex: 0 0 auto; display: grid; place-items: center; border: 2px solid rgb(13 42 33 / 0.28); background: #ffffff; color: transparent; font-size: 14px; font-weight: 900; }
.qopt.on .qbox { background: #1b6e52; border-color: #1b6e52; color: #ffffff; }
.qopt-txt { flex: 1; display: flex; flex-direction: column; gap: 3px; }
.qopt-txt b { font-size: 15px; font-weight: 900; }
.q-badge { font-size: 12px; font-weight: 800; color: #14553f; background: rgb(27 110 82 / 0.1); padding: 5px 10px; border-radius: 7px; }
.q-body { display: flex; flex-direction: column; gap: 16px; }
.sec { display: flex; align-items: flex-start; padding: 4px 0; }
.sec-i { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; align-items: center; gap: 8px; position: relative; border: 0; background: none; cursor: pointer; padding: 0 4px; font-family: Vazirmatn, sans-serif; }
.sec-i::before { content: ''; position: absolute; top: 19px; left: 50%; width: 100%; height: 3px; border-radius: 3px; background: rgb(13 42 33 / 0.1); z-index: 0; }
.sec-i:first-child::before { display: none; }
.sec-i.done::before, .sec-i.on::before { background: linear-gradient(270deg, #1b6e52, #2f8f6a); }
.sec-c { position: relative; z-index: 1; width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; font-size: 15px; font-weight: 900; color: #6a776f; background: #ffffff; border: 2px solid rgb(13 42 33 / 0.14); }
.sec-i.on .sec-c { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); border-color: #0f4a37; box-shadow: 0 0 0 5px rgb(27 110 82 / 0.14); }
.sec-i.done .sec-c { color: #ffffff; background: #1b6e52; border-color: #1b6e52; }
.sec-t { font-size: 12.5px; font-weight: 800; color: #4f5d56; }
.sec-i.on .sec-t { color: #0d2a21; }
.sec-n { font-size: 10.5px; font-weight: 700; color: #8a968f; }
.dots { display: flex; flex-direction: column; gap: 8px; }
.dg { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 8px 10px; border-radius: 10px; background: rgb(13 42 33 / 0.03); }
.dg.on { background: rgb(27 110 82 / 0.07); }
.dg-l { font-size: 11.5px; font-weight: 900; color: #4f5d56; min-width: 150px; }
.dg.on .dg-l { color: #0f4a37; }
.dg-chips { display: flex; flex-wrap: wrap; gap: 6px; flex: 1; min-width: 0; }
.dot { height: 30px; min-width: 30px; padding: 0 9px; border-radius: 999px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.7); cursor: pointer; font: 800 11.5px/1 Vazirmatn, sans-serif; color: #6a776f; display: inline-flex; align-items: center; gap: 6px; }
.dot.done { background: rgb(27 110 82 / 0.1); border-color: rgb(27 110 82 / 0.3); color: #14553f; }
.dot.on { background: #0f4a37; border-color: #0f4a37; color: #ffffff; }
.dot-short { white-space: nowrap; }
.bar { height: 6px; border-radius: 999px; background: rgb(13 42 33 / 0.08); overflow: hidden; }
.bar span { display: block; height: 100%; background: linear-gradient(90deg, #1b6e52, #c9a25a); transition: width 0.3s; }
.qcard { border-radius: 16px; padding: 26px 28px; background: linear-gradient(160deg, #ffffff, rgb(255 255 255 / 0.7)); border: 1px solid rgb(13 42 33 / 0.07); display: flex; flex-direction: column; gap: 18px; }
.qcard-hdr { display: flex; align-items: flex-start; gap: 16px; }
.qnum { font-size: 44px; font-weight: 900; line-height: 1; color: rgb(27 110 82 / 0.14); }
.qcard-title { display: flex; flex-direction: column; gap: 4px; }
.qcard-title h3 { margin: 0; font-size: 20px; font-weight: 900; line-height: 1.6; }
.q-groups, .q-grp { display: flex; flex-direction: column; gap: 12px; }
.opts { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 8px; }
.opt { min-height: 52px; padding: 10px 14px; border-radius: 10px; border: 1px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.8); cursor: pointer; font: 700 13.5px/1.6 Vazirmatn, sans-serif; color: #0d2a21; text-align: right; display: flex; align-items: center; gap: 10px; }
.opt.on { background: #0f4a37; color: #ffffff; border-color: #0f4a37; }
.opt i { width: 18px; height: 18px; border-radius: 50%; flex: 0 0 auto; border: 2px solid rgb(13 42 33 / 0.25); }
.opt.on i { border-color: #e3c88a; background: radial-gradient(circle, #e3c88a 40%, transparent 45%); }
.date-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; max-width: 460px; }
.num-row { display: flex; align-items: center; gap: 10px; max-width: 320px; }
.unit-lbl { font-size: 14px; font-weight: 800; color: #4f5d56; white-space: nowrap; }
.wt-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; max-width: 420px; }
.dz { border: 1.5px dashed rgb(13 42 33 / 0.18); border-radius: 10px; padding: 14px; display: flex; flex-direction: column; gap: 12px; background: rgb(255 255 255 / 0.5); }
.dz-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; }
.chk-line { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
.chk-line input { width: 18px; height: 18px; accent-color: #1b6e52; }
.q-foot { padding-top: 14px; border-top: 1px solid rgb(13 42 33 / 0.07); display: flex; justify-content: space-between; gap: 8px; }
.q-foot-r { display: flex; gap: 8px; }
.foot-bar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; }
.foot-acts { display: flex; gap: 8px; }
.btn { min-height: 40px; padding: 0 16px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 13px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 10px 22px -12px rgb(15 74 55 / 0.8); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn:disabled { opacity: 0.45; cursor: not-allowed; }
@media (max-width: 900px) {
  .top h1 { font-size: 20px; }
  .steps {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
    align-items: stretch;
  }
  .steps .sep { display: none; }
  .steps .st {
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
  .steps .st.on { background: rgb(27 110 82 / 0.1); }
  .card-hdr { flex-direction: column; gap: 4px; align-items: flex-start; }
  .grid-fields { grid-template-columns: 1fr; }
  .qopt { flex-wrap: wrap; padding: 12px; gap: 10px; }
  .q-badge { width: 100%; text-align: center; }
  .sec {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    padding: 0;
  }
  .sec-i {
    flex: none;
    align-items: flex-start;
    gap: 6px;
    padding: 10px;
    border-radius: 12px;
    background: rgb(255 255 255 / 0.72);
    border: 1px solid rgb(13 42 33 / 0.08);
    text-align: right;
  }
  .sec-i::before { display: none; }
  .sec-i.on {
    border-color: #1b6e52;
    background: rgb(27 110 82 / 0.08);
    box-shadow: 0 0 0 1px rgb(27 110 82 / 0.18);
  }
  .sec-c { width: 32px; height: 32px; font-size: 13px; }
  .sec-i.on .sec-c { box-shadow: none; }
  .sec-t { font-size: 12px; line-height: 1.4; }
  .sec-n { font-size: 10px; }
  .dg-hide-idle { display: none; }
  .dg {
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    padding: 10px;
  }
  .dg-l { min-width: 0; }
  .dg-chips {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(64px, 1fr));
    gap: 6px;
  }
  .dot {
    width: 100%;
    min-width: 0;
    min-height: 40px;
    height: auto;
    padding: 8px 4px;
    border-radius: 10px;
    justify-content: center;
    flex-direction: column;
    gap: 2px;
  }
  .dot-short {
    white-space: normal;
    font-size: 9.5px;
    font-weight: 700;
    line-height: 1.25;
    text-align: center;
    max-width: 100%;
  }
  .qcard { padding: 16px 14px; }
  .qcard-hdr { gap: 10px; }
  .qnum { font-size: 32px; }
  .qcard-title h3 { font-size: 17px; }
  .opts { grid-template-columns: 1fr; }
  .wt-row { grid-template-columns: 1fr 1fr; max-width: none; }
  .date-3 { max-width: none; grid-template-columns: 1fr; }
  .dz-grid { grid-template-columns: 1fr; }
  .in, select.in, textarea.in { font-size: 16px; }
  .in, select.in { height: 44px; }
  .foot-bar, .q-foot { flex-direction: column; align-items: stretch; }
  .foot-acts, .q-foot-r { width: 100%; }
  .foot-acts .btn, .q-foot-r .btn, .q-foot > .btn { flex: 1; min-height: 44px; }
  .opt { min-height: 48px; }
}
@media (max-width: 430px) {
  .dg-chips { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .wt-row { grid-template-columns: 1fr; }
  .sec-t { font-size: 11.5px; }
}
</style>
