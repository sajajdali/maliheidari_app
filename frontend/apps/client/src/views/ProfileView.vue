<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { AvatarUploader, formatJalaliShort, formatNumber, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'
import { goAppBack } from '../utils/navigation'
import ClientTabBar from '../components/ClientTabBar.vue'
import PwaInstallPrompt from '../components/PwaInstallPrompt.vue'
import PushCard from '../components/PushCard.vue'
import WelcomeGuide from '../components/WelcomeGuide.vue'
import { useWelcomeGuide } from '../utils/welcomeGuide'

const router = useRouter()
const auth = useClientAuthStore()
const toast = useClientToastStore()

function back() {
  goAppBack(router, '/home')
}

const profile = ref<any>(null)
const firstName = ref('')
const lastName = ref('')
const savedFirst = ref('')
const savedLast = ref('')
const saving = ref(false)
const savedMsg = ref(false)
const copied = ref(false)

async function load() {
  try {
    const { data } = await clientApi.get('/profile')
    profile.value = data
    firstName.value = data.client?.first_name || ''
    lastName.value = data.client?.last_name || ''
    savedFirst.value = firstName.value
    savedLast.value = lastName.value
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)

const avatarUrl = computed(() => profile.value?.client?.avatar_url ?? auth.client?.avatar_url ?? null)

function setAvatar(url: string | null) {
  if (profile.value?.client) profile.value.client.avatar_url = url
  if (auth.client) auth.client = { ...auth.client, avatar_url: url }
}

async function uploadAvatar(blob: Blob, onProgress: (p: number) => void) {
  const fd = new FormData()
  fd.append('photo', blob, 'avatar.webp')
  const { data } = await clientApi.post('/profile/avatar', fd, {
    onUploadProgress: (e) => e.total && onProgress((e.loaded / e.total) * 100),
  })
  setAvatar(data.avatar_url)
  toast.ok('عکس پروفایلت ذخیره شد')
}

async function removeAvatar() {
  await clientApi.delete('/profile/avatar')
  setAvatar(null)
  toast.ok('عکس پروفایل حذف شد')
}

const dirty = computed(() => firstName.value.trim() !== savedFirst.value.trim() || lastName.value.trim() !== savedLast.value.trim())
const fullName = computed(() => `${savedFirst.value} ${savedLast.value}`.trim() || auth.client?.full_name || 'مراجع کلینیک')
const maskedMobile = computed(() => {
  const m = profile.value?.client?.mobile || auth.client?.mobile || ''
  if (m.length === 11) return toFaDigits(`${m.slice(0, 4)} ••• ••${m.slice(9)}`)
  return m ? toFaDigits(m) : ''
})

const prog = computed(() => profile.value?.program || null)
const inbody = computed(() => profile.value?.latest_inbody || null)

const ringOffset = computed(() => {
  const total = Math.max(1, Number(prog.value?.days_total || 90))
  const rem = Math.max(0, Number(prog.value?.days_remaining || 0))
  const ratio = Math.min(1, rem / total)
  return (213.6 * (1 - ratio)).toFixed(1)
})

async function saveProfile() {
  if (!dirty.value || saving.value) return
  saving.value = true
  try {
    const { data } = await clientApi.patch('/profile', {
      first_name: firstName.value.trim(),
      last_name: lastName.value.trim(),
    })
    savedFirst.value = data.client?.first_name || firstName.value.trim()
    savedLast.value = data.client?.last_name || lastName.value.trim()
    if (auth.client) {
      auth.client.first_name = savedFirst.value
      auth.client.last_name = savedLast.value
      auth.client.full_name = `${savedFirst.value} ${savedLast.value}`.trim()
    }
    savedMsg.value = true
    toast.ok('تغییرات ذخیره شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

function copyCode() {
  const code = profile.value?.client?.code || auth.client?.code || ''
  if (!code) return
  try {
    navigator.clipboard?.writeText(code)
  } catch {}
  copied.value = true
  window.setTimeout(() => (copied.value = false), 2200)
}

function logout() {
  auth.logout()
  router.replace('/')
}
const { show: openGuide } = useWelcomeGuide()
import { APP_VERSION } from '../version'
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <div class="scroll-col">
        <header class="hdr">
          <button type="button" class="icon-btn" aria-label="بازگشت به خانه" @click="back">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M9 6l6 6-6 6" />
            </svg>
          </button>
          <h1>پروفایل</h1>
          <span style="width: 44px" />
        </header>

        <!-- one-time PWA install offer (dismissed/installed → never again) -->
        <PwaInstallPrompt />

        <!-- user code -->
        <div class="code-card">
          <span class="code-left">
            <span class="code-lbl">شمارهٔ کاربری</span>
            <span dir="ltr" class="code-val">{{ profile?.client?.code || auth.client?.code || 'HD-10001' }}</span>
          </span>
          <button type="button" class="copy-btn" @click="copyCode">{{ copied ? 'کپی شد' : 'کپی' }}</button>
        </div>

        <!-- real phone notifications -->
        <button type="button" class="guide-btn" data-testid="open-guide" @click="openGuide">
          <span aria-hidden="true">📲</span>
          <span><b>راهنمای نصب اپ و روشن کردن اعلان‌ها</b><small>مخصوص گوشی خودت، قدم‌به‌قدم</small></span>
          <i aria-hidden="true">‹</i>
        </button>
        <PushCard variant="profile" />
        <WelcomeGuide />

        <!-- editable identity -->
        <section class="card" aria-labelledby="me-title">
          <div class="me-top">
            <div class="av-box">
              <AvatarUploader
                :src="avatarUrl"
                :name="fullName"
                :size="84"
                label="عکس پروفایل"
                :uploader="uploadAvatar"
                :remover="removeAvatar"
                data-testid="profile-avatar-uploader"
              />
            </div>
            <div class="me-meta">
              <h2 id="me-title">{{ fullName }}</h2>
              <span dir="ltr" class="me-mob">{{ maskedMobile }}</span>
              <span class="me-role">مراجع Heidari Diet</span>
            </div>
          </div>

          <div class="name-grid">
            <div class="fld">
              <label class="lbl" for="fn">نام</label>
              <input id="fn" v-model="firstName" class="in" @input="savedMsg = false" />
            </div>
            <div class="fld">
              <label class="lbl" for="ln">نام خانوادگی</label>
              <input id="ln" v-model="lastName" class="in" @input="savedMsg = false" />
            </div>
          </div>

          <div class="fld">
            <span class="lbl">شماره موبایل</span>
            <div class="ro">
              <span dir="ltr">{{ maskedMobile }}</span>
              <span class="lock">
                <svg aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
                از طریق کلینیک
              </span>
            </div>
          </div>

          <button v-if="dirty" type="button" class="save" :disabled="saving" @click="saveProfile">
            {{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ تغییرات' }}
          </button>
          <span v-if="savedMsg && !dirty" role="status" class="saved-txt">تغییرات ذخیره شد.</span>
        </section>

        <!-- subscription ring -->
        <section v-if="profile && !prog" class="card nopkg-card" data-testid="profile-no-package">
          <div>
            <h2>بستهٔ فعالی نداری</h2>
            <p>برای دیدن برنامه، ثبت غذا و گفتگو با کارشناس، یک بسته انتخاب کن.</p>
          </div>
          <router-link to="/renew" class="nopkg-btn">خرید / تمدید بسته</router-link>
        </section>

        <section v-if="prog" class="card sub-card" aria-labelledby="sub-title">
          <div class="ring-box">
            <svg width="80" height="80" viewBox="0 0 80 80" style="transform: rotate(-90deg)">
              <circle cx="40" cy="40" r="34" fill="none" stroke="rgb(13 42 33 / 0.08)" stroke-width="8" />
              <circle cx="40" cy="40" r="34" fill="none" stroke="#c9a25a" stroke-width="8" stroke-linecap="round" stroke-dasharray="213.6" :stroke-dashoffset="ringOffset" />
            </svg>
            <span class="ring-mid">
              <b>{{ toFaDigits(prog.days_remaining) }}</b>
              <span>روز</span>
            </span>
          </div>
          <div class="sub-info">
            <h2 id="sub-title">دسترسی تا {{ toFaDigits(prog.days_remaining) }} روز دیگر</h2>
            <span class="sub-dates">
              از {{ formatJalaliShort(prog.starts_on) }} تا {{ formatJalaliShort(prog.ends_on) }}
            </span>
            <router-link to="/renew" class="sub-btn">تمدید اشتراک</router-link>
          </div>
        </section>

        <!-- InBody read-only -->
        <section class="card" aria-labelledby="ib-title">
          <div class="sec-top">
            <h2 id="ib-title" class="h">ترکیب بدن</h2>
            <span class="lock">
              <svg aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
              فقط خواندنی
            </span>
          </div>
          <p class="sec-sub">
            از دستگاه InBody کلینیک{{ inbody?.scanned_at ? ` · آخرین اندازه‌گیری ${formatJalaliShort(inbody.scanned_at)}` : '' }}
          </p>
          <dl class="grid">
            <div class="stat"><dt>وزن</dt><dd>{{ inbody?.weight_kg ? toFaDigits(inbody.weight_kg) : '—' }}<span v-if="inbody?.weight_kg">کیلو</span></dd></div>
            <div class="stat"><dt>قد</dt><dd>{{ inbody?.height_cm ? toFaDigits(inbody.height_cm) : '—' }}<span v-if="inbody?.height_cm">سانت</span></dd></div>
            <div class="stat"><dt>BMI</dt><dd>{{ inbody?.bmi ? toFaDigits(inbody.bmi) : '—' }}</dd></div>
            <div class="stat"><dt>وزن هدف</dt><dd>{{ inbody?.target_weight_kg ? toFaDigits(inbody.target_weight_kg) : '—' }}<span v-if="inbody?.target_weight_kg">کیلو</span></dd></div>
            <div class="stat"><dt>اضافه‌وزن</dt><dd style="color: #b0573f">{{ inbody?.weight_kg && inbody?.target_weight_kg ? toFaDigits(Math.max(0, +(inbody.weight_kg - inbody.target_weight_kg).toFixed(1))) : '—' }}<span v-if="inbody?.weight_kg && inbody?.target_weight_kg">کیلو</span></dd></div>
            <div class="stat"><dt>درصد چربی</dt><dd>{{ inbody?.pbf ? toFaDigits(inbody.pbf) : '—' }}<span v-if="inbody?.pbf">٪</span></dd></div>
            <div class="stat"><dt>تودهٔ عضلانی</dt><dd>{{ inbody?.smm_kg ? toFaDigits(inbody.smm_kg) : '—' }}<span v-if="inbody?.smm_kg">کیلو</span></dd></div>
            <div class="stat"><dt>چربی احشایی</dt><dd>{{ inbody?.visceral_level ? toFaDigits(inbody.visceral_level) : '—' }}</dd></div>
            <div class="stat"><dt>آب بدن</dt><dd>{{ inbody?.tbw_l ? toFaDigits(inbody.tbw_l) : '—' }}<span v-if="inbody?.tbw_l">لیتر</span></dd></div>
          </dl>
        </section>

        <!-- Daily program targets -->
        <section v-if="prog" class="card" aria-labelledby="tg-title">
          <div class="sec-top">
            <h2 id="tg-title" class="h">برنامهٔ روزانهٔ شما</h2>
            <span class="lock">تعیین‌شده توسط کلینیک</span>
          </div>
          <dl class="tgt-dl">
            <div class="tgt"><i style="background: #0d2a21" /><span>کالری پایه (BMR)</span><b>{{ inbody?.bmr_kcal ? formatNumber(inbody.bmr_kcal) : '—' }}<small>کالری</small></b></div>
            <div class="tgt"><i style="background: #c9a25a" /><span>سقف کالری روزانه</span><b>{{ formatNumber(prog.daily_kcal) }}<small>کالری</small></b></div>
            <div class="tgt"><i style="background: #d4a24c" /><span>کربوهیدرات مجاز</span><b>{{ formatNumber(prog.carbs_g) }}<small>گرم</small></b></div>
            <div class="tgt"><i style="background: #1b6e52" /><span>پروتئین مجاز</span><b>{{ formatNumber(prog.protein_g) }}<small>گرم</small></b></div>
            <div class="tgt"><i style="background: #c46d55" /><span>چربی مجاز</span><b>{{ formatNumber(prog.fat_g) }}<small>گرم</small></b></div>
            <div class="tgt"><i style="background: #7aa88a" /><span>فیبر هدف</span><b>{{ formatNumber(prog.fiber_g) }}<small>گرم</small></b></div>
          </dl>
          <p class="sec-note">برای تغییر این اعداد با کلینیک در تماس باش؛ بعد از هر اندازه‌گیری جدید به‌روز می‌شوند.</p>
        </section>

        <!-- links & logout -->
        <section class="card links-card" aria-label="سایر">
          <router-link v-if="prog" to="/calendar" class="row-link">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1b6e52" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="3" /><path d="M3.5 10h17M8 3v4M16 3v4" /></svg>
            تقویم ثبت وعده‌ها
          </router-link>
          <router-link v-if="prog" to="/blog" class="row-link">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1b6e52" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h11a3 3 0 0 1 3 3v11H7a3 3 0 0 1-3-3z" /><path d="M8 9h6M8 13h6" /></svg>
            مقاله‌ها و ویدئوها
          </router-link>
          <button type="button" class="row-link logout-row" @click="logout">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4" /><path d="M10 16l-4-4 4-4M6 12h10" /></svg>
            خروج از حساب
          </button>
        </section>
        <p class="app-ver" data-testid="app-version">Heidari Diet · نسخهٔ <span dir="ltr">{{ toFaDigits(APP_VERSION) }}</span></p>
      </div>

      <ClientTabBar />
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen { position: relative; width: 100%; max-width: 420px; min-height: 100dvh; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%); }
.scroll-col { padding: 20px 16px 106px; display: flex; flex-direction: column; gap: 12px; }
.hdr { display: flex; align-items: center; justify-content: space-between; }
.hdr h1 { margin: 0; font-size: 17px; font-weight: 900; }
.icon-btn { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; color: #0d2a21; border: 1px solid rgb(13 42 33 / 0.08); background: rgb(255 255 255 / 0.7); text-decoration: none; cursor: pointer; font: inherit; padding: 0; }
.code-card { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; border-radius: 18px; background: linear-gradient(160deg, #0f4a37, #0b3a2b); color: #ffffff; box-shadow: 0 16px 30px -18px rgb(15 74 55 / 0.8); }
.code-left { display: flex; flex-direction: column; gap: 2px; }
.code-lbl { font-size: 11px; font-weight: 600; color: rgb(255 255 255 / 0.7); }
.code-val { font-size: 18px; font-weight: 900; letter-spacing: 0.12em; text-align: right; }
.copy-btn { min-height: 36px; padding: 0 12px; border-radius: 11px; border: 1px solid rgb(255 255 255 / 0.25); cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.card { border-radius: 26px; padding: 16px; display: flex; flex-direction: column; gap: 12px; background: linear-gradient(155deg, rgb(255 255 255 / 0.88), rgb(255 255 255 / 0.62)); backdrop-filter: blur(26px); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04); }
.me-top { display: flex; align-items: center; gap: 14px; }
.av-big { width: 76px; height: 76px; border-radius: 50%; display: grid; place-items: center; font-size: 28px; font-weight: 800; color: #ffffff; background: linear-gradient(160deg, #1b6e52, #0f4a37); box-shadow: 0 0 0 3px #ffffff, 0 0 0 5px rgb(201 162 90 / 0.7); }
.me-meta { display: flex; flex-direction: column; gap: 2px; }
.me-meta h2 { margin: 0; font-size: 19px; font-weight: 900; }
.me-mob { font-size: 12px; font-weight: 600; color: #5d6a63; text-align: right; }
.me-role { font-size: 11px; font-weight: 700; color: #1b6e52; }
.name-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.fld { display: flex; flex-direction: column; gap: 6px; }
.lbl { font-size: 11.5px; font-weight: 700; color: #4f5d56; }
.in { width: 100%; height: 50px; border-radius: 15px; border: 1px solid rgb(13 42 33 / 0.1); background: #ffffff; padding: 0 14px; font: 700 15px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.in:focus { border-color: #1b6e52; box-shadow: 0 0 0 4px rgb(27 110 82 / 0.12); }
.ro { height: 50px; border-radius: 15px; background: rgb(13 42 33 / 0.04); padding: 0 14px; display: flex; align-items: center; justify-content: space-between; font-size: 14px; font-weight: 700; color: #4f5d56; }
.save { height: 48px; border: 0; border-radius: 15px; cursor: pointer; font: 800 14px/1 Vazirmatn, sans-serif; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 12px 24px -10px rgb(15 74 55 / 0.7); }
.saved-txt { font-size: 12px; font-weight: 700; color: #14553f; text-align: center; }
.sub-card { flex-direction: row; align-items: center; gap: 14px; }
.ring-box { position: relative; width: 80px; height: 80px; flex: 0 0 auto; }
.ring-mid { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.ring-mid b { font-size: 22px; font-weight: 900; line-height: 1.1; }
.ring-mid span { font-size: 10px; font-weight: 700; color: #5d6a63; }
.sub-info { flex: 1; display: flex; flex-direction: column; gap: 4px; }
.sub-info h2 { margin: 0; font-size: 15px; font-weight: 900; }
.sub-dates { font-size: 11.5px; font-weight: 600; color: #5d6a63; }
.sub-btn { align-self: flex-start; margin-top: 4px; min-height: 36px; padding: 0 12px; border-radius: 11px; display: inline-flex; align-items: center; font-size: 12px; font-weight: 800; color: #7a5a22; background: rgb(201 162 90 / 0.16); text-decoration: none; }
.sec-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.h { margin: 0; font-size: 15px; font-weight: 900; color: #0d2a21; }
.lock { display: inline-flex; align-items: center; gap: 5px; font-size: 10.5px; font-weight: 800; color: #6a776f; background: rgb(13 42 33 / 0.06); padding: 4px 9px; border-radius: 999px; }
.sec-sub { margin: -4px 0 0; font-size: 11.5px; line-height: 1.8; font-weight: 500; color: #5d6a63; }
.grid { margin: 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.stat { border-radius: 16px; padding: 10px 8px; background: rgb(255 255 255 / 0.7); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05); display: flex; flex-direction: column; align-items: center; gap: 2px; text-align: center; }
.stat dt { font-size: 10px; font-weight: 600; color: #5d6a63; }
.stat dd { margin: 0; font-size: 16px; font-weight: 900; color: #0d2a21; display: inline-flex; align-items: baseline; gap: 2px; }
.stat dd span { font-size: 9.5px; font-weight: 600; color: #5d6a63; }
.tgt-dl { margin: 0; display: flex; flex-direction: column; }
.tgt { display: flex; align-items: center; gap: 10px; padding: 9px 0; border-bottom: 1px solid rgb(13 42 33 / 0.06); }
.tgt:last-child { border-bottom: 0; }
.tgt i { width: 8px; height: 8px; border-radius: 3px; flex: 0 0 auto; }
.tgt span { flex: 1; font-size: 13px; font-weight: 700; color: #34433c; }
.tgt b { font-size: 15px; font-weight: 900; color: #0d2a21; }
.tgt small { font-size: 10.5px; font-weight: 600; color: #5d6a63; margin-right: 3px; }
.sec-note { margin: 0; font-size: 11px; line-height: 1.8; font-weight: 500; color: #6a776f; }
.links-card { padding: 6px 14px; gap: 0; }
.row-link { display: flex; align-items: center; gap: 12px; min-height: 52px; padding: 0 4px; font-size: 14px; font-weight: 700; color: #0d2a21; border: 0; border-bottom: 1px solid rgb(13 42 33 / 0.06); background: transparent; cursor: pointer; text-decoration: none; font-family: Vazirmatn, sans-serif; width: 100%; text-align: right; }
.row-link:last-child { border-bottom: 0; }
.logout-row { color: #a4321f; }
.app-ver { margin: 4px 0 0; text-align: center; font-size: 10.5px; font-weight: 600; color: rgb(13 42 33 / 0.38); letter-spacing: 0.02em; }
.nopkg-card { display: flex; flex-direction: column; gap: 12px; background: linear-gradient(150deg, #14553f, #0b3a2b); color: #fff; }
.nopkg-card h2 { margin: 0; font-size: 16px; font-weight: 900; }
.nopkg-card p { margin: 4px 0 0; font-size: 12.5px; line-height: 1.9; opacity: 0.85; }
.nopkg-btn { align-self: flex-start; padding: 10px 18px; border-radius: 12px; background: linear-gradient(150deg, #e2c27c, #c49a4f); color: #0b2a20; font-weight: 900; font-size: 13px; text-decoration: none; }
.guide-btn { display: flex; align-items: center; gap: 12px; width: 100%; padding: 14px; border: 0; border-radius: 18px; text-align: right; cursor: pointer; color: #fff; font-family: inherit; background: radial-gradient(120% 120% at 90% 0%, #23805e, #0b3a2b); box-shadow: 0 16px 28px -20px rgb(11 58 43 / 0.9); }
.guide-btn > span:first-child { font-size: 24px; }
.guide-btn > span:nth-child(2) { flex: 1; display: flex; flex-direction: column; gap: 2px; }
.guide-btn b { font-size: 14px; font-weight: 900; }
.guide-btn small { font-size: 11.5px; font-weight: 600; color: rgb(255 255 255 / 0.75); }
.guide-btn i { font-style: normal; font-size: 22px; color: #f3d79a; }
</style>
