<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { normalizeMobile, toEnDigits } from '@heidari/ui'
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
const supportOpen = ref(false)
const portrait = '/assets/heidari-portrait.webp'

onMounted(() => {
  auth.fetchClinicInfo()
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

      <!-- hero: full-bleed portrait (the star), gauge + headline on its dark lower part -->
      <section class="cover" aria-label="کلینیک تغذیه حیدری">
        <img :src="portrait" alt="ملیحه حیدری" class="cover-img" width="800" height="1000" fetchpriority="high" />
        <span aria-hidden="true" class="cover-top" />
        <span aria-hidden="true" class="cover-shade" />
        <span aria-hidden="true" class="cover-sweep" />
        <div aria-hidden="true" class="sparks"><i v-for="n in 12" :key="n" :style="{ '--i': n }" /></div>

        <div class="name-tag up" style="animation-delay: 0.9s">
          <span class="nt-line" aria-hidden="true" />
          <b>ملیحه حیدری</b>
          <small>برنامهٔ تغذیهٔ اختصاصی</small>
        </div>

        <div class="cover-bottom">
          <svg viewBox="0 0 240 128" class="gauge up" style="animation-delay: 0.3s" aria-hidden="true">
            <defs>
              <linearGradient id="gArc" x1="1" y1="0" x2="0" y2="0">
                <stop offset="0" stop-color="#8be8c6" />
                <stop offset="1" stop-color="#f0cf86" />
              </linearGradient>
              <filter id="gGlow" x="-200%" y="-200%" width="500%" height="500%"><feGaussianBlur stdDeviation="2.5" /></filter>
            </defs>
            <path d="M216 118 A96 96 0 0 0 24 118" class="g-trk" />
            <path d="M216 118 A96 96 0 0 0 24 118" class="g-prog" stroke="url(#gArc)" style="--len: 301.6; --off: 137.9" />
            <g class="g-ticks">
                <line x1="223.0" y1="118.0" x2="233.0" y2="118.0" class="tk maj" />
                <line x1="223.3" y1="106.4" x2="228.3" y2="105.8" class="tk" />
                <line x1="221.4" y1="94.9" x2="226.3" y2="93.7" class="tk" />
                <line x1="218.2" y1="83.7" x2="222.9" y2="82.0" class="tk" />
                <line x1="213.7" y1="72.9" x2="218.2" y2="70.7" class="tk" />
                <line x1="208.1" y1="62.7" x2="212.3" y2="60.0" class="tk" />
                <line x1="201.3" y1="53.2" x2="205.2" y2="50.0" class="tk" />
                <line x1="192.8" y1="45.2" x2="199.9" y2="38.1" class="tk maj" />
                <line x1="184.8" y1="36.7" x2="188.0" y2="32.8" class="tk" />
                <line x1="175.3" y1="29.9" x2="178.0" y2="25.7" class="tk" />
                <line x1="165.1" y1="24.3" x2="167.3" y2="19.8" class="tk" />
                <line x1="154.3" y1="19.8" x2="156.0" y2="15.1" class="tk" />
                <line x1="143.1" y1="16.6" x2="144.3" y2="11.7" class="tk" />
                <line x1="131.6" y1="14.7" x2="132.2" y2="9.7" class="tk" />
                <line x1="120.0" y1="15.0" x2="120.0" y2="5.0" class="tk maj" />
                <line x1="108.4" y1="14.7" x2="107.8" y2="9.7" class="tk" />
                <line x1="96.9" y1="16.6" x2="95.7" y2="11.7" class="tk" />
                <line x1="85.7" y1="19.8" x2="84.0" y2="15.1" class="tk" />
                <line x1="74.9" y1="24.3" x2="72.7" y2="19.8" class="tk" />
                <line x1="64.7" y1="29.9" x2="62.0" y2="25.7" class="tk" />
                <line x1="55.2" y1="36.7" x2="52.0" y2="32.8" class="tk" />
                <line x1="47.2" y1="45.2" x2="40.1" y2="38.1" class="tk maj" />
                <line x1="38.7" y1="53.2" x2="34.8" y2="50.0" class="tk" />
                <line x1="31.9" y1="62.7" x2="27.7" y2="60.0" class="tk" />
                <line x1="26.3" y1="72.9" x2="21.8" y2="70.7" class="tk" />
                <line x1="21.8" y1="83.7" x2="17.1" y2="82.0" class="tk" />
                <line x1="18.6" y1="94.9" x2="13.7" y2="93.7" class="tk" />
                <line x1="16.7" y1="106.4" x2="11.7" y2="105.8" class="tk" />
                <line x1="17.0" y1="118.0" x2="7.0" y2="118.0" class="tk maj" />
            </g>
            <g class="g-labels">
                <text x="200.0" y="121.5" class="tl">۰</text>
                <text x="176.6" y="64.9" class="tl">۳۵۰</text>
                <text x="120.0" y="41.5" class="tl">۷۰۰</text>
                <text x="63.4" y="64.9" class="tl">۱۰۵۰</text>
                <text x="40.0" y="121.5" class="tl">۱۴۰۰</text>
            </g>
            <g class="g-needle">
              <polygon points="120,114.5 210,118 120,121.5" fill="#ffffff" />
              <circle cx="210" cy="118" r="5" fill="#f0cf86" filter="url(#gGlow)" class="g-tip" />
              <circle cx="210" cy="118" r="2.4" fill="#f0cf86" />
            </g>
            <circle cx="120" cy="118" r="7" fill="#0f2e24" stroke="#f0cf86" stroke-width="2" />
            <circle cx="120" cy="118" r="2.6" fill="#fff" />
          </svg>

          <h1 class="up" style="animation-delay: 0.6s">
            <span class="hl-light">هر لقمه، </span>
            <span class="hl-wrap">
              <span class="gold-text">حساب‌شده</span>
              <svg aria-hidden="true" width="100%" height="12" viewBox="0 0 140 14" preserveAspectRatio="none" class="hl-line">
                <path d="M136 9 C 100 2, 50 2, 4 10" fill="none" stroke="#f0cf86" stroke-width="3" stroke-linecap="round" stroke-dasharray="150" stroke-dashoffset="0" class="draw-anim" />
              </svg>
            </span>
          </h1>
          <p class="up hl-sub" style="animation-delay: 0.75s">هرچه دوست داری بخور؛ <span>به اندازه‌ای که ما می‌گیم</span></p>
        </div>
      </section>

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
  position: absolute;
  top: 18px;
  left: 16px;
  right: 16px;
  z-index: 5;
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
  color: #fff;
  text-shadow: 0 1px 8px rgb(0 0 0 / 0.35);
}
.b-en {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.32em;
  color: #f0cf86;
  text-shadow: 0 1px 8px rgb(0 0 0 / 0.35);
  text-align: right;
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  cursor: pointer;
  color: #fff;
  border: 1px solid rgb(255 255 255 / 0.28);
  background: rgb(8 30 23 / 0.28);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
}
.icon-btn:hover {
  background: rgb(8 30 23 / 0.45);
}
.cover {
  position: relative;
  z-index: 1;
  margin: -20px -16px 0;
  flex: 1 1 auto;
  min-height: max(360px, 58dvh);
  overflow: hidden;
  background: #163a2d;
  isolation: isolate;
}
.cover-img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 12%;
  transform-origin: 50% 25%;
  animation: coverIn 1.6s cubic-bezier(0.2, 0.8, 0.2, 1) both, kenburns 18s ease-in-out 1.6s infinite alternate;
}
.cover-top {
  position: absolute;
  inset: 0 0 auto;
  height: 120px;
  background: linear-gradient(180deg, rgb(8 30 23 / 0.45), rgb(8 30 23 / 0));
  pointer-events: none;
}
.cover-shade {
  position: absolute;
  inset: 0;
  pointer-events: none;
  background: linear-gradient(180deg, rgb(8 30 23 / 0) 44%, rgb(8 30 23 / 0.55) 62%, rgb(8 30 23 / 0.9) 82%, #0b2a20 100%);
}
.cover-sweep {
  position: absolute;
  top: -10%;
  bottom: -10%;
  width: 35%;
  left: -50%;
  transform: skewX(-14deg);
  background: linear-gradient(90deg, transparent, rgb(255 255 255 / 0.16), transparent);
  animation: sweep 9s ease-in-out 2.5s infinite;
  pointer-events: none;
}
.name-tag {
  position: absolute;
  top: 92px;
  right: 18px;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  color: #fff;
  text-shadow: 0 2px 10px rgb(0 0 0 / 0.35);
}
.nt-line { width: 26px; height: 2px; border-radius: 2px; background: #f0cf86; margin-bottom: 4px; }
.name-tag b { font-size: 17px; font-weight: 900; letter-spacing: -0.01em; }
.name-tag small { font-size: 11px; font-weight: 700; color: #f3dca8; }
.cover-bottom {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 40px;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  padding: 0 16px;
  color: #fff;
}
.gauge { width: 232px; height: auto; overflow: visible; margin-bottom: 2px; }
.g-trk { fill: none; stroke: rgb(255 255 255 / 0.16); stroke-width: 5; stroke-linecap: round; }
.g-prog {
  fill: none;
  stroke-width: 5;
  stroke-linecap: round;
  stroke-dasharray: var(--len);
  stroke-dashoffset: var(--off);
  animation: prog 2.3s cubic-bezier(0.3, 0.7, 0.3, 1) 0.8s both;
}
.tk { stroke: rgb(255 255 255 / 0.35); stroke-width: 1; stroke-linecap: round; }
.tk.maj { stroke: #f0cf86; stroke-width: 1.8; }
.g-ticks, .g-labels { animation: fade 1.2s ease 0.4s both; }
.tl { font: 800 9px Vazirmatn, sans-serif; fill: rgb(255 255 255 / 0.78); text-anchor: middle; }
.g-needle {
  transform-origin: 120px 118px;
  transform: rotate(-97.71deg);
  animation: needle 2.6s cubic-bezier(0.3, 0.7, 0.3, 1) 0.8s both;
}
.g-tip { animation: tip 2s ease-in-out 3.4s infinite; }
.cover-bottom h1 {
  margin: 0;
  font-size: 32px;
  line-height: 1.3;
  letter-spacing: -0.02em;
  color: #fff;
}
.hl-light { font-weight: 300; color: #fff; }
.hl-wrap { position: relative; display: inline-block; font-weight: 900; }
.gold-text {
  background: linear-gradient(100deg, #f0cf86 0%, #fff3d2 35%, #d8ac5a 55%, #fff3d2 75%, #f0cf86 100%);
  background-size: 250% 100%;
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  -webkit-text-fill-color: transparent;
  animation: sheen 5s ease-in-out infinite;
}
.hl-line { position: absolute; left: 0; right: 0; bottom: -6px; overflow: visible; }
.draw-anim { animation: draw 1.1s cubic-bezier(0.6, 0, 0.2, 1) 3.2s both; }
.hl-sub { margin: 10px 0 0; font-size: 13px; line-height: 1.8; font-weight: 600; color: rgb(255 255 255 / 0.78); }
.hl-sub span { color: #fff; font-weight: 800; }
.sparks { position: absolute; inset: 0; pointer-events: none; }
.sparks i {
  position: absolute;
  bottom: 8%;
  left: calc(4% + var(--i) * 7.6%);
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: radial-gradient(circle, #ffeec4, rgb(240 207 134 / 0));
  opacity: 0;
  animation: rise 7s ease-in infinite;
  animation-delay: calc(var(--i) * 0.55s);
}
.bottom-sheet {
  position: relative;
  z-index: 3;
  margin: -44px -16px -14px;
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
  border-radius: 30px 30px 0 0;
  padding: 24px 20px calc(20px + env(safe-area-inset-bottom));
  background: linear-gradient(180deg, #fffdf9, #f6f2ea);
  box-shadow: 0 -18px 40px -18px rgb(8 30 23 / 0.55);
}
.login-card::before {
  content: '';
  display: block;
  position: absolute;
  inset: 9px auto auto 50%;
  width: 44px;
  height: 4px;
  margin-left: -22px;
  border-radius: 4px;
  padding: 0;
  background: rgb(13 42 33 / 0.12);
  -webkit-mask: none;
  mask: none;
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
@keyframes needle {
  0% { transform: rotate(0deg); }
  48% { transform: rotate(-168deg); }
  64% { transform: rotate(-84deg); }
  78% { transform: rotate(-104deg); }
  90% { transform: rotate(-95deg); }
  100% { transform: rotate(-97.71deg); }
}
@keyframes coverIn { from { opacity: 0; transform: scale(1.12); } to { opacity: 1; transform: scale(1.02); } }
@keyframes prog { from { stroke-dashoffset: var(--len); } }
@keyframes glint { 0% { stroke-dashoffset: 30; opacity: 0; } 10% { opacity: 1; } 55% { opacity: 1; } 70%, 100% { stroke-dashoffset: calc(var(--len) * -1 + 210); opacity: 0; } }
@keyframes tip { 0%, 100% { opacity: 0.5; } 50% { opacity: 1; } }
@keyframes avIn { from { opacity: 0; transform: translate(-50%, -50%) scale(0.85); } to { opacity: 1; transform: translate(-50%, -50%) scale(1); } }
@keyframes ripple { 0% { transform: scale(1); opacity: 0.9; } 100% { transform: scale(1.35); opacity: 0; } }
@keyframes breathe { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.05); } }
@keyframes rise { 0% { opacity: 0; transform: translateY(0) scale(0.6); } 20% { opacity: 0.9; } 100% { opacity: 0; transform: translateY(-190px) scale(1); } }
@keyframes arc { from { stroke-dashoffset: 471.24; } }
@keyframes live { 0% { box-shadow: 0 0 0 0 rgb(139 232 198 / 0.7); } 100% { box-shadow: 0 0 0 8px rgb(139 232 198 / 0); } }
@keyframes ring { to { stroke-dashoffset: -200; } }
@keyframes float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-5px); } }
@keyframes kenburns { from { transform: scale(1.02); } to { transform: scale(1.08) translateY(-1%); } }
@keyframes sweep { 0% { left: -60%; } 30%, 100% { left: 130%; } }
@keyframes spark { 0%, 100% { opacity: 0; transform: translateY(6px) scale(0.6); } 50% { opacity: 0.9; transform: translateY(-10px) scale(1); } }
@keyframes ticks { from { opacity: 0; transform: scale(0.92); } to { opacity: 1; transform: none; } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes shine { 0% { left: -70%; } 55%, 100% { left: 120%; } }
@keyframes swap { from { opacity: 0; transform: translateX(-24px); } to { opacity: 1; transform: none; } }
@keyframes draw { from { stroke-dashoffset: 150; } }
@keyframes sheen { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }
@keyframes bar { from { width: 0; } }
@media (max-height: 720px) {
  .cover { min-height: 330px; }
  .cover-bottom { bottom: 36px; }
  .gauge { width: 186px; }
  .cover-bottom h1 { font-size: 27px; }
  .hl-sub { font-size: 12px; margin-top: 6px; }
  .name-tag { top: 80px; }
  .login-card { padding: 18px 16px calc(14px + env(safe-area-inset-bottom)); }
  .login-form { gap: 10px; }
  .field-wrap, .btn-primary { height: 50px; }
}
@media (prefers-reduced-motion: reduce) {
  .cover-img, .cover-sweep, .sparks i, .g-tip, .gold-text { animation: none !important; }
}
</style>
