<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { panelApi } from '../api'
import { usePanelAuthStore } from '../stores/auth'
import { LOGO_HD_SRC } from '../branding/logo'

const logoHd = LOGO_HD_SRC

const router = useRouter()
const auth = usePanelAuthStore()

const identifier = ref('')
const password = ref('')
const showPass = ref(false)
const remember = ref(true)
const checking = ref(false)
const errorMsg = ref('')

async function submit() {
  if (checking.value) return
  if (!identifier.value.trim() || !password.value) {
    errorMsg.value = 'نام کاربری و رمز عبور را وارد کنید.'
    return
  }
  checking.value = true
  errorMsg.value = ''
  try {
    const { data } = await panelApi.post('/auth/login', {
      username: identifier.value.trim(),
      password: password.value,
    })
    const token = data?.token
    const staff = data?.staff || data?.user
    if (!token || !staff) {
      errorMsg.value = 'پاسخ ورود نامعتبر بود. آدرس API یا پیکربندی پنل را بررسی کنید.'
      return
    }
    auth.setSession(token, staff)
    router.replace('/dashboard')
  } catch (err) {
    errorMsg.value = extractErrorMessage(err, 'نام کاربری یا رمز عبور درست نیست.')
  } finally {
    checking.value = false
  }
}
</script>

<template>
  <div dir="rtl" class="login-root">
    <!-- form side -->
    <section class="form-side">
      <div class="brand-hdr">
        <img :src="logoHd" alt="لوگوی Heidari Diet" class="brand-img" />
        <div class="brand-txt">
          <span class="b-fa" dir="ltr">Heidari Diet</span>
          <span class="b-sub">پنل مدیریت</span>
        </div>
      </div>

      <form class="panel" @submit.prevent="submit">
        <div class="hdr-txt">
          <h1>ورود به پنل مدیریت</h1>
          <p>با حساب مدیر یا کارشناس کلینیک وارد شو.</p>
        </div>

        <div v-if="errorMsg" class="err" role="alert">{{ errorMsg }}</div>

        <div class="fgrp">
          <label class="lbl" for="user">نام کاربری یا شماره موبایل</label>
          <div class="field">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6a776f" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="8" r="4" />
              <path d="M4 21a8 8 0 0 1 16 0" />
            </svg>
            <input
              id="user"
              v-model="identifier"
              autocomplete="username"
              placeholder="مثلاً admin یا 0912…"
              data-testid="panel-username"
              @input="errorMsg = ''"
            />
          </div>
        </div>

        <div class="fgrp">
          <div class="pass-top">
            <label class="lbl" for="pass">رمز عبور</label>
            <a class="forgot" href="mailto:info@mheidari.ir?subject=%D8%A8%D8%A7%D8%B2%DB%8C%D8%A7%D8%A8%DB%8C%20%D8%B1%D9%85%D8%B2%20%D9%BE%D9%86%D9%84">رمز را فراموش کرده‌ای؟</a>
          </div>
          <div class="field">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6a776f" stroke-width="1.9" stroke-linecap="round">
              <rect x="5" y="11" width="14" height="9" rx="2" />
              <path d="M8 11V8a4 4 0 0 1 8 0v3" />
            </svg>
            <input
              id="pass"
              v-model="password"
              :type="showPass ? 'text' : 'password'"
              autocomplete="current-password"
              dir="ltr"
              placeholder="••••••••"
              data-testid="panel-password"
              @input="errorMsg = ''"
            />
            <button type="button" class="eye" :aria-label="showPass ? 'پنهان کردن رمز' : 'نمایش رمز'" @click="showPass = !showPass">
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
                <circle cx="12" cy="12" r="3" />
              </svg>
            </button>
          </div>
        </div>

        <label class="chk">
          <input v-model="remember" type="checkbox" />
          این دستگاه را به خاطر بسپار
        </label>

        <div v-if="checking" role="status" class="checking-row">
          <span aria-hidden="true" class="spin-dot" />
          در حال ورود…
        </div>

        <button type="submit" class="btn" :disabled="!identifier.trim() || !password || checking" data-testid="panel-login-submit">
          ورود به پنل
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M19 12H5M11 6l-6 6 6 6" />
          </svg>
        </button>
      </form>

      <span class="copy">© Heidari Diet · فقط برای کارکنان کلینیک</span>
    </section>

    <!-- brand side -->
    <aside class="brand" aria-hidden="true">
      <img src="/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg" alt="" class="brand-bg" />
      <span class="brand-grad" />
      <div class="brand-in">
        <span class="gold-tag">Heidari Diet · Admin</span>
        <h2>همهٔ مراجعان، در یک نگاه.</h2>
        <p>پیگیری ثبت وعده‌ها، سقف‌های InBody، چت و پیغام روزانه و اشتراک‌ها از یک پنل.</p>
        <div class="feats">
          <div class="feat">
            <i><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2" /></svg></i>
            <span>وضعیت لحظه‌ای ثبت وعده و رد شدن از سقف</span>
          </div>
          <div class="feat">
            <i><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" /></svg></i>
            <span>چت با مراجعان و پیغام‌های روزانه</span>
          </div>
          <div class="feat">
            <i><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18v12H3zM3 10h18M7 15h4" /></svg></i>
            <span>اشتراک‌ها، تمدید و پرداخت‌ها</span>
          </div>
        </div>
      </div>
    </aside>
  </div>
</template>

<style scoped>
.login-root {
  min-height: 100vh;
  display: flex;
  flex-wrap: wrap;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background:
    radial-gradient(60% 50% at 85% 0%, rgb(31 138 95 / 0.16), rgb(31 138 95 / 0) 70%),
    radial-gradient(50% 45% at 30% 100%, rgb(201 162 90 / 0.16), rgb(201 162 90 / 0) 70%),
    linear-gradient(rgb(13 42 33 / 0.035) 1px, transparent 1px) 0 0 / 100% 32px,
    linear-gradient(90deg, rgb(13 42 33 / 0.035) 1px, transparent 1px) 0 0 / 32px 100%,
    #eef0ec;
}
.form-side {
  flex: 1 1 520px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 48px 24px;
  gap: 22px;
}
.brand-hdr { display: flex; align-items: center; gap: 12px; }
.brand-img { width: 38px; height: 38px; border-radius: 10px; object-fit: contain; background: #ffffff; box-shadow: 0 10px 24px -10px rgb(0 0 0 / 0.4); }
.brand-txt { display: flex; flex-direction: column; gap: 2px; }
.b-fa { font-size: 16px; font-weight: 900; }
.b-sub { font-size: 11.5px; font-weight: 700; color: #8a6a32; }
.panel {
  position: relative;
  width: 100%;
  max-width: 440px;
  border-radius: 16px;
  padding: 34px 32px;
  display: flex;
  flex-direction: column;
  gap: 20px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.78), rgb(255 255 255 / 0.55));
  backdrop-filter: blur(24px) saturate(170%);
  border: 1px solid rgb(255 255 255 / 0.8);
  box-shadow: 0 1px 0 #ffffff inset, 0 30px 70px -36px rgb(13 42 33 / 0.45);
  animation: up 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.hdr-txt { display: flex; flex-direction: column; gap: 6px; }
.hdr-txt h1 { margin: 0; font-size: 24px; font-weight: 900; }
.hdr-txt p { margin: 0; font-size: 13.5px; line-height: 1.8; font-weight: 500; color: #4f5d56; }
.fgrp { display: flex; flex-direction: column; gap: 8px; }
.pass-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.lbl { font-size: 12.5px; font-weight: 800; color: #34433c; }
.forgot { font-size: 12px; font-weight: 700; color: #14553f; text-decoration: none; white-space: nowrap; }
.forgot:hover { text-decoration: underline; }
.field {
  display: flex;
  align-items: center;
  gap: 10px;
  height: 50px;
  padding: 0 14px;
  border-radius: 10px;
  background: rgb(255 255 255 / 0.85);
  border: 1px solid rgb(13 42 33 / 0.12);
}
.field:focus-within { border-color: #1b6e52; box-shadow: 0 0 0 3px rgb(27 110 82 / 0.14); background: #ffffff; }
.field input { flex: 1; min-width: 0; border: 0; outline: none; background: transparent; font: 600 14.5px/1 Vazirmatn, sans-serif; color: #0d2a21; }
.field input::placeholder { color: #8a968f; font-weight: 500; }
.eye { width: 34px; height: 34px; border: 0; border-radius: 8px; cursor: pointer; display: grid; place-items: center; color: #6a776f; background: transparent; }
.eye:hover { background: rgb(13 42 33 / 0.06); }
.chk { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #34433c; cursor: pointer; }
.chk input { width: 18px; height: 18px; accent-color: #1b6e52; }
.checking-row { display: flex; align-items: center; justify-content: center; gap: 8px; font-size: 13px; font-weight: 800; color: #14553f; }
.spin-dot { width: 16px; height: 16px; border-radius: 50%; border: 2.5px solid rgb(27 110 82 / 0.2); border-top-color: #1b6e52; animation: spin 0.8s linear infinite; }
.btn {
  width: 100%;
  height: 50px;
  border: 0;
  border-radius: 10px;
  cursor: pointer;
  font: 800 15px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.2) inset, 0 14px 26px -14px rgb(15 74 55 / 0.8);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
}
.btn:hover:not(:disabled) { filter: brightness(1.08); }
.btn:disabled { opacity: 0.45; cursor: not-allowed; }
.err { font-size: 12.5px; font-weight: 700; color: #a4321f; background: rgb(200 65 47 / 0.08); border: 1px solid rgb(200 65 47 / 0.2); padding: 9px 12px; border-radius: 9px; }
.copy { font-size: 11.5px; font-weight: 600; color: #8a968f; }
.brand {
  flex: 1 1 520px;
  min-width: 0;
  position: relative;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  padding: 48px;
  color: #ffffff;
  background: #0b241c;
}
.brand-bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: 50% 25%; opacity: 0.55; }
.brand-grad { position: absolute; inset: 0; background: linear-gradient(200deg, rgb(11 36 28 / 0.2) 0%, rgb(11 36 28 / 0.65) 55%, rgb(8 30 23 / 0.95) 100%); }
.brand-in { position: relative; display: flex; flex-direction: column; gap: 18px; max-width: 460px; }
.gold-tag { align-self: flex-start; font-size: 11.5px; font-weight: 800; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); padding: 5px 11px; border-radius: 6px; }
.brand-in h2 { margin: 0; font-size: 32px; line-height: 1.5; font-weight: 900; }
.brand-in p { margin: 0; font-size: 14px; line-height: 2; font-weight: 500; color: rgb(255 255 255 / 0.78); }
.feats { display: flex; flex-direction: column; gap: 8px; }
.feat { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 12px; background: rgb(255 255 255 / 0.08); border: 1px solid rgb(255 255 255 / 0.12); backdrop-filter: blur(14px); font-size: 13px; font-weight: 700; }
.feat i { width: 36px; height: 36px; border-radius: 9px; display: grid; place-items: center; flex: 0 0 auto; color: #e3c88a; background: rgb(227 200 138 / 0.14); }
@keyframes up { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }
@keyframes spin { to { transform: rotate(360deg); } }
@media (max-width: 900px) {
  .brand { display: none; }
  .login-wrap { padding: 16px; min-height: 100dvh; }
  .card { width: 100%; max-width: 420px; padding: 22px 18px; }
  .inp { font-size: 16px; height: 48px; }
  .btn { min-height: 48px; width: 100%; }
}
</style>
