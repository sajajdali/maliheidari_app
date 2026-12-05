<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { normalizeMobile, toEnDigits, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { LOGO_HD_SRC } from '../branding/logo'
import ContactPhonesSheet from '../components/ContactPhonesSheet.vue'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'

const logoHd = LOGO_HD_SRC

const router = useRouter()
const auth = useClientAuthStore()
const toast = useClientToastStore()

const phone = ref('')
const sending = ref(false)
const displayKcal = ref(0)
const supportOpen = ref(false)
let timer: number | undefined

const kcalFa = computed(() => toFaDigits(displayKcal.value))

onMounted(() => {
  auth.fetchClinicInfo()
  const target = 760
  const start = Date.now() + 500
  const dur = 1900
  timer = window.setInterval(() => {
    const t = Math.min(1, Math.max(0, (Date.now() - start) / dur))
    const eased = 1 - Math.pow(1 - t, 3)
    displayKcal.value = Math.round(target * eased)
    if (t >= 1 && timer) window.clearInterval(timer)
  }, 30)
})

onUnmounted(() => {
  if (timer) window.clearInterval(timer)
})

function onPhoneInput(ev: Event) {
  const raw = (ev.target as HTMLInputElement).value
  const clean = toEnDigits(raw).replace(/\D/g, '').slice(0, 11)
  phone.value = clean
}

async function submitPhone() {
  const mobile = normalizeMobile(phone.value)
  if (!/^09\d{9}$/.test(mobile)) {
    toast.error('شماره موبایل را با فرمت صحیح (۰۹xxxxxxxxx) وارد کنید.')
    return
  }
  sending.value = true
  try {
    const { data } = await clientApi.post('/auth/request-otp', { mobile })
    auth.pendingMobile = mobile
    auth.pendingDevCode = data.dev_code || null
    if (data.clinic) auth.clinic = data.clinic
    if (!data.known) {
      router.push('/new-user')
      return
    }
    router.push('/login-code')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sending.value = false
  }
}

function callSupport() {
  supportOpen.value = true
}
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen" style="--blur: 26px">
      <!-- quiet backdrop: hairline rings echoing the logo dial -->
      <div aria-hidden="true" class="bg-rings">
        <div class="ring-top" />
        <div class="ring-glow" />
      </div>

      <!-- top bar -->
      <div class="top-bar up" style="animation-delay: 0.05s">
        <div class="brand-row">
          <img :src="logoHd" alt="لوگوی Heidari Diet" class="brand-logo" width="38" height="38" />
          <div class="brand-txt">
            <span class="b-fa" dir="ltr">Heidari Diet</span>
            <span dir="ltr" class="b-en">Heidari Diet</span>
          </div>
        </div>
        <button type="button" class="icon-btn" aria-label="تماس با پشتیبانی" data-testid="support-contact-btn" @click="callSupport">
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 13v-1a8 8 0 0 1 16 0v1" />
            <rect x="3" y="13" width="4" height="6" rx="1.5" />
            <rect x="17" y="13" width="4" height="6" rx="1.5" />
            <path d="M19 19c0 1.5-2 2.5-5 2.5" />
          </svg>
        </button>
      </div>

      <ContactPhonesSheet :open="supportOpen" type="support" source="main" @close="supportOpen = false" />

      <!-- dial showcase -->
      <div class="dial-block">
        <svg role="img" aria-label="۷۶۰ از ۱۴۰۰ کالری امروز دریافت شده" width="290" height="172" viewBox="0 0 320 190" style="overflow: visible">
          <defs>
            <linearGradient id="arcg" x1="1" y1="0" x2="0" y2="0">
              <stop offset="0" stop-color="#1b6e52" />
              <stop offset="1" stop-color="#c9a25a" />
            </linearGradient>
          </defs>
          <path d="M310 170 A150 150 0 0 0 10 170" fill="none" stroke="rgb(13 42 33 / 0.08)" stroke-width="5" stroke-linecap="round" />
          <path d="M310 170 A150 150 0 0 0 10 170" fill="none" stroke="url(#arcg)" stroke-width="5" stroke-linecap="round" stroke-dasharray="471.24" stroke-dashoffset="215.43" class="arc-anim" />
          <g class="ticks-anim">
            <line x1="284.0" y1="170.0" x2="298.0" y2="170.0" stroke="#b08a45" stroke-width="2" stroke-linecap="round" />
            <line x1="291.2" y1="155.2" x2="297.1" y2="154.5" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="288.7" y1="140.6" x2="294.5" y2="139.3" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="284.6" y1="126.4" x2="290.3" y2="124.4" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="278.9" y1="112.7" x2="284.3" y2="110.1" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="271.8" y1="99.8" x2="276.8" y2="96.6" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="263.2" y1="87.7" x2="267.9" y2="84.0" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="247.7" y1="82.3" x2="257.6" y2="72.4" stroke="#b08a45" stroke-width="2" stroke-linecap="round" />
            <line x1="242.3" y1="66.8" x2="246.0" y2="62.1" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="230.2" y1="58.2" x2="233.4" y2="53.2" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="217.3" y1="51.1" x2="219.9" y2="45.7" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="203.6" y1="45.4" x2="205.6" y2="39.7" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="189.4" y1="41.3" x2="190.7" y2="35.5" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="174.8" y1="38.8" x2="175.5" y2="32.9" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="160.0" y1="46.0" x2="160.0" y2="32.0" stroke="#b08a45" stroke-width="2" stroke-linecap="round" />
            <line x1="145.2" y1="38.8" x2="144.5" y2="32.9" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="130.6" y1="41.3" x2="129.3" y2="35.5" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="116.4" y1="45.4" x2="114.4" y2="39.7" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="102.7" y1="51.1" x2="100.1" y2="45.7" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="89.8" y1="58.2" x2="86.6" y2="53.2" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="77.7" y1="66.8" x2="74.0" y2="62.1" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="72.3" y1="82.3" x2="62.4" y2="72.4" stroke="#b08a45" stroke-width="2" stroke-linecap="round" />
            <line x1="56.8" y1="87.7" x2="52.1" y2="84.0" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="48.2" y1="99.8" x2="43.2" y2="96.6" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="41.1" y1="112.7" x2="35.7" y2="110.1" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="35.4" y1="126.4" x2="29.7" y2="124.4" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="31.3" y1="140.6" x2="25.5" y2="139.3" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="28.8" y1="155.2" x2="22.9" y2="154.5" stroke="rgb(13 42 33 / 0.28)" stroke-width="1.2" stroke-linecap="round" />
            <line x1="36.0" y1="170.0" x2="22.0" y2="170.0" stroke="#b08a45" stroke-width="2" stroke-linecap="round" />
            <text x="266.0" y="174.0" text-anchor="middle" font-family="Vazirmatn" font-size="11" font-weight="700" fill="#6b5530">۰</text>
            <text x="235.0" y="99.0" text-anchor="middle" font-family="Vazirmatn" font-size="11" font-weight="700" fill="#6b5530">۳۵۰</text>
            <text x="160.0" y="68.0" text-anchor="middle" font-family="Vazirmatn" font-size="11" font-weight="700" fill="#6b5530">۷۰۰</text>
            <text x="85.0" y="99.0" text-anchor="middle" font-family="Vazirmatn" font-size="11" font-weight="700" fill="#6b5530">۱۰۵۰</text>
            <text x="54.0" y="174.0" text-anchor="middle" font-family="Vazirmatn" font-size="11" font-weight="700" fill="#6b5530">۱۴۰۰</text>
          </g>
          <g class="needle-anim">
            <polygon points="160,165.5 262,170 160,174.5" fill="#0d2a21" />
            <circle cx="262" cy="170" r="3" fill="#c9a25a" />
          </g>
          <circle cx="160" cy="170" r="11" fill="#ffffff" stroke="#c9a25a" stroke-width="2" />
          <circle cx="160" cy="170" r="4.5" fill="#0d2a21" />
        </svg>

        <div class="up kcal-stack" style="animation-delay: 0.4s">
          <span class="kcal-big">{{ kcalFa }}</span>
          <span class="kcal-lbl">کالری امروز دریافت کردی</span>
          <span class="kcal-sub"><b>۶۴۰</b> کالری دیگر جا داری تا سقف ۱۴۰۰</span>
        </div>

        <div class="up macro-card" style="animation-delay: 0.5s">
          <ul aria-label="دریافتی امروز و مقدار باقی‌ماندهٔ هر گروه غذایی" class="macro-grid">
            <li class="macro" style="--c: #d4a24c">
              <span class="m-name">کربوهیدرات</span>
              <span class="m-val">۸۵<span class="m-unit">گرم</span></span>
              <span class="m-of"><b class="m-left">۹۵</b> تا مونده</span>
              <span aria-hidden="true" class="m-track"><span class="m-fill" style="width: 47%; animation-delay: 1s" /></span>
            </li>
            <li class="macro" style="--c: #1b6e52">
              <span class="m-name">پروتئین</span>
              <span class="m-val">۸۵<span class="m-unit">گرم</span></span>
              <span class="m-of"><b class="m-left">۳۰</b> تا مونده</span>
              <span aria-hidden="true" class="m-track"><span class="m-fill" style="width: 74%; animation-delay: 1.1s" /></span>
            </li>
            <li class="macro" style="--c: #c46d55">
              <span class="m-name">چربی</span>
              <span class="m-val">۲۷<span class="m-unit">گرم</span></span>
              <span class="m-of"><b class="m-left">۱۸</b> تا مونده</span>
              <span aria-hidden="true" class="m-track"><span class="m-fill" style="width: 60%; animation-delay: 1.2s" /></span>
            </li>
            <li class="macro" style="--c: #7aa88a">
              <span class="m-name">فیبر</span>
              <span class="m-val">۱۶<span class="m-unit">گرم</span></span>
              <span class="m-of"><b class="m-left">۹</b> تا مونده</span>
              <span aria-hidden="true" class="m-track"><span class="m-fill" style="width: 64%; animation-delay: 1.3s" /></span>
            </li>
          </ul>
        </div>
      </div>

      <!-- headline -->
      <div class="headline-block">
        <h1 class="up" style="animation-delay: 0.6s">
          <span class="hl-light">هر لقمه، </span>
          <span class="hl-wrap">
            <span class="gold-text">حساب‌شده</span>
            <svg aria-hidden="true" width="100%" height="14" viewBox="0 0 140 14" preserveAspectRatio="none" class="hl-line">
              <path d="M136 9 C 100 2, 50 2, 4 10" fill="none" stroke="#c9a25a" stroke-width="3" stroke-linecap="round" stroke-dasharray="150" stroke-dashoffset="0" class="draw-anim" />
            </svg>
          </span>
        </h1>
        <p class="up hl-sub" style="animation-delay: 0.75s">
          هرچه دوست داری بخور؛ <span>به اندازه‌ای که ما می‌گوییم.</span>
        </p>
      </div>

      <!-- bottom login sheet -->
      <div class="bottom-sheet up" style="animation-delay: 0.85s">
        <div class="glass login-card">
          <form class="swap login-form" @submit.prevent="submitPhone">
            <label for="phone" class="form-lbl">ورود با شماره موبایل</label>
            <div class="field-wrap" dir="ltr">
              <span aria-hidden="true" class="phone-ico">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="6.5" y="2.5" width="11" height="19" rx="3" />
                  <path d="M10.5 18h3" />
                </svg>
              </span>
              <input
                id="phone"
                :value="phone"
                class="field"
                type="tel"
                inputmode="numeric"
                autocomplete="tel"
                maxlength="11"
                placeholder="0912 000 0000"
                data-testid="client-mobile-input"
                @input="onPhoneInput"
              />
            </div>

            <span v-if="sending" role="status" class="sending-row">
              <span aria-hidden="true" class="spin-dot" />
              در حال ارسال کد…
            </span>

            <button type="submit" class="btn-primary" :disabled="sending" data-testid="client-request-otp">
              دریافت کد تأیید
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 12H5M11 6l-6 6 6 6" />
              </svg>
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.phone-bg {
  min-height: 100dvh;
  background: #efece5;
  display: flex;
  justify-content: center;
}
.screen {
  position: relative;
  width: 100%;
  max-width: 420px;
  min-height: 100dvh;
  overflow: hidden;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  display: flex;
  flex-direction: column;
  padding: 20px 16px 14px;
  gap: 14px;
}
.bg-rings {
  position: absolute;
  inset: 0;
  pointer-events: none;
}
.ring-top {
  position: absolute;
  top: -40px;
  left: 50%;
  width: 520px;
  height: 520px;
  margin-left: -260px;
  border-radius: 50%;
  border: 1px solid rgb(13 42 33 / 0.06);
  animation: fade 1.2s ease both;
}
.ring-glow {
  position: absolute;
  bottom: -260px;
  left: 50%;
  width: 620px;
  height: 520px;
  margin-left: -310px;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(27 110 82 / 0.16), rgb(27 110 82 / 0));
}
.top-bar {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 4px;
}
.brand-row {
  display: inline-flex;
  align-items: center;
  gap: 10px;
}
.brand-logo {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  object-fit: contain;
  background: #ffffff;
  box-shadow: 0 6px 16px rgb(13 42 33 / 0.22);
}
.brand-txt {
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.b-fa {
  font-size: 13px;
  font-weight: 800;
}
.b-en {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.32em;
  color: #8a6a32;
  text-align: right;
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  cursor: pointer;
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.1);
  background: rgb(255 255 255 / 0.6);
}
.icon-btn:hover {
  background: #ffffff;
}
.dial-block {
  position: relative;
  z-index: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-top: -2px;
}
.arc-anim {
  animation: arc 2s cubic-bezier(0.2, 0.8, 0.2, 1) 0.5s both;
}
.ticks-anim {
  transform-origin: 160px 170px;
  animation: ticks 1s cubic-bezier(0.2, 0.8, 0.2, 1) 0.2s both;
}
.needle-anim {
  transform-origin: 160px 170px;
  transform: rotate(-97.71deg);
  animation: needle 2.2s cubic-bezier(0.34, 1.45, 0.5, 1) 0.6s both;
}
.kcal-stack {
  margin-top: 2px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0;
}
.kcal-big {
  font-size: 40px;
  font-weight: 900;
  line-height: 1.1;
  letter-spacing: -0.02em;
}
.kcal-lbl {
  font-size: 13px;
  font-weight: 700;
  color: #0d2a21;
}
.kcal-sub {
  margin-top: 3px;
  font-size: 11.5px;
  font-weight: 600;
  color: #4f5d56;
}
.kcal-sub b {
  color: #1b6e52;
  font-weight: 800;
}
.macro-card {
  margin-top: 14px;
  padding: 12px 4px 14px;
  width: 100%;
  border-radius: 24px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  background: linear-gradient(180deg, rgb(255 255 255 / 0.78), rgb(255 255 255 / 0.5));
  border: 1px solid rgb(255 255 255 / 0.9);
  box-shadow: 0 18px 40px -22px rgb(40 34 20 / 0.35), 0 0 0 1px rgb(13 42 33 / 0.04);
}
.macro-grid {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
}
.macro {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  padding: 0 6px;
  position: relative;
}
.macro + .macro::before {
  content: '';
  position: absolute;
  right: 0;
  top: 10%;
  bottom: 10%;
  width: 1px;
  background: linear-gradient(180deg, rgb(13 42 33 / 0), rgb(13 42 33 / 0.1), rgb(13 42 33 / 0));
}
.m-name {
  font-size: 10px;
  font-weight: 600;
  color: #4f5d56;
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.m-name::before {
  content: '';
  width: 6px;
  height: 6px;
  border-radius: 2px;
  background: var(--c);
  flex: 0 0 auto;
}
.m-val {
  font-size: 16px;
  font-weight: 900;
  line-height: 1.3;
  color: #0d2a21;
  display: inline-flex;
  align-items: baseline;
  gap: 3px;
}
.m-unit {
  font-size: 9px;
  font-weight: 600;
  color: #4f5d56;
}
.m-of {
  font-size: 9.5px;
  font-weight: 500;
  color: #5d6a63;
  white-space: nowrap;
}
.m-left {
  color: #1b6e52;
  font-weight: 800;
}
.m-track {
  margin-top: 5px;
  width: 62%;
  height: 3px;
  border-radius: 999px;
  background: rgb(13 42 33 / 0.08);
  overflow: hidden;
}
.m-fill {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--c);
  animation: bar 1.4s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.headline-block {
  position: relative;
  z-index: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 8px;
  margin-top: 4px;
}
.headline-block h1 {
  margin: 0;
  font-size: 34px;
  line-height: 1.35;
  letter-spacing: -0.02em;
}
.hl-light {
  font-weight: 300;
  color: #0d2a21;
}
.hl-wrap {
  position: relative;
  display: inline-block;
  font-weight: 900;
}
.gold-text {
  background: linear-gradient(100deg, #0f4a37 0%, #1b6e52 35%, #a9813d 55%, #1b6e52 75%, #0f4a37 100%);
  background-size: 250% 100%;
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  -webkit-text-fill-color: transparent;
  animation: sheen 6s ease-in-out infinite;
}
.hl-line {
  position: absolute;
  left: 0;
  right: 0;
  bottom: -8px;
  overflow: visible;
}
.draw-anim {
  animation: draw 1.1s cubic-bezier(0.6, 0, 0.2, 1) 1.3s both;
}
.hl-sub {
  margin: 4px 0 0;
  font-size: 13.5px;
  line-height: 1.9;
  font-weight: 600;
  color: #4f5d56;
}
.hl-sub span {
  color: #0d2a21;
  font-weight: 800;
}
.bottom-sheet {
  position: relative;
  z-index: 1;
  margin-top: auto;
}
.glass {
  position: relative;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.78), rgb(255 255 255 / 0.48));
  backdrop-filter: blur(var(--blur)) saturate(160%);
  -webkit-backdrop-filter: blur(var(--blur)) saturate(160%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 30px 60px -24px rgb(40 34 20 / 0.28), 0 4px 14px rgb(40 34 20 / 0.06);
}
.glass::before {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  padding: 1px;
  background: linear-gradient(160deg, rgb(255 255 255 / 1), rgb(255 255 255 / 0.3) 40%, rgb(255 255 255 / 0.2) 70%, rgb(176 138 69 / 0.5));
  -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
  -webkit-mask-composite: xor;
  mask-composite: exclude;
  pointer-events: none;
}
.login-card {
  border-radius: 36px;
  padding: 22px 20px 18px;
}
.login-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin: 0;
}
.form-lbl {
  font-size: 15px;
  font-weight: 800;
}
.field-wrap {
  display: flex;
  align-items: center;
  height: 56px;
  border-radius: 18px;
  background: rgb(255 255 255 / 0.7);
  border: 1px solid rgb(13 42 33 / 0.1);
  transition: border-color 0.25s, box-shadow 0.25s, background 0.25s;
}
.field-wrap:focus-within {
  background: #ffffff;
  border-color: #1b6e52;
  box-shadow: 0 0 0 4px rgb(27 110 82 / 0.12);
}
.phone-ico {
  display: inline-flex;
  align-items: center;
  height: 26px;
  padding: 0 12px 0 16px;
  border-right: 1px solid rgb(13 42 33 / 0.12);
  color: #1b6e52;
}
.field {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: 0;
  background: transparent;
  color: #0d2a21;
  font: 600 17px/1 Vazirmatn, sans-serif;
  padding: 0 14px;
  outline: none;
  letter-spacing: 0.06em;
}
.field::placeholder {
  color: #7d8a83;
  font-weight: 500;
}
.sending-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font-size: 12.5px;
  font-weight: 800;
  color: #14553f;
}
.spin-dot {
  width: 16px;
  height: 16px;
  border-radius: 50%;
  border: 2.5px solid rgb(27 110 82 / 0.2);
  border-top-color: #1b6e52;
  animation: spin 0.8s linear infinite;
}
.btn-primary {
  position: relative;
  overflow: hidden;
  width: 100%;
  height: 56px;
  border: 0;
  border-radius: 18px;
  cursor: pointer;
  font: 700 16px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52 0%, #0f4a37 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 14px 28px -10px rgb(15 74 55 / 0.7);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  transition: transform 0.15s, filter 0.2s;
}
.btn-primary::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  width: 60%;
  left: -70%;
  background: linear-gradient(100deg, transparent, rgb(255 255 255 / 0.28), transparent);
  animation: shine 3.2s ease-in-out infinite 1.4s;
}
.btn-primary:hover:not(:disabled) {
  filter: brightness(1.08);
}
.btn-primary:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}
.up {
  animation: up 0.9s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.swap {
  animation: swap 0.55s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes up { from { opacity: 0; transform: translateY(22px); } to { opacity: 1; transform: none; } }
@keyframes fade { from { opacity: 0; } to { opacity: 1; } }
@keyframes needle { from { transform: rotate(0deg); } to { transform: rotate(-97.71deg); } }
@keyframes arc { from { stroke-dashoffset: 471.24; } }
@keyframes ticks { from { opacity: 0; transform: scale(0.92); } to { opacity: 1; transform: none; } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes shine { 0% { left: -70%; } 55%, 100% { left: 120%; } }
@keyframes swap { from { opacity: 0; transform: translateX(-24px); } to { opacity: 1; transform: none; } }
@keyframes draw { from { stroke-dashoffset: 150; } }
@keyframes sheen { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }
@keyframes bar { from { width: 0; } }
</style>
