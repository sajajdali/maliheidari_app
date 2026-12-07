<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { toEnDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

/** Settings › پیگیری مراجع — what the app sends automatically, when, and with which text. */
const toast = usePanelToastStore()
const cfg = ref<any>(null)
const defaults = ref<any>(null)
const loadErr = ref('')

const FEATURES: Array<{ key: string; t: string; d: string }> = [
  { key: 'aftercare', t: 'مراقبت‌های بعد از دستگاه', d: 'روز اول برنامه و بعد از هر جلسهٔ «انجام شد»' },
  { key: 'log_meals', t: 'یادآوری ثبت غذا', d: 'وقتی وعده‌ای که زمانش گذشته ثبت نشده' },
  { key: 'water', t: 'یادآوری آب', d: 'هر چند ساعت، تا رسیدن به هدف روزانه' },
  { key: 'walk', t: 'پیاده‌روی', d: 'یادآوری روزانه + پرسش آخر شب «پیاده‌روی کردی؟»' },
  { key: 'day_report', t: 'گزارش آخر روز', d: 'یک جملهٔ تشویقی یا هشدار دربارهٔ امروز' },
  { key: 'checkin', t: 'احوال‌پرسی دوره‌ای', d: 'هر چند روز یک بار «حالت چطوره؟»' },
  { key: 'day40', t: 'دعوت ارزیابی', d: 'روز ۴۰: بیا برای ارزیابی و جلسهٔ بعدی' },
  { key: 'session_reminder', t: 'یادآوری جلسه', d: 'یک روز قبل از جلسهٔ ثبت‌شده' },
]

const TEXTS: Array<{ key: string; t: string; long?: boolean }> = [
  { key: 'aftercare_title', t: 'عنوان مراقبت‌ها' },
  { key: 'aftercare_body', t: 'متن مراقبت‌های بعد از دستگاه', long: true },
  { key: 'checkin_title', t: 'عنوان احوال‌پرسی' },
  { key: 'checkin_body', t: 'متن احوال‌پرسی', long: true },
  { key: 'day40_title', t: 'عنوان دعوت ارزیابی' },
  { key: 'day40_body', t: 'متن دعوت ارزیابی (روز ۴۰)', long: true },
  { key: 'session_title', t: 'عنوان یادآوری جلسه' },
  { key: 'session_body', t: 'متن یادآوری جلسه', long: true },
  { key: 'water_title', t: 'عنوان یادآوری آب' },
  { key: 'water_body', t: 'متن یادآوری آب' },
  { key: 'walk_title', t: 'عنوان یادآوری پیاده‌روی' },
  { key: 'walk_body', t: 'متن یادآوری پیاده‌روی' },
  { key: 'walk_ask_title', t: 'عنوان پرسش پیاده‌روی' },
  { key: 'walk_ask_body', t: 'متن پرسش پیاده‌روی' },
  { key: 'log_meals_title', t: 'عنوان یادآوری ثبت غذا' },
  { key: 'log_meals_body', t: 'متن یادآوری ثبت غذا' },
]

const treatmentsText = ref('')
const mealTimesText = ref('')

async function load() {
  try {
    const { data } = await panelApi.get('/settings/care')
    cfg.value = JSON.parse(JSON.stringify(data.config))
    defaults.value = data.defaults
    treatmentsText.value = (cfg.value.treatments || []).join('\n')
    mealTimesText.value = (cfg.value.log_meals_times || []).join('، ')
  } catch (err) {
    loadErr.value = extractErrorMessage(err)
  }
}
onMounted(load)

function addArea() {
  cfg.value.areas.push({ key: `area_${cfg.value.areas.length + 1}`, label: 'ناحیهٔ جدید' })
}
function resetText(key: string) {
  cfg.value.texts[key] = defaults.value.texts[key]
}

async function save(): Promise<boolean> {
  if (!cfg.value) return false
  const c = JSON.parse(JSON.stringify(cfg.value))
  c.treatments = treatmentsText.value.split('\n').map((s) => s.trim()).filter(Boolean)
  c.log_meals_times = toEnDigits(mealTimesText.value)
    .split(/[،,\s]+/)
    .map((s) => s.trim())
    .filter(Boolean)
    .map((s) => s.padStart(5, '0'))
  for (const k of ['water', 'walk', 'checkin', 'day40']) {
    for (const [kk, vv] of Object.entries(c[k])) if (typeof vv === 'string') c[k][kk] = toEnDigits(vv)
  }
  c.day_report_at = toEnDigits(c.day_report_at)
  c.session_reminder_at = toEnDigits(c.session_reminder_at)
  try {
    const { data } = await panelApi.put('/settings/care', { config: c })
    cfg.value = data.config
    toast.ok('تنظیمات پیگیری ذخیره شد.')
    return true
  } catch (err) {
    toast.error(extractErrorMessage(err))
    return false
  }
}

defineExpose({ save })
</script>

<template>
  <p v-if="loadErr" class="cs-err">{{ loadErr }}</p>
  <div v-else-if="!cfg" class="cs-sub">در حال بارگذاری…</div>
  <div v-else class="cs" data-testid="care-settings">
    <div class="grp">
      <h3>چه چیزهایی خودکار برای مراجع برود</h3>
      <p class="cs-sub">همه از طریق اعلان گوشی می‌روند؛ پیام‌های مهم (مراقبت‌ها، احوال‌پرسی، دعوت ارزیابی، یادآوری جلسه، گزارش روز) در «پیغام‌ها»ی اپ هم می‌مانند.</p>
      <div class="feat-grid">
        <label v-for="f in FEATURES" :key="f.key" class="feat" :class="{ on: cfg.enabled[f.key] }">
          <input v-model="cfg.enabled[f.key]" type="checkbox" />
          <span class="f-t"><b>{{ f.t }}</b><small>{{ f.d }}</small></span>
        </label>
      </div>
    </div>

    <div class="grp">
      <h3>زمان‌بندی</h3>
      <div class="times">
        <label><span>آب: از ساعت</span><input v-model="cfg.water.start" dir="ltr" /></label>
        <label><span>آب: تا ساعت</span><input v-model="cfg.water.end" dir="ltr" /></label>
        <label><span>آب: هر چند ساعت</span><input v-model.number="cfg.water.every_hours" type="number" min="1" max="6" dir="ltr" /></label>
        <label><span>هدف آب پیش‌فرض (لیوان)</span><input v-model.number="cfg.water.target" type="number" min="2" max="20" dir="ltr" /></label>
        <label><span>یادآوری پیاده‌روی</span><input v-model="cfg.walk.remind_at" dir="ltr" /></label>
        <label><span>پرسش «پیاده‌روی کردی؟»</span><input v-model="cfg.walk.ask_at" dir="ltr" /></label>
        <label><span>پیاده‌روی (دقیقه)</span><input v-model.number="cfg.walk.minutes" type="number" min="5" dir="ltr" /></label>
        <label class="w2"><span>یادآوری ثبت غذا (ساعت‌ها)</span><input v-model="mealTimesText" dir="ltr" placeholder="14:30، 21:30" /></label>
        <label><span>گزارش آخر روز</span><input v-model="cfg.day_report_at" dir="ltr" /></label>
        <label><span>هدف سبزیجات (گرم)</span><input v-model.number="cfg.veg_target_g" type="number" min="50" dir="ltr" /></label>
        <label><span>احوال‌پرسی هر چند روز</span><input v-model.number="cfg.checkin.every_days" type="number" min="3" dir="ltr" /></label>
        <label><span>ساعت احوال‌پرسی</span><input v-model="cfg.checkin.at" dir="ltr" /></label>
        <label><span>دعوت ارزیابی: روز</span><input v-model.number="cfg.day40.day" type="number" min="7" dir="ltr" /></label>
        <label><span>مهلت آمدن (روز)</span><input v-model.number="cfg.day40.window_days" type="number" min="1" dir="ltr" /></label>
        <label><span>ساعت دعوت ارزیابی</span><input v-model="cfg.day40.at" dir="ltr" /></label>
        <label><span>یادآوری جلسهٔ فردا</span><input v-model="cfg.session_reminder_at" dir="ltr" /></label>
      </div>
    </div>

    <div class="grp">
      <h3>متن پیام‌ها</h3>
      <p class="cs-sub">
        متغیرها: <code>{نام}</code> <code>{روز}</code> (روز برنامه) <code>{مهلت}</code> <code>{وعده}</code> <code>{لیوان}</code> <code>{هدف}</code> <code>{دقیقه}</code>
        <code>{تاریخ}</code> <code>{ساعت}</code> <code>{درمان}</code>
      </p>
      <div class="texts">
        <label v-for="t in TEXTS" :key="t.key" :class="{ long: t.long }">
          <span class="tl">{{ t.t }} <button v-if="cfg.texts[t.key] !== defaults.texts[t.key]" type="button" class="lnk" @click="resetText(t.key)">متن پیش‌فرض</button></span>
          <textarea v-if="t.long" v-model="cfg.texts[t.key]" :rows="t.key === 'aftercare_body' ? 9 : 3" />
          <input v-else v-model="cfg.texts[t.key]" />
        </label>
      </div>
    </div>

    <div class="grp two">
      <div>
        <h3>نواحی اندازه‌گیری</h3>
        <p class="cs-sub">منشی در پروندهٔ مراجع، سایز این نواحی را وارد می‌کند.</p>
        <div v-for="(a, i) in cfg.areas" :key="i" class="area-row">
          <input v-model="a.label" placeholder="نام ناحیه" />
          <input v-model="a.key" dir="ltr" class="key" title="شناسهٔ انگلیسی (عوض نکنید اگر اندازه ثبت شده)" />
          <button type="button" class="lnk red" @click="cfg.areas.splice(i, 1)">حذف</button>
        </div>
        <button type="button" class="lnk" @click="addArea">+ افزودن ناحیه</button>
      </div>
      <div>
        <h3>نوع درمان‌ها</h3>
        <p class="cs-sub">هر خط یک مورد؛ هنگام ثبت جلسه پیشنهاد می‌شود.</p>
        <textarea v-model="treatmentsText" rows="7" />
      </div>
    </div>

    <div class="grp">
      <h3>بنر صفحهٔ اول اپ</h3>
      <div class="times">
        <label class="w2"><span>عنوان</span><input v-model="cfg.banner.title" /></label>
        <label class="w2"><span>توضیح</span><input v-model="cfg.banner.subtitle" /></label>
        <label><span>متن دکمه</span><input v-model="cfg.banner.cta" /></label>
        <label><span>لینک دکمه</span><input v-model="cfg.banner.url" dir="ltr" /></label>
      </div>
    </div>
  </div>
</template>

<style scoped>
.cs { display: flex; flex-direction: column; gap: 18px; }
.grp { display: flex; flex-direction: column; gap: 10px; }
.grp + .grp { border-top: 1px solid rgb(13 42 33 / 0.08); padding-top: 16px; }
.grp.two { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; }
.grp.two > div { display: flex; flex-direction: column; gap: 8px; }
h3 { margin: 0; font-size: 14.5px; font-weight: 900; }
.cs-sub { margin: 0; font-size: 12px; line-height: 1.9; font-weight: 600; color: #5d6a63; }
.cs-err { color: #a4321f; font-weight: 700; }
code { font-size: 11px; padding: 1px 5px; border-radius: 5px; background: rgb(13 42 33 / 0.06); }
.feat-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; }
.feat { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border-radius: 11px; background: rgb(255 255 255 / 0.6); border: 1px solid rgb(13 42 33 / 0.08); cursor: pointer; }
.feat.on { border-color: rgb(27 110 82 / 0.45); background: rgb(27 110 82 / 0.06); }
.feat input { margin-top: 3px; accent-color: #1b6e52; width: 16px; height: 16px; min-height: 0; }
.f-t { display: flex; flex-direction: column; gap: 2px; }
.f-t b { font-size: 12.5px; }
.f-t small { font-size: 11px; color: #6a776f; font-weight: 600; line-height: 1.6; }
.times { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
.times .w2 { grid-column: span 2; }
label { display: flex; flex-direction: column; gap: 5px; font-size: 11.5px; font-weight: 800; color: #4f5d56; }
input, textarea { min-height: 38px; padding: 8px 10px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.14); background: #fff; font: 600 13px/1.8 Vazirmatn, sans-serif; color: #0d2a21; min-width: 0; box-sizing: border-box; width: 100%; }
textarea { resize: vertical; }
.texts { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 10px; }
.texts .long { grid-column: 1 / -1; }
.tl { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.lnk { border: 0; background: none; cursor: pointer; font: 800 11.5px Vazirmatn, sans-serif; color: #1b6e52; padding: 4px 0; align-self: flex-start; }
.lnk.red { color: #a4321f; }
.area-row { display: grid; grid-template-columns: 1fr 110px auto; gap: 6px; align-items: center; }
.area-row .key { font-family: ui-monospace, monospace; font-size: 12px; }
@media (max-width: 640px) {
  .times .w2 { grid-column: 1 / -1; }
}
</style>
