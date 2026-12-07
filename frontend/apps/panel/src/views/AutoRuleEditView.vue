<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const route = useRoute()
const router = useRouter()
const toast = usePanelToastStore()

const ruleId = computed(() => (route.params.id && route.params.id !== 'new' ? Number(route.params.id) : null))

const name = ref('یادآوری وعدهٔ ثبت‌نشده')
const enabled = ref(true)
const triggerType = ref('miss_meal')
const paramN = ref(2)
const mealScope = ref('any')
const sendTime = ref('21:00')
const dietFilter = ref('')
const pkgFilter = ref('')
const maxFrequency = ref<'daily' | 'weekly' | 'once'>('daily')
const useApp = ref(true)
const useSms = ref(false)
const body = ref('{نام} جان، {وعده} هنوز ثبت نشده. با ثبت دقیق، برنامه‌ات درست‌تر تنظیم می‌شود.')
const smsTemplateId = ref<number | null>(null)
const estimateCount = ref<number>(0)
const saving = ref(false)
const testing = ref(false)

const diets = ref<any[]>([])
const packages = ref<any[]>([])
const smsTemplates = ref<any[]>([])

const CONDS: Record<string, { t: string; d: string; icon: string; nLabel: string | null; bg: string; fg: string }> = {
  miss_meal: { t: 'ثبت‌نکردن یک وعده', d: 'بعد از تمام شدن بازهٔ وعده', icon: 'M12 9v4M12 17h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z', nLabel: null, bg: 'rgb(210 154 30 / 0.16)', fg: '#7a5410' },
  no_log: { t: 'هیچ ثبتی در روز', d: 'تا ساعت مشخص', icon: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2', nLabel: null, bg: 'rgb(200 65 47 / 0.1)', fg: '#a4321f' },
  no_log_streak: { t: 'چند روز بدون ثبت', d: 'N روز پشت سر هم', icon: 'M4 5h16v15H4zM4 10h16M9 3v4M15 3v4', nLabel: 'تعداد روز', bg: 'rgb(200 65 47 / 0.1)', fg: '#a4321f' },
  all_meals: { t: 'ثبت همهٔ وعده‌ها', d: 'تشویق در پایان روز یا N روز پیاپی', icon: 'M20 6 9 17l-5-5', nLabel: 'چند روز پیاپی', bg: 'rgb(27 110 82 / 0.12)', fg: '#14553f' },
  start_day: { t: 'روز N از شروع دوره', d: 'مثلاً روز ۱ یا ۷', icon: 'M13 3 4 14h7l-1 7 9-11h-7z', nLabel: 'روز چندم', bg: 'rgb(27 110 82 / 0.12)', fg: '#14553f' },
  end_before: { t: 'N روز مانده به پایان', d: 'برای تمدید', icon: 'M3 7l9-4 9 4-9 4zM3 7v10l9 4 9-4V7', nLabel: 'روز مانده', bg: 'rgb(201 162 90 / 0.2)', fg: '#7a5a22' },
  after_end: { t: 'N روز بعد از پایان', d: 'و تمدید نکرده', icon: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5', nLabel: 'روز بعد', bg: 'rgb(201 162 90 / 0.2)', fg: '#7a5a22' },
  over_cap: { t: 'عبور از سقف کالری', d: 'بلافاصله بعد از ثبت', icon: 'M12 19V5M5 12l7-7 7 7', nLabel: null, bg: 'rgb(200 65 47 / 0.1)', fg: '#a4321f' },
}

const curCond = computed(() => CONDS[triggerType.value] || CONDS.miss_meal)
const VARS = ['{نام}', '{وعده}', '{روز_مانده}', '{تاریخ_پایان}']

async function refreshEstimate() {
  try {
    const { data } = await panelApi.post('/auto-rules/estimate', {
      filters: {
        diet_template_id: dietFilter.value ? Number(dietFilter.value) : null,
        package_id: pkgFilter.value ? Number(pkgFilter.value) : null,
      },
    })
    estimateCount.value = Number(data.estimated_count ?? data.estimated_recipients ?? 0)
  } catch {
    estimateCount.value = 0
  }
}

onMounted(async () => {
  try {
    const [dRes, pRes, rRes] = await Promise.all([
      panelApi.get('/diet-templates'),
      panelApi.get('/packages'),
      panelApi.get('/auto-rules'),
    ])
    diets.value = dRes.data.templates || dRes.data.diet_templates || []
    packages.value = pRes.data.packages || []
    smsTemplates.value = rRes.data.sms_templates || []
    if (smsTemplates.value.length && !smsTemplateId.value) smsTemplateId.value = smsTemplates.value[0].id

    if (ruleId.value) {
      const { data } = await panelApi.get(`/auto-rules/${ruleId.value}`)
      const r = data.rule || data
      name.value = r.title || r.name || ''
      enabled.value = Boolean(r.is_active ?? r.enabled)
      triggerType.value = r.condition_type || 'miss_meal'
      paramN.value = Number(r.condition_params?.n || 2)
      mealScope.value = r.condition_params?.meal || 'any'
      sendTime.value = r.condition_params?.send_time || ''
      maxFrequency.value = r.frequency_cap || 'daily'
      useApp.value = Boolean(r.channel_app)
      useSms.value = Boolean(r.channel_sms)
      body.value = r.app_body || ''
      smsTemplateId.value = r.sms_template_id || smsTemplateId.value
    }
    await refreshEstimate()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
})

watch([triggerType, paramN, dietFilter, pkgFilter], refreshEstimate)

const summaryText = computed(() => {
  const when = curCond.value.nLabel ? `${curCond.value.nLabel}: ${toFaDigits(paramN.value)}` : curCond.value.d
  const chs = [useApp.value ? 'پیغام داخل اپ' : '', useSms.value ? 'پیامک' : ''].filter(Boolean).join(' و ')
  return `وقتی «${curCond.value.t}» (${when})${sendTime.value ? `، ساعت ${toFaDigits(sendTime.value)}` : '، بلافاصله'}، ${chs || '—'} فرستاده می‌شود.`
})

const selectedSmsTemplate = computed(() => smsTemplates.value.find((t) => t.id === smsTemplateId.value) || null)

const SAMPLE_VARS: Record<string, string> = {
  '{نام}': 'سارا',
  '{وعده}': 'ناهار',
  '{روز_مانده}': '۳',
  '{تاریخ_پایان}': '۲ دی',
  '%param1%': 'سارا',
  '%param2%': 'ناهار',
  '%param3%': '۳',
  '%name%': 'سارا',
  '%meal%': 'ناهار',
  '%days%': '۳',
}

function fillPreviewVars(text: string): string {
  let out = text || ''
  for (const [k, v] of Object.entries(SAMPLE_VARS)) {
    out = out.replaceAll(k, v)
  }
  return out
}

const appPreview = computed(() => fillPreviewVars(body.value))

const smsPreview = computed(() => {
  const raw = selectedSmsTemplate.value?.preview_text || selectedSmsTemplate.value?.body || selectedSmsTemplate.value?.template_body || appPreview.value
  return fillPreviewVars(String(raw || ''))
})

async function save() {
  if (!useApp.value && !useSms.value) {
    toast.error('دست‌کم یک کانال ارسال انتخاب کنید.')
    return
  }
  saving.value = true
  try {
    const payload = {
      title: name.value.trim(),
      is_active: enabled.value,
      condition_type: triggerType.value,
      condition_params: { n: paramN.value, meal: mealScope.value, send_time: sendTime.value || null },
      filters: {
        diet_template_id: dietFilter.value ? Number(dietFilter.value) : null,
        package_id: pkgFilter.value ? Number(pkgFilter.value) : null,
      },
      frequency_cap: maxFrequency.value,
      channel_app: useApp.value,
      channel_sms: useSms.value,
      app_body: body.value,
      sms_template_id: useSms.value ? smsTemplateId.value : null,
    }
    if (ruleId.value) {
      await panelApi.patch(`/auto-rules/${ruleId.value}`, payload)
    } else {
      await panelApi.post('/auto-rules', payload)
    }
    toast.ok('قانون ذخیره شد.')
    router.push('/auto-rules')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

async function testSend() {
  testing.value = true
  try {
    await panelApi.post('/auto-rules/test-send', {
      mobile: '09121112233',
      channel_sms: useSms.value,
      app_body: appPreview.value,
      sms_template_id: useSms.value ? smsTemplateId.value : null,
    })
    toast.ok('پیام آزمایشی برای مدیر ارسال شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    testing.value = false
  }
}
</script>

<template>
  <div class="ae-wrap">
    <div class="hdr-bar">
      <div>
        <router-link to="/auto-rules" class="crumb">پیام‌های خودکار ›</router-link>
        <h1 class="h1">{{ ruleId ? 'ویرایش قانون' : 'قانون جدید' }}</h1>
      </div>
      <div class="hdr-r">
        <button type="button" class="toggle" @click="enabled = !enabled">
          <span class="sw" :class="{ on: enabled }" />
          {{ enabled ? 'فعال' : 'غیرفعال' }}
        </button>
        <router-link to="/auto-rules" class="btn gh">انصراف</router-link>
        <button type="button" class="btn pri" :disabled="saving" data-testid="save-auto-rule" @click="save">
          {{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ قانون' }}
        </button>
      </div>
    </div>

    <div class="layout">
      <div class="col-main">
        <label class="fld card" style="padding: 16px">
          نام قانون (فقط برای مدیر)
          <input v-model="name" class="inp title-in" data-testid="auto-rule-name" />
        </label>

        <section class="stp">
          <div class="stp-h"><i>۱</i><b>چه زمانی فرستاده شود؟</b></div>
          <div class="cond-grid">
            <button
              v-for="(c, key) in CONDS"
              :key="key"
              type="button"
              class="cond"
              :class="{ on: triggerType === key }"
              @click="triggerType = String(key)"
            >
              <span class="ic" :style="{ background: c.bg, color: c.fg }">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path :d="c.icon" /></svg>
              </span>
              <span class="cond-txt"><b>{{ c.t }}</b><span class="sub" style="font-size: 11px">{{ c.d }}</span></span>
            </button>
          </div>
          <div class="grid-3">
            <label v-if="curCond.nLabel" class="fld">{{ curCond.nLabel }}<input v-model.number="paramN" type="number" min="1" class="inp" /></label>
            <label v-if="triggerType === 'miss_meal'" class="fld">
              کدام وعده
              <select v-model="mealScope" class="sel">
                <option value="any">هر وعده‌ای از برنامهٔ مراجع</option>
                <option value="صبحانه">صبحانه</option>
                <option value="ناهار">ناهار</option>
                <option value="شام">شام</option>
              </select>
            </label>
            <label class="fld">ساعت ارسال<input v-model="sendTime" type="time" class="inp" dir="ltr" /></label>
          </div>
        </section>

        <section class="stp">
          <div class="stp-h"><i>۲</i><b>برای چه کسانی؟</b></div>
          <div class="grid-3">
            <label class="fld">
              الگوی رژیم
              <select v-model="dietFilter" class="sel">
                <option value="">همهٔ الگوها</option>
                <option v-for="d in diets" :key="d.id" :value="String(d.id)">{{ d.name_fa || d.name }}</option>
              </select>
            </label>
            <label class="fld">
              بسته
              <select v-model="pkgFilter" class="sel">
                <option value="">همهٔ بسته‌ها</option>
                <option v-for="p in packages" :key="p.id" :value="String(p.id)">{{ p.name_fa || p.name }}</option>
              </select>
            </label>
            <label class="fld">
              حداکثر تکرار برای هر مراجع
              <select v-model="maxFrequency" class="sel">
                <option value="daily">یک بار در روز</option>
                <option value="weekly">یک بار در هفته</option>
                <option value="once">فقط یک بار</option>
              </select>
            </label>
          </div>
        </section>

        <section class="stp">
          <div class="stp-h"><i>۳</i><b>از چه راهی و با چه متنی؟</b></div>
          <div class="ch-row">
            <button type="button" class="chip" :class="{ on: useApp }" @click="useApp = !useApp">پیغام داخل اپ + اعلان گوشی</button>
            <button type="button" class="chip" :class="{ on: useSms }" @click="useSms = !useSms">پیامک</button>
          </div>
          <div v-if="useApp" class="fld">
            <span>متن پیغام داخل اپ</span>
            <textarea v-model="body" />
            <div class="vars-row">
              <span class="sub" style="font-size: 11px">متغیرها:</span>
              <button v-for="v in VARS" :key="v" type="button" class="var" @click="body += v">{{ v }}</button>
            </div>
          </div>
          <div v-if="useSms" class="fld">
            <span>الگوی پیامک</span>
            <select v-model.number="smsTemplateId" class="sel" dir="ltr">
              <option v-for="t in smsTemplates" :key="t.id" :value="t.id">{{ t.provider_name }} — {{ t.title }}</option>
            </select>
            <span class="sub" style="font-size: 11px">الگوها در <router-link to="/settings" style="color: #14553f; font-weight: 800">تنظیمات › پیامک</router-link> تعریف می‌شوند.</span>
          </div>
        </section>
      </div>

      <aside class="card prev-col">
        <h2 class="h2">خلاصه و پیش‌نمایش</h2>
        <div class="sum-box">{{ summaryText }}</div>
        <template v-if="useApp">
          <span class="sub">داخل اپ</span>
          <div class="bub app-bub">{{ appPreview }}</div>
        </template>
        <template v-if="useSms">
          <span class="sub">پیامک (<span dir="ltr">{{ selectedSmsTemplate?.provider_name || '—' }}</span>)</span>
          <div class="bub sms-bub">{{ smsPreview }}</div>
        </template>
        <div class="est-box">
          اگر الان فعال شود، امروز حدود <b>{{ toFaDigits(estimateCount) }}</b> مراجع این پیام را می‌گیرند.
        </div>
        <button type="button" class="btn gh" :disabled="testing" @click="testSend">
          {{ testing ? 'در حال ارسال…' : 'ارسال آزمایشی به من' }}
        </button>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.ae-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.hdr-r { display: flex; gap: 8px; align-items: center; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; text-decoration: none; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.col-main { flex: 2 1 560px; min-width: 0; display: flex; flex-direction: column; gap: 14px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.stp { display: flex; flex-direction: column; gap: 14px; padding: 18px; border-radius: 14px; background: rgb(255 255 255 / 0.6); border: 1px solid rgb(13 42 33 / 0.06); }
.stp-h { display: flex; align-items: center; gap: 10px; }
.stp-h i { font-style: normal; width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; font-size: 13px; font-weight: 900; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.stp-h b { font-size: 15px; font-weight: 900; }
.cond-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px; }
.cond { display: flex; align-items: center; gap: 10px; text-align: right; padding: 12px; border-radius: 11px; border: 1px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.8); cursor: pointer; color: #0d2a21; font-family: Vazirmatn, sans-serif; }
.cond.on { border-color: #1b6e52; box-shadow: 0 0 0 1.5px #1b6e52; background: #ffffff; }
.cond .ic { width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center; flex: 0 0 auto; }
.cond-txt { display: flex; flex-direction: column; gap: 2px; }
.cond-txt b { font-size: 13px; }
.grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; }
.fld { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.inp, .sel { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.title-in { height: 46px; font-size: 15px; font-weight: 800; }
textarea { width: 100%; min-height: 84px; resize: vertical; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 10px 12px; font: 500 13px/1.8 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.ch-row { display: flex; flex-wrap: wrap; gap: 8px; }
.chip { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border-radius: 10px; border: 1.5px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.8); cursor: pointer; font: 800 13px/1 Vazirmatn, sans-serif; color: #34433c; }
.chip.on { border-color: #1b6e52; background: rgb(27 110 82 / 0.1); color: #0f4a37; }
.vars-row { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.var { font: 700 11px/1 Vazirmatn, sans-serif; padding: 5px 8px; border-radius: 6px; border: 1px dashed rgb(13 42 33 / 0.2); background: transparent; cursor: pointer; color: #34433c; }
.prev-col { flex: 1 1 320px; position: sticky; top: 16px; display: flex; flex-direction: column; gap: 12px; }
.sum-box { padding: 12px; border-radius: 10px; background: rgb(13 42 33 / 0.04); font-size: 13px; line-height: 2; }
.bub { padding: 12px 14px; border-radius: 14px 14px 4px 14px; font-size: 13px; line-height: 1.9; }
.app-bub { background: #ffffff; border: 1px solid rgb(13 42 33 / 0.08); }
.sms-bub { background: rgb(27 110 82 / 0.08); }
.est-box { padding: 10px 12px; border-radius: 10px; background: rgb(201 162 90 / 0.12); font-size: 12px; line-height: 1.9; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 700 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .layout { flex-direction: column; }
  .col-main, .prev-col { flex: 1 1 auto; width: 100%; position: static; }
  .cond-grid { grid-template-columns: 1fr; }
  .grid-3 { grid-template-columns: 1fr; }
  .inp, .sel, textarea { font-size: 16px; }
  .inp, .sel { height: 44px; }
  .chip { min-height: 48px; width: 100%; justify-content: center; }
  .hdr-r { width: 100%; flex-wrap: wrap; }
  .hdr-r .btn { flex: 1; min-height: 44px; }
  .btn { min-height: 44px; }
}
</style>
