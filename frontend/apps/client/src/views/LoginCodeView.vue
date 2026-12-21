<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { toEnDigits, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'

const router = useRouter()
const auth = useClientAuthStore()
const toast = useClientToastStore()

const code = ref('')
const verifying = ref(false)
const seconds = ref(119)
const inputEl = ref<HTMLInputElement | null>(null)
let iv: number | undefined

const maskedMobile = computed(() => {
  const m = auth.pendingMobile || ''
  if (m.length === 11) {
    return `${m.slice(0, 4)} ••• ••${m.slice(9)}`
  }
  return m || '0912 ••• ••00'
})

const timerText = computed(() => {
  if (seconds.value <= 0) return 'کد نرسید؟'
  const mm = Math.floor(seconds.value / 60)
  const ss = seconds.value % 60
  return `ارسال دوباره تا ${toFaDigits(mm)}:${toFaDigits(ss < 10 ? '0' + ss : ss)}`
})

const boxes = computed(() => {
  const full = code.value.length === 4
  return [0, 1, 2, 3].map((i) => ({
    v: code.value[i] ? toFaDigits(code.value[i]) : '',
    cls:
      'otp' +
      (code.value[i] ? ' filled' : '') +
      (i === Math.min(code.value.length, 3) && !full ? ' cur' : '') +
      (full ? ' ok' : ''),
  }))
})

function startTimer() {
  if (iv) window.clearInterval(iv)
  seconds.value = 119
  iv = window.setInterval(() => {
    if (seconds.value > 0) seconds.value--
    else if (iv) window.clearInterval(iv)
  }, 1000)
}

function onCodeInput(ev: Event) {
  const raw = (ev.target as HTMLInputElement).value
  const clean = toEnDigits(raw).replace(/\D/g, '').slice(0, 4)
  code.value = clean
  if (clean.length === 4 && !verifying.value) {
    verify()
  }
}

async function verify() {
  if (code.value.length !== 4 || verifying.value) return
  if (!auth.pendingMobile) {
    router.replace('/')
    return
  }
  verifying.value = true
  try {
    const { data } = await clientApi.post('/auth/verify-otp', {
      mobile: auth.pendingMobile,
      code: code.value,
    })
    auth.setSession(data.token, data.client)
    router.replace(data.client?.has_active_program ? '/home' : '/expired')
  } catch (err) {
    toast.error(extractErrorMessage(err))
    code.value = ''
    inputEl.value?.focus()
  } finally {
    verifying.value = false
  }
}

async function resend() {
  if (seconds.value > 0 || !auth.pendingMobile) return
  try {
    const { data } = await clientApi.post('/auth/request-otp', { mobile: auth.pendingMobile })
    auth.pendingDevCode = data.dev_code || null
    startTimer()
    listenForSmsCode()
    toast.ok('کد تأیید دوباره ارسال شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

/**
 * Android Chrome: read the code straight from the SMS (WebOTP API) and log in, no typing.
 * Works when the SMS ends with the line "@<this domain> #<code>".
 * iPhone: autocomplete="one-time-code" shows the code above the keyboard; one tap fills it and we auto-submit.
 */
let otpAbort: AbortController | null = null
async function listenForSmsCode() {
  if (!('OTPCredential' in window) || !navigator.credentials) return
  otpAbort?.abort()
  otpAbort = new AbortController()
  try {
    const cred: any = await navigator.credentials.get({ otp: { transport: ['sms'] }, signal: otpAbort.signal } as any)
    const got = toEnDigits(String(cred?.code || '')).replace(/\D/g, '').slice(0, 4)
    if (got.length === 4 && !verifying.value) {
      code.value = got
      verify()
    }
  } catch {
    // aborted / user dismissed / unsupported: manual entry still works
  }
}

onMounted(() => {
  if (!auth.pendingMobile) {
    router.replace('/')
    return
  }
  startTimer()
  inputEl.value?.focus()
  listenForSmsCode()
})

onUnmounted(() => {
  if (iv) window.clearInterval(iv)
  otpAbort?.abort()
})
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <div aria-hidden="true" class="bg-rings">
        <div class="r1" />
        <div class="r2" />
        <div class="r3" />
      </div>

      <header class="hdr">
        <router-link to="/" class="icon-btn" aria-label="بازگشت و تغییر شماره">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </router-link>
        <span dir="ltr" class="brand-en">Heidari Diet</span>
        <span style="width: 44px" />
      </header>

      <!-- medallion -->
      <div class="up medallion">
        <span aria-hidden="true" class="medallion-pulse" />
        <svg aria-hidden="true" width="62" height="62" viewBox="0 0 24 24" fill="none" stroke="#1b6e52" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
          <rect x="6.5" y="2.5" width="11" height="19" rx="3" />
          <path d="M10.5 18h3" />
          <path d="M9.5 9.5l2 2 3.5-4" stroke="#c9a25a" stroke-width="1.8" />
        </svg>
      </div>

      <div class="up intro" style="animation-delay: 0.1s">
        <h1>کد تأیید</h1>
        <p>کد ۴ رقمی به شمارهٔ <b dir="ltr">{{ maskedMobile }}</b> پیامک شد.</p>
      </div>

      <form class="up otp-form" style="animation-delay: 0.2s" @submit.prevent="verify">
        <fieldset class="fs">
          <legend class="sr">کد ۴ رقمی</legend>
          <div class="otp-wrap">
            <div dir="ltr" aria-hidden="true" class="otp-boxes">
              <span v-for="(b, idx) in boxes" :key="idx" :class="b.cls">{{ b.v }}</span>
            </div>
            <label for="otp" class="sr">کد ۴ رقمی</label>
            <input
              id="otp"
              ref="inputEl"
              :value="code"
              class="otp-input"
              dir="ltr"
              inputmode="numeric"
              autocomplete="one-time-code"
              maxlength="4"
              data-testid="client-otp-input"
              @input="onCodeInput"
            />
          </div>

          <div v-if="verifying" role="status" class="verifying-row">
            <span aria-hidden="true" class="spin-dot" />
            در حال بررسی کد…
          </div>
        </fieldset>

        <div class="resend-row">
          <span class="timer-txt">{{ timerText }}</span>
          <button type="button" class="link-btn" :disabled="seconds > 0" @click="resend">ارسال دوباره</button>
        </div>
      </form>

      <div class="up foot" style="animation-delay: 0.3s">
        <button type="button" class="btn-primary" :disabled="verifying || code.length < 4" data-testid="client-verify-otp" @click="verify">
          ورود به پنل
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M19 12H5M11 6l-6 6 6 6" />
          </svg>
        </button>
        <router-link to="/" class="edit-link">شماره را اشتباه زدی؟ ویرایش شماره</router-link>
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
  padding: 20px 20px 28px;
}
.bg-rings {
  position: absolute;
  inset: 0;
  pointer-events: none;
}
.r1 {
  position: absolute;
  top: 40px;
  left: 50%;
  width: 420px;
  height: 420px;
  margin-left: -210px;
  border-radius: 50%;
  border: 1px solid rgb(13 42 33 / 0.06);
}
.r2 {
  position: absolute;
  top: 100px;
  left: 50%;
  width: 300px;
  height: 300px;
  margin-left: -150px;
  border-radius: 50%;
  border: 1px dashed rgb(176 138 69 / 0.3);
  animation: spin 80s linear infinite;
}
.r3 {
  position: absolute;
  bottom: -260px;
  left: 50%;
  width: 620px;
  height: 520px;
  margin-left: -310px;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(27 110 82 / 0.16), rgb(27 110 82 / 0));
}
.hdr {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.brand-en {
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.32em;
  color: #8a6a32;
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  cursor: pointer;
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
  text-decoration: none;
}
.medallion {
  position: relative;
  z-index: 1;
  align-self: center;
  margin-top: 64px;
  width: 140px;
  height: 140px;
  border-radius: 44px;
  display: grid;
  place-items: center;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.9), rgb(255 255 255 / 0.55));
  box-shadow: 0 1px 0 #ffffff inset, 0 30px 60px -24px rgb(40 34 20 / 0.4), 0 0 0 1px rgb(13 42 33 / 0.05);
}
.medallion-pulse {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  animation: pulse 2.4s ease-out infinite;
}
.intro {
  position: relative;
  z-index: 1;
  margin-top: 28px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  text-align: center;
}
.intro h1 {
  margin: 0;
  font-size: 28px;
  font-weight: 900;
}
.intro p {
  margin: 0;
  font-size: 14px;
  line-height: 1.9;
  font-weight: 500;
  color: #4f5d56;
}
.intro b {
  color: #0d2a21;
}
.otp-form {
  position: relative;
  z-index: 1;
  margin-top: 32px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.fs {
  border: 0;
  margin: 0;
  padding: 0;
}
.sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
}
.otp-wrap {
  position: relative;
  margin: 0 14px;
}
.otp-boxes {
  display: flex;
  gap: 12px;
}
.otp-input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
  border: 0;
  padding: 0;
  margin: 0;
  font-size: 16px;
  cursor: text;
  color: transparent;
  background: transparent;
}
.otp {
  flex: 1 1 0;
  min-width: 0;
  height: 72px;
  border-radius: 20px;
  background: rgb(255 255 255 / 0.85);
  border: 1px solid rgb(13 42 33 / 0.1);
  color: #0d2a21;
  display: grid;
  place-items: center;
  font: 900 28px/1 Vazirmatn, sans-serif;
  transition: border-color 0.25s, box-shadow 0.25s, transform 0.25s;
  box-shadow: 0 10px 24px -18px rgb(13 42 33 / 0.5);
}
.otp.filled {
  border-color: rgb(27 110 82 / 0.5);
  background: #ffffff;
}
.otp-wrap:focus-within .otp.cur {
  border-color: #1b6e52;
  box-shadow: 0 0 0 4px rgb(27 110 82 / 0.14);
  transform: translateY(-3px);
}
.otp.ok {
  border-color: #1b6e52;
  box-shadow: 0 0 0 3px rgb(27 110 82 / 0.18);
}
.verifying-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin-top: 14px;
  font-size: 13px;
  font-weight: 800;
  color: #14553f;
}
.spin-dot {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2.5px solid rgb(27 110 82 / 0.2);
  border-top-color: #1b6e52;
  animation: spin 0.8s linear infinite;
}
.resend-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: -6px;
}
.timer-txt {
  font-size: 12.5px;
  font-weight: 700;
  color: #4f5d56;
}
.link-btn {
  background: none;
  border: 0;
  cursor: pointer;
  font: 800 13px/1 Vazirmatn, sans-serif;
  color: #0f5a43;
  padding: 12px 4px;
  min-height: 44px;
}
.link-btn:disabled {
  color: #8a968f;
  cursor: default;
}
.foot {
  position: relative;
  z-index: 1;
  margin-top: auto;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.btn-primary {
  position: relative;
  overflow: hidden;
  width: 100%;
  height: 56px;
  border: 0;
  border-radius: 18px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  font: 700 16px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52 0%, #0f4a37 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 14px 28px -10px rgb(15 74 55 / 0.7);
}
.btn-primary:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
.btn-primary::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  width: 60%;
  left: -70%;
  background: linear-gradient(100deg, transparent, rgb(255 255 255 / 0.28), transparent);
  animation: shine 3.2s ease-in-out infinite 1s;
}
.edit-link {
  min-height: 44px;
  display: grid;
  place-items: center;
  font-size: 13px;
  font-weight: 700;
  color: #4f5d56;
  text-decoration: none;
}
.up {
  animation: up 0.7s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes shine { 0% { left: -70%; } 55%, 100% { left: 120%; } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes up { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: none; } }
@keyframes pulse { 0% { box-shadow: 0 0 0 0 rgb(201 162 90 / 0.4); } 100% { box-shadow: 0 0 0 18px rgb(201 162 90 / 0); } }
</style>
