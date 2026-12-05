<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import ContactPhonesSheet from '../components/ContactPhonesSheet.vue'
import { useClientAuthStore } from '../stores/auth'
import { LOGO_HD_SRC } from '../branding/logo'

const logoHd = LOGO_HD_SRC

const auth = useClientAuthStore()
const contactOpen = ref(false)

const displayMobile = computed(() => {
  const m = auth.pendingMobile || ''
  if (m.length === 11) return `${m.slice(0, 4)} ••• ${m.slice(7)}`
  return m || '0912 ••• 0000'
})

onMounted(() => {
  auth.fetchClinicInfo()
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
        <router-link to="/" class="icon-btn" aria-label="بازگشت">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </router-link>
        <span dir="ltr" class="brand-en">Heidari Diet</span>
        <span style="width: 44px" />
      </header>

      <div class="content">
        <!-- hero -->
        <div class="up hero">
          <div class="avatar-wrap">
            <img src="/assets/ec0b5230fa33aa3af0511a1ea5aabcb8.jpg" alt="مدیر Heidari Diet" class="doc-photo" />
            <img :src="logoHd" alt="" class="logo-badge" />
          </div>
          <div class="hero-txt">
            <h1>به Heidari Diet خوش آمدی</h1>
            <p>
              این اپلیکیشن <b>ویژهٔ مراجعان کلینیک</b> است. شمارهٔ <b dir="ltr">{{ displayMobile }}</b> هنوز ثبت نشده؛ بعد از اولین مراجعه، دسترسی تو فعال می‌شود.
            </p>
          </div>
        </div>

        <!-- 3-step timeline -->
        <ol class="up steps-card" style="animation-delay: 0.15s">
          <li class="step">
            <span class="num num-1">۱</span>
            <span class="st-txt">
              <span class="s-t">مراجعه به کلینیک</span>
              <span class="s-d">یک نوبت مشاوره بگیر و حضوری سر بزن.</span>
            </span>
          </li>
          <li class="step">
            <span class="num num-other">۲</span>
            <span class="st-txt">
              <span class="s-t">اندازه‌گیری با InBody</span>
              <span class="s-d">ترکیب بدنت سنجیده می‌شود و برنامه و سقف کالری‌ات تعیین می‌شود.</span>
            </span>
          </li>
          <li class="step">
            <span class="num num-other">۳</span>
            <span class="st-txt">
              <span class="s-t">فعال شدن پنل</span>
              <span class="s-d">با پیامک خبرت می‌کنیم؛ با همین شماره وارد شو.</span>
            </span>
          </li>
        </ol>

        <div class="up foot" style="animation-delay: 0.3s">
          <button type="button" class="btn-primary" data-testid="appointment-contact-btn" @click="contactOpen = true">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z" />
            </svg>
            تماس و رزرو نوبت
          </button>
          <router-link to="/" class="btn-sec">ورود با شمارهٔ دیگر</router-link>
          <p v-if="auth.clinic?.address" class="clinic-meta">
            {{ auth.clinic.address }}<template v-if="auth.clinic.hours"> · {{ auth.clinic.hours }}</template>
          </p>
        </div>
      </div>
      <ContactPhonesSheet :open="contactOpen" type="appointment" source="new_user" @close="contactOpen = false" />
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
  padding: 20px 22px 24px;
}
.bg-rings {
  position: absolute;
  inset: 0;
  pointer-events: none;
}
.r1 {
  position: absolute;
  top: 10px;
  left: 50%;
  width: 400px;
  height: 400px;
  margin-left: -200px;
  border-radius: 50%;
  border: 1px solid rgb(13 42 33 / 0.06);
}
.r2 {
  position: absolute;
  top: 70px;
  left: 50%;
  width: 280px;
  height: 280px;
  margin-left: -140px;
  border-radius: 50%;
  border: 1px dashed rgb(176 138 69 / 0.3);
  animation: spin 90s linear infinite;
}
.r3 {
  position: absolute;
  bottom: -260px;
  left: 50%;
  width: 620px;
  height: 520px;
  margin-left: -310px;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(27 110 82 / 0.14), rgb(27 110 82 / 0));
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
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
  text-decoration: none;
}
.content {
  position: relative;
  z-index: 1;
  flex: 1;
  margin-top: 20px;
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.hero {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
  text-align: center;
}
.avatar-wrap {
  position: relative;
  width: 128px;
  height: 128px;
  animation: float 5s ease-in-out infinite;
}
.doc-photo {
  width: 128px;
  height: 128px;
  border-radius: 42px;
  object-fit: cover;
  object-position: 55% 18%;
  box-shadow: 0 0 0 4px #ffffff, 0 0 0 6px rgb(201 162 90 / 0.7), 0 30px 60px -24px rgb(40 34 20 / 0.5);
}
.logo-badge {
  position: absolute;
  bottom: -8px;
  left: -8px;
  width: 44px;
  height: 44px;
  border-radius: 14px;
  object-fit: contain;
  background: #ffffff;
  box-shadow: 0 0 0 3px #ffffff, 0 8px 18px rgb(0 0 0 / 0.25);
}
.hero-txt {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.hero-txt h1 {
  margin: 0;
  font-size: 24px;
  line-height: 1.5;
  font-weight: 900;
}
.hero-txt p {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.95;
  font-weight: 500;
  color: #34433c;
}
.hero-txt p b:first-of-type {
  color: #14553f;
}
.steps-card {
  list-style: none;
  margin: 0;
  padding: 16px;
  border-radius: 26px;
  display: flex;
  flex-direction: column;
  gap: 14px;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.88), rgb(255 255 255 / 0.6));
  box-shadow: 0 1px 0 #ffffff inset, 0 22px 44px -26px rgb(40 34 20 / 0.35), 0 0 0 1px rgb(13 42 33 / 0.04);
}
.step {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  position: relative;
}
.step + .step::before {
  content: '';
  position: absolute;
  right: 17px;
  top: -14px;
  height: 14px;
  width: 2px;
  background: linear-gradient(180deg, rgb(201 162 90 / 0.2), rgb(201 162 90 / 0.6));
}
.num {
  width: 36px;
  height: 36px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  font-size: 14px;
  font-weight: 900;
}
.num-1 {
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
}
.num-other {
  color: #7a5a22;
  background: rgb(201 162 90 / 0.2);
}
.st-txt {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.s-t {
  font-size: 14px;
  font-weight: 900;
  color: #0d2a21;
}
.s-d {
  font-size: 12px;
  line-height: 1.8;
  font-weight: 500;
  color: #4f5d56;
}
.foot {
  margin-top: auto;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.btn-primary {
  width: 100%;
  height: 56px;
  border: 0;
  border-radius: 18px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  cursor: pointer;
  font: 800 15px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52 0%, #0f4a37 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 14px 28px -10px rgb(15 74 55 / 0.7);
  text-decoration: none;
}
.btn-sec {
  width: 100%;
  height: 50px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font: 800 14px/1 Vazirmatn, sans-serif;
  color: #7a5a22;
  background: rgb(201 162 90 / 0.16);
  text-decoration: none;
}
.clinic-meta {
  margin: 4px 0 0;
  text-align: center;
  font-size: 11px;
  color: #6a776f;
  line-height: 1.7;
}
.up {
  animation: up 0.7s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes up { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: none; } }
@keyframes float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-6px); } }
@keyframes spin { to { transform: rotate(360deg); } }
</style>
