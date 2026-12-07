<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'
import CareSettingsPanel from '../components/CareSettingsPanel.vue'

const toast = usePanelToastStore()
const tab = ref<'ai' | 'sms' | 'push' | 'care' | 'app' | 'meals'>('sms')
const careRef = ref<InstanceType<typeof CareSettingsPanel> | null>(null)
const saving = ref(false)

const ai = reactive({
  provider: 'openai',
  base_url: 'https://api.openai.com/v1',
  model_food: 'gpt-4.1-mini',
  model_inbody: 'gpt-4.1-mini',
  api_key: '',
  has_api_key: false,
  daily_limit: 40,
  confidence_threshold: 75,
  socks_enabled: false,
  socks_host: '',
  socks_port: null as number | null,
  socks_username: '',
  socks_password: '',
  has_socks_password: false,
})

const sms = reactive({
  provider: 'shsms',
  endpoint: '',
  api_key: '',
  has_api_key: false,
  otp_template: 'app-otp',
  sandbox: true,
  window_from: '08:00',
  window_to: '22:00',
  daily_cap: 3,
})

const clinic = reactive({
  name: 'Heidari Diet',
  phone: '',
  phone_mobile: '',
  whatsapp: '',
  address: '',
  instagram: '',
  hours: '',
})

const smsTemplates = ref<any[]>([])
const selTplIdx = ref(0)
const mealTypes = ref<any[]>([])
const formFields = ref<any[]>([])
const testPhone = ref('')

// phone notifications (Web Push)
const push = reactive({
  loaded: false,
  configured: false,
  enabled: true,
  use_proxy: true,
  proxy_ready: false,
  proxy_label: null as string | null,
  last_error: null as string | null,
  stats: { clients: 0, active_clients: 0, devices: 0, android: 0, ios: 0, sent_7d: 0, failed_7d: 0, expired_7d: 0 },
})
async function loadPush() {
  try {
    const { data } = await panelApi.get('/settings/push')
    Object.assign(push, data, { loaded: true })
  } catch {
    push.loaded = true
  }
}
const pushCoverage = computed(() => (push.stats.active_clients ? Math.round((push.stats.clients / push.stats.active_clients) * 100) : 0))

const TABS = [
  { id: 'ai' as const, t: 'هوش مصنوعی', d: 'تحلیل غذا و InBody' },
  { id: 'sms' as const, t: 'پیامک', d: 'سرویس، فرستنده، الگوها' },
  { id: 'push' as const, t: 'اعلان‌های گوشی', d: 'نوتیفیکیشن واقعی روی گوشی مراجعان' },
  { id: 'care' as const, t: 'پیگیری مراجع', d: 'آب، پیاده‌روی، مراقبت‌ها، روز ۴۰، متن‌ها' },
  { id: 'app' as const, t: 'اپ', d: 'فیلدها و رفتار اپ مراجع' },
  { id: 'meals' as const, t: 'وعده‌ها', d: 'نام و بازهٔ زمانی وعده‌ها' },
]

const VARS = [
  { v: 'name', t: 'نام کوچک مراجع', sample: 'سارا' },
  { v: 'fullname', t: 'نام کامل', sample: 'سارا محمدی' },
  { v: 'meal', t: 'نام وعده', sample: 'ناهار' },
  { v: 'days', t: 'روز مانده / مدت', sample: '۳' },
  { v: 'enddate', t: 'تاریخ پایان', sample: '۲ دی' },
  { v: 'code', t: 'کد ورود', sample: '۴۸۲۱' },
]

async function load() {
  try {
    const { data } = await panelApi.get('/settings')
    Object.assign(ai, data.ai || {})
    Object.assign(sms, data.sms || {})
    Object.assign(clinic, data.clinic || {})
    smsTemplates.value = (data.sms_templates || []).map((t: any) => ({
      ...t,
      params_arr: Object.entries(t.params_map || { token: 'name' }),
    }))
    mealTypes.value = data.meal_types || []
    formFields.value = data.form_fields || []
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(() => void loadPush())
onMounted(load)

const curTpl = computed(() => smsTemplates.value[selTplIdx.value] || null)

const curTplPreview = computed(() => {
  if (!curTpl.value) return ''
  let text = String(curTpl.value.preview_text || '')
  for (const [k, v] of curTpl.value.params_arr || []) {
    const sample = VARS.find((x) => x.v === v)?.sample || String(v)
    text = text.split(`%${k}%`).join(sample)
  }
  return text
})

function newSmsTpl() {
  smsTemplates.value.push({
    id: null,
    provider_name: '',
    title: '',
    status: 'pending',
    preview_text: '%token% جان، ',
    params_arr: [['token', 'name']],
  })
  selTplIdx.value = smsTemplates.value.length - 1
}

async function saveSmsTpl() {
  const t = curTpl.value
  if (!t || !t.provider_name?.trim()) {
    toast.error('نام الگو در پنل پیامک لازم است.')
    return
  }
  const params_map: Record<string, string> = {}
  for (const [k, v] of t.params_arr || []) if (k) params_map[k] = v
  try {
    const payload = {
      provider_name: t.provider_name.trim(),
      title: t.title?.trim() || t.provider_name.trim(),
      params_map,
      preview_text: t.preview_text || '',
      status: t.status || 'approved',
    }
    if (t.id) {
      await panelApi.patch(`/settings/sms-templates/${t.id}`, payload)
    } else {
      await panelApi.post('/settings/sms-templates', payload)
    }
    toast.ok('الگوی پیامک ذخیره شد.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function sendTestSms() {
  const mobile = testPhone.value.trim()
  if (!mobile) {
    toast.error('شماره موبایل برای تست لازم است.')
    return
  }
  try {
    const { data } = await panelApi.post('/settings/sms-test', { mobile })
    const log = data?.log
    if (log && log.status && !['sent', 'delivered', 'queued'].includes(log.status)) {
      toast.error(data?.message || extractErrorMessage({ response: { data, status: 422 } }))
      return
    }
    toast.ok(data?.message || (log?.is_sandbox ? 'ثبت در Sandbox (بدون ارسال واقعی).' : 'پیامک آزمایشی ارسال شد.'))
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function toggleFormField(f: any, key: 'is_visible' | 'is_required') {
  try {
    const next: Record<string, any> = { [key]: !f[key] }
    if (key === 'is_visible' && f.is_visible) next.is_required = false
    await panelApi.patch(`/settings/form-fields/${f.id}`, next)
    Object.assign(f, next)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

function addMealRow() {
  mealTypes.value.push({ id: null, name: 'وعدهٔ جدید', window_start: '12:00', window_end: '15:00', is_active: true })
}

async function saveMealRow(m: any) {
  try {
    const payload = {
      name: m.name,
      window_start: m.window_start || null,
      window_end: m.window_end || null,
      is_active: m.is_active !== false,
    }
    if (m.id) await panelApi.patch(`/settings/meal-types/${m.id}`, payload)
    else await panelApi.post('/settings/meal-types', payload)
    toast.ok('وعده ذخیره شد.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function saveTab() {
  saving.value = true
  try {
    if (tab.value === 'ai') {
      await panelApi.patch('/settings/ai', {
        provider: ai.provider,
        base_url: ai.base_url,
        model_food: ai.model_food,
        model_inbody: ai.model_inbody,
        api_key: ai.api_key || undefined,
        socks_enabled: !!ai.socks_enabled,
        socks_host: (ai.socks_host || '').trim(),
        socks_port: ai.socks_port ? Number(ai.socks_port) : null,
        socks_username: (ai.socks_username || '').trim(),
        socks_password: ai.socks_password || undefined,
      })
      ai.api_key = ''
      ai.socks_password = ''
    } else if (tab.value === 'sms') {
      await panelApi.patch('/settings/sms', {
        provider: sms.provider,
        endpoint: sms.endpoint,
        api_key: sms.api_key || undefined,
        otp_template: (sms.otp_template || '').trim() || 'app-otp',
        sandbox: sms.sandbox,
        window_from: sms.window_from,
        window_to: sms.window_to,
        daily_cap: sms.daily_cap,
      })
    } else if (tab.value === 'push') {
      await panelApi.patch('/settings/push', { enabled: !!push.enabled, use_proxy: !!push.use_proxy })
      await loadPush()
    } else if (tab.value === 'care') {
      await careRef.value?.save()
      saving.value = false
      return
    } else if (tab.value === 'app') {
      await panelApi.patch('/settings/clinic', {
        name: clinic.name,
        phone: clinic.phone,
        phone_mobile: clinic.phone_mobile,
        whatsapp: clinic.whatsapp,
        address: clinic.address,
        instagram: clinic.instagram,
        hours: clinic.hours,
      })
    } else if (tab.value === 'meals') {
      for (const m of mealTypes.value) {
        await saveMealRow(m)
      }
      saving.value = false
      return
    }
    toast.ok('تنظیمات ذخیره شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="set-wrap">
    <div>
      <span class="crumb">سیستم</span>
      <h1 class="h1">تنظیمات</h1>
    </div>

    <div class="layout">
      <nav class="card stabs" aria-label="بخش‌های تنظیمات">
        <button v-for="t in TABS" :key="t.id" type="button" class="st" :class="{ on: tab === t.id }" @click="tab = t.id">
          <b>{{ t.t }}</b>
          <span>{{ t.d }}</span>
        </button>
        <router-link to="/usage" class="st usage-link">
          <b>مصرف و هزینه‌ها</b>
          <span>گزارش مصرف API و پیامک</span>
        </router-link>
      </nav>

      <section class="card main-col">
        <!-- AI tab -->
        <template v-if="tab === 'ai'">
          <div class="grp">
            <div class="row-between">
              <h3>اتصال سرویس تحلیل</h3>
              <span class="ok"><i />{{ ai.has_api_key ? 'کلید API تنظیم شده' : 'حالت آزمایشی (Stub)' }}</span>
            </div>
            <div class="g2">
              <label class="fld">سرویس‌دهنده<select v-model="ai.provider" class="sel"><option value="openai">OpenAI</option><option value="stub">آزمایشی (Stub)</option></select></label>
              <label class="fld">مدل تحلیل غذا<input v-model="ai.model_food" class="inp" dir="ltr" /></label>
              <label class="fld">مدل استخراج InBody<input v-model="ai.model_inbody" class="inp" dir="ltr" /></label>
              <label class="fld">کلید API جدید<input v-model="ai.api_key" type="password" class="inp" dir="ltr" placeholder="برای تغییر وارد کنید…" /></label>
            </div>
          </div>

          <div class="grp socks-grp">
            <div class="row-between">
              <div>
                <h3>پروکسی SOCKS (VPN)</h3>
                <span class="sub" style="font-size: 11.5px">همهٔ درخواست‌های OpenAI از این پروکسی عبور می‌کنند</span>
              </div>
              <button type="button" class="toggle" @click="ai.socks_enabled = !ai.socks_enabled">
                <span class="sw" :class="{ on: ai.socks_enabled }" />
                {{ ai.socks_enabled ? 'فعال' : 'غیرفعال' }}
              </button>
            </div>
            <div class="g2" :class="{ dim: !ai.socks_enabled }">
              <label class="fld">میزبان SOCKS<input v-model="ai.socks_host" class="inp" dir="ltr" placeholder="127.0.0.1" :disabled="!ai.socks_enabled" /></label>
              <label class="fld">پورت<input v-model.number="ai.socks_port" type="number" class="inp" dir="ltr" placeholder="1080" :disabled="!ai.socks_enabled" /></label>
              <label class="fld">نام کاربری<input v-model="ai.socks_username" class="inp" dir="ltr" autocomplete="off" :disabled="!ai.socks_enabled" /></label>
              <label class="fld">
                رمز عبور
                <input
                  v-model="ai.socks_password"
                  type="password"
                  class="inp"
                  dir="ltr"
                  autocomplete="new-password"
                  :placeholder="ai.has_socks_password ? 'ذخیره شده — برای تغییر وارد کنید…' : 'اختیاری'"
                  :disabled="!ai.socks_enabled"
                />
              </label>
            </div>
            <span v-if="ai.socks_enabled && ai.has_socks_password" class="ok"><i />رمز SOCKS ذخیره و رمزنگاری شده است</span>
          </div>

          <div class="grp">
            <h3>حد اطمینان InBody</h3>
            <label class="fld">
              حد اطمینان برای علامت «بررسی کن»: {{ toFaDigits(ai.confidence_threshold) }}٪
              <input v-model.number="ai.confidence_threshold" class="rng" type="range" min="50" max="95" />
            </label>
          </div>
        </template>

        <!-- SMS tab -->
        <template v-else-if="tab === 'sms'">
          <div class="grp">
            <div class="row-between">
              <h3>اتصال سرویس پیامک</h3>
              <span class="ok"><i />{{ sms.sandbox ? 'حالت آزمایشی (Sandbox)' : 'متصل (عملیاتی)' }}</span>
            </div>
            <div class="g2">
              <label class="fld">سرویس‌دهنده<select v-model="sms.provider" class="sel"><option value="shsms">SHSMS</option><option value="stub">آزمایشی</option></select></label>
              <label class="fld">آدرس وب‌سرویس<input v-model="sms.endpoint" class="inp" dir="ltr" /></label>
              <label class="fld">کلید API<input v-model="sms.api_key" type="password" class="inp" dir="ltr" placeholder="برای تغییر وارد کنید…" /></label>
              <label class="fld">
                نام الگوی OTP ورود (SHSMS)
                <input
                  v-model="sms.otp_template"
                  class="inp"
                  dir="ltr"
                  list="otp-template-keys"
                  placeholder="app-otp"
                />
                <datalist id="otp-template-keys">
                  <option v-for="t in smsTemplates.filter((x) => x.provider_name)" :key="t.id || t.provider_name" :value="t.provider_name" />
                </datalist>
                <span class="sub" style="font-size: 11px; margin-top: 4px">همان نام تأییدشده در پنل پیامک؛ با تغییر اینجا ارسال OTP بدون دیپلوی عوض می‌شود.</span>
              </label>
              <label class="fld">سقف پیامک هر مراجع در روز<input v-model.number="sms.daily_cap" type="number" class="inp" /></label>
              <label class="fld">
                ساعت مجاز ارسال
                <span class="time-row">
                  <input v-model="sms.window_from" type="time" class="inp" dir="ltr" />
                  <span class="sub">تا</span>
                  <input v-model="sms.window_to" type="time" class="inp" dir="ltr" />
                </span>
              </label>
              <div class="fld" style="justify-content: flex-end">
                <button type="button" class="toggle" @click="sms.sandbox = !sms.sandbox">
                  <span class="sw" :class="{ on: sms.sandbox }" />حالت آزمایشی (عدم ارسال واقعی)
                </button>
              </div>
            </div>
            <div class="test-row">
              <input v-model="testPhone" class="inp" dir="ltr" placeholder="0912…" style="max-width: 200px" />
              <button type="button" class="btn gh" @click="sendTestSms">ارسال پیامک آزمایشی</button>
            </div>
          </div>

          <div class="tpl-split">
            <div class="grp tpl-list">
              <div class="row-between">
                <h3>الگوهای پیامک</h3>
                <button type="button" class="btn pri sm" @click="newSmsTpl">+ تعریف الگو</button>
              </div>
              <button
                v-for="(t, i) in smsTemplates"
                :key="t.id || i"
                type="button"
                class="ti"
                :class="{ on: selTplIdx === i }"
                @click="selTplIdx = i"
              >
                <span class="ti-txt">
                  <b dir="ltr">{{ t.provider_name || 'الگوی جدید' }}</b>
                  <span class="sub" style="font-size: 11px">{{ t.title || '—' }}</span>
                </span>
                <span class="pill" :class="t.status === 'approved' ? 'green' : 'warn'">
                  {{ t.status === 'approved' ? 'تأییدشده' : 'در انتظار' }}
                </span>
              </button>
            </div>

            <div v-if="curTpl" class="grp tpl-edit">
              <h3>تعریف الگو</h3>
              <div class="g2">
                <label class="fld">نام الگو در پنل پیامک<input v-model="curTpl.provider_name" class="inp" dir="ltr" /></label>
                <label class="fld">عنوان فارسی<input v-model="curTpl.title" class="inp" /></label>
              </div>
              <div class="fld">
                <span>پارامترها ← مقدار از سیستم</span>
                <div v-for="(p, j) in curTpl.params_arr" :key="j" class="param-row">
                  <input v-model="p[0]" class="inp" dir="ltr" />
                  <select v-model="p[1]" class="sel">
                    <option v-for="v in VARS" :key="v.v" :value="v.v">{{ v.t }}</option>
                  </select>
                  <button type="button" class="ib" @click="curTpl.params_arr.splice(j, 1)">×</button>
                </div>
                <button type="button" class="btn gh sm" style="align-self: flex-start" @click="curTpl.params_arr.push([`token${curTpl.params_arr.length + 1}`, 'name'])">
                  + پارامتر
                </button>
              </div>
              <label class="fld">متن تأییدشده (برای پیش‌نمایش)<textarea v-model="curTpl.preview_text" /></label>
              <div class="prev-bub">{{ curTplPreview }}</div>
              <button type="button" class="btn pri" @click="saveSmsTpl">ذخیرهٔ الگو</button>
            </div>
          </div>
        </template>

        <!-- App tab -->
        <!-- Push tab -->
        <template v-else-if="tab === 'push'">
          <div class="grp">
            <div class="row-between">
              <h3>اعلان واقعی روی گوشی مراجعان</h3>
              <span v-if="!push.loaded" class="sub">در حال بارگذاری…</span>
              <span v-else-if="!push.configured" class="bad"><i />کلید سرور ساخته نشده</span>
              <span v-else-if="!push.enabled" class="bad"><i />خاموش</span>
              <span v-else class="ok"><i />فعال</span>
            </div>
            <span class="sub" style="font-size: 12px; line-height: 1.9">
              هر پیامی که داخل اپ برای مراجع ثبت شود (ارسال همگانی، پیام‌های خودکار، تمدید، مقالهٔ جدید) و هر پیام مشاور در چت،
              به‌صورت اعلان واقعی — با لوگو، حتی وقتی گوشی قفل است — روی گوشی مراجع هم می‌آید. مراجع باید یک‌بار در اپ «روشن کردن اعلان‌ها» را بزند.
            </span>
            <button type="button" class="toggle" data-testid="push-enabled-toggle" @click="push.enabled = !push.enabled">
              <span class="sw" :class="{ on: push.enabled }" />
              {{ push.enabled ? 'ارسال اعلان روشن است' : 'ارسال اعلان خاموش است' }}
            </button>
            <p v-if="push.loaded && !push.configured" class="warn-box">
              روی سرور یک‌بار این دستور را اجرا کنید: <code dir="ltr">php artisan push:vapid</code> و بعد <code dir="ltr">php artisan config:cache</code>
            </p>
          </div>

          <div class="grp">
            <h3>آمار</h3>
            <div class="push-stats">
              <div><b>{{ toFaDigits(push.stats.clients) }}</b><span>مراجع با اعلان فعال</span><small>{{ toFaDigits(pushCoverage) }}٪ از مراجعان فعال</small></div>
              <div><b>{{ toFaDigits(push.stats.devices) }}</b><span>دستگاه</span><small>اندروید {{ toFaDigits(push.stats.android) }} · آیفون {{ toFaDigits(push.stats.ios) }}</small></div>
              <div><b>{{ toFaDigits(push.stats.sent_7d) }}</b><span>اعلان رسیده</span><small>۷ روز اخیر</small></div>
              <div :class="{ red: push.stats.failed_7d }"><b>{{ toFaDigits(push.stats.failed_7d) }}</b><span>خطا</span><small>۷ روز اخیر</small></div>
            </div>
            <p v-if="push.last_error" class="warn-box">آخرین خطا: {{ push.last_error }}</p>
          </div>

          <div class="grp">
            <div class="row-between">
              <h3>ارسال از طریق پروکسی</h3>
              <span v-if="push.use_proxy && push.proxy_ready" class="ok"><i />{{ push.proxy_label }}</span>
              <span v-else-if="push.use_proxy" class="bad"><i />پروکسی تنظیم نشده</span>
            </div>
            <span class="sub" style="font-size: 12px; line-height: 1.9">
              سرورهای اعلان گوگل و اپل از ایران در دسترس نیستند؛ ارسال از همان پروکسی SOCKS بخش «هوش مصنوعی» انجام می‌شود.
            </span>
            <button type="button" class="toggle" @click="push.use_proxy = !push.use_proxy">
              <span class="sw" :class="{ on: push.use_proxy }" />
              {{ push.use_proxy ? 'استفاده از پروکسی هوش مصنوعی' : 'ارسال مستقیم (بدون پروکسی)' }}
            </button>
            <button v-if="push.use_proxy && !push.proxy_ready" type="button" class="btn gh sm" style="align-self: flex-start" @click="tab = 'ai'">تنظیم پروکسی در بخش هوش مصنوعی ←</button>
          </div>
        </template>

        <CareSettingsPanel v-else-if="tab === 'care'" ref="careRef" />

        <template v-else-if="tab === 'app'">
          <div class="grp">
            <h3>فیلدهای فرم مراجع جدید</h3>
            <span class="sub" style="font-size: 11.5px">نام، نام خانوادگی و موبایل همیشه اجباری‌اند. بقیه را روشن یا خاموش کن.</span>
            <div v-for="f in formFields" :key="f.id" class="trow">
              <div><b>{{ f.label }}</b></div>
              <span class="f-togs">
                <button type="button" class="toggle" @click="toggleFormField(f, 'is_visible')">
                  <span class="sw" :class="{ on: f.is_visible }" />نمایش
                </button>
                <button type="button" class="toggle" :disabled="!f.is_visible" @click="toggleFormField(f, 'is_required')">
                  <span class="sw" :class="{ on: f.is_required }" />اجباری
                </button>
              </span>
            </div>
          </div>

          <div class="grp">
            <h3>مشخصات کلینیک و اپ مراجع</h3>
            <div class="g2">
              <label class="fld">نام کلینیک<input v-model="clinic.name" class="inp" /></label>
              <label class="fld">شمارهٔ پشتیبانی (ثابت)<input v-model="clinic.phone" class="inp" dir="ltr" placeholder="021-…" /></label>
              <label class="fld">موبایل پذیرش<input v-model="clinic.phone_mobile" class="inp" dir="ltr" placeholder="0912…" /></label>
              <label class="fld">واتساپ<input v-model="clinic.whatsapp" class="inp" dir="ltr" placeholder="0912…" /></label>
              <label class="fld">آدرس<input v-model="clinic.address" class="inp" /></label>
              <label class="fld">ساعات پاسخ‌گویی<input v-model="clinic.hours" class="inp" /></label>
            </div>
            <span class="sub" style="font-size: 11.5px">این شماره‌ها در مودال «تماس با پشتیبانی / رزرو نوبت» اپ مراجع نمایش داده می‌شوند.</span>
          </div>
        </template>

        <!-- Meals tab -->
        <template v-else>
          <div class="grp">
            <div class="row-between">
              <h3>کتابخانهٔ وعده‌ها</h3>
              <router-link to="/diets" class="btn gh sm">چیدن وعده‌ها در الگوها ←</router-link>
            </div>
            <span class="sub" style="font-size: 11.5px">وعده‌هایی که اینجا تعریف شوند در «الگوهای رژیم» قابل انتخاب‌اند.</span>
            <div class="mt sub" style="font-size: 11px; font-weight: 800">
              <span>نام وعده</span><span>از ساعت</span><span>تا ساعت</span><span />
            </div>
            <div v-for="(m, i) in mealTypes" :key="m.id || i" class="mt">
              <input v-model="m.name" class="inp" />
              <input v-model="m.window_start" type="time" class="inp" dir="ltr" />
              <input v-model="m.window_end" type="time" class="inp" dir="ltr" />
              <button type="button" class="btn gh sm" @click="saveMealRow(m)">ذخیره</button>
            </div>
            <button type="button" class="btn gh" style="align-self: flex-start" @click="addMealRow">+ وعدهٔ جدید</button>
          </div>
        </template>

        <div class="foot-save">
          <button type="button" class="btn pri" :disabled="saving" @click="saveTab">
            {{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ تغییرات' }}
          </button>
        </div>
      </section>
    </div>
  </div>
</template>

<style scoped>
.set-wrap { display: flex; flex-direction: column; gap: 16px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.stabs { flex: 0 0 240px; padding: 10px; display: flex; flex-direction: column; gap: 2px; }
.st { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; text-align: right; width: 100%; border: 0; background: transparent; cursor: pointer; padding: 10px 12px; border-radius: 10px; font-family: Vazirmatn, sans-serif; color: #0d2a21; text-decoration: none; }
.st:hover { background: rgb(255 255 255 / 0.6); }
.st.on { background: #ffffff; box-shadow: 0 0 0 1.5px rgb(27 110 82 / 0.45); }
.st b { font-size: 13.5px; }
.st span { font-size: 11px; font-weight: 600; color: #6a776f; }
.usage-link { margin-top: 8px; border-top: 1px solid rgb(13 42 33 / 0.08); border-radius: 0 0 10px 10px; padding-top: 12px; }
.main-col { flex: 1 1 640px; display: flex; flex-direction: column; gap: 14px; }
.grp { display: flex; flex-direction: column; gap: 12px; padding: 16px; border-radius: 12px; background: rgb(255 255 255 / 0.55); border: 1px solid rgb(13 42 33 / 0.06); }
.grp h3 { margin: 0; font-size: 14px; font-weight: 900; }
.row-between { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.g2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.fld { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.inp, .sel { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
textarea { width: 100%; min-height: 84px; resize: vertical; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 10px 12px; font: 500 13px/1.8 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.ok { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; color: #14553f; }
.ok i { width: 8px; height: 8px; border-radius: 50%; background: #1f8a5f; }
.bad { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; color: #a4321f; }
.bad i { width: 8px; height: 8px; border-radius: 50%; background: #c8452f; }
.warn-box { margin: 0; padding: 10px 12px; border-radius: 10px; background: #fbf1dc; color: #6e4a0e; font-size: 12px; font-weight: 700; line-height: 1.9; }
.warn-box code { background: rgb(0 0 0 / 0.06); padding: 1px 6px; border-radius: 5px; font-size: 11.5px; }
.push-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; }
.push-stats > div { display: flex; flex-direction: column; gap: 2px; padding: 12px; border-radius: 12px; background: #fff; border: 1px solid rgb(13 42 33 / 0.06); }
.push-stats b { font-size: 22px; font-weight: 900; color: #0f4a37; }
.push-stats span { font-size: 12px; font-weight: 800; color: #34433c; }
.push-stats small { font-size: 11px; color: #7a8a82; font-weight: 600; }
.push-stats .red b { color: #a4321f; }
.rng { width: 100%; accent-color: #1b6e52; }
.time-row, .test-row { display: flex; gap: 6px; align-items: center; }
.tpl-split { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-start; }
.tpl-list { flex: 1 1 320px; }
.tpl-edit { flex: 1 1 380px; background: #ffffff; }
.ti { display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%; padding: 10px 12px; border-radius: 10px; border: 1px solid rgb(13 42 33 / 0.07); background: rgb(255 255 255 / 0.7); cursor: pointer; color: #0d2a21; font-family: Vazirmatn, sans-serif; }
.ti.on { background: #ffffff; box-shadow: 0 0 0 1.5px #1b6e52; }
.ti-txt { display: flex; flex-direction: column; gap: 3px; text-align: right; }
.pill { display: inline-flex; font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 6px; }
.pill.green { background: rgb(27 110 82 / 0.1); color: #14553f; }
.pill.warn { background: rgb(210 154 30 / 0.16); color: #7a5410; }
.param-row { display: grid; grid-template-columns: 120px minmax(0, 1fr) 34px; gap: 8px; align-items: center; }
.prev-bub { padding: 12px; border-radius: 12px 12px 4px 12px; background: rgb(27 110 82 / 0.08); font-size: 13px; line-height: 1.9; }
.trow { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0; border-bottom: 1px solid rgb(13 42 33 / 0.06); }
.trow:last-child { border-bottom: 0; }
.f-togs { display: flex; gap: 14px; align-items: center; }
.mt { display: grid; grid-template-columns: minmax(0, 1.4fr) 110px 110px auto; gap: 8px; align-items: center; }
.ib { width: 34px; height: 34px; border-radius: 8px; border: 1px solid rgb(200 65 47 / 0.25); background: rgb(200 65 47 / 0.06); cursor: pointer; color: #a4321f; font: 800 14px/1 Vazirmatn, sans-serif; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 700 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.toggle:disabled { opacity: 0.4; cursor: default; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.foot-save { display: flex; justify-content: flex-end; border-top: 1px solid rgb(13 42 33 / 0.08); padding-top: 14px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.sm { min-height: 32px; padding: 0 10px; font-size: 11.5px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.socks-grp .dim { opacity: 0.45; pointer-events: none; }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .layout { flex-direction: column; gap: 12px; }
  .stabs {
    flex: 1 1 auto;
    width: 100%;
    flex-direction: row;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    gap: 6px;
    padding: 8px;
  }
  .st {
    flex: 0 0 auto;
    min-width: 140px;
    min-height: 56px;
  }
  .usage-link { margin-top: 0; border-top: 0; border-right: 1px solid rgb(13 42 33 / 0.08); border-radius: 10px; padding-top: 10px; }
  .main-col { flex: 1 1 auto; width: 100%; }
  .g2 { grid-template-columns: 1fr; }
  .inp, .sel, textarea { font-size: 16px; }
  .param-row { grid-template-columns: 1fr; }
  .mt { grid-template-columns: 1fr 1fr; }
  .mt > :first-child { grid-column: 1 / -1; }
  .mt > :last-child { grid-column: 1 / -1; }
  .time-row, .test-row, .f-togs, .row-between { flex-wrap: wrap; }
  .foot-save { justify-content: stretch; }
  .foot-save .btn { width: 100%; min-height: 44px; }
  .btn { min-height: 44px; }
}
</style>
