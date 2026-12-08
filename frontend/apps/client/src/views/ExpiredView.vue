<script setup lang="ts">
import { computed, ref } from 'vue'
import { ClientAvatar, formatJalaliFull } from '@heidari/ui'
import { useClientAuthStore } from '../stores/auth'
import ClientTabBar from '../components/ClientTabBar.vue'

const auth = useClientAuthStore()
const sheetOpen = ref(false)
const meals = ['صبحانه', 'ناهار', 'میان‌وعده', 'شام']
const todayStr = computed(() => formatJalaliFull(new Date().toISOString().slice(0, 10)))
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <!-- header -->
      <header class="hdr">
        <div class="u-box">
          <ClientAvatar class="av" :name="auth.client?.full_name" :src="auth.client?.avatar_url" :size="44" />
          <div class="u-txt">
            <h1>{{ auth.client?.full_name || 'مراجع کلینیک' }}</h1>
            <span>{{ todayStr }}</span>
          </div>
        </div>
        <router-link to="/profile" class="icon-btn" aria-label="پروفایل و خروج">
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></svg>
        </router-link>
        <router-link to="/chat" class="icon-btn" aria-label="گفتگو با کلینیک">
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" />
          </svg>
        </router-link>
      </header>

      <!-- expired dark emerald banner -->
      <router-link to="/renew" role="alert" class="exp-banner">
        <span aria-hidden="true" class="exp-ico">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <rect x="5" y="11" width="14" height="9" rx="2" />
            <path d="M8 11V8a4 4 0 0 1 8 0v3" />
          </svg>
        </span>
        <span class="exp-txt">
          <span class="exp-t">اشتراکت به پایان رسیده است</span>
          <span class="exp-s">برای ثبت غذا و دیدن برنامه، تمدید کن.</span>
        </span>
        <span class="exp-cta">تمدید</span>
      </router-link>

      <!-- locked summary card -->
      <button type="button" class="locked card lock-card" aria-label="خلاصهٔ امروز قفل است" @click="sheetOpen = true">
        <span aria-hidden="true" class="lock-inner">
          <span class="lock-bars">
            <span class="dash">— —</span>
            <span class="bar" style="width: 140px" />
            <span class="bar" style="width: 100px" />
          </span>
          <svg width="136" height="81" viewBox="0 0 320 190">
            <path d="M310 170 A150 150 0 0 0 10 170" fill="none" stroke="rgb(13 42 33 / 0.1)" stroke-width="12" stroke-linecap="round" />
          </svg>
        </span>
        <span class="veil">
          <span class="lock-pill">
            <svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
            قفل تا تمدید
          </span>
        </span>
      </button>

      <!-- locked meals -->
      <section class="meals-sec">
        <h2>وعده‌های امروز</h2>
        <button v-for="m in meals" :key="m" type="button" class="locked" :aria-label="`ثبت ${m} قفل است`" @click="sheetOpen = true">
          <span class="mrow">
            <span class="ico" aria-hidden="true">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
            </span>
            <span class="m-txt"><b>{{ m }}</b><span>ثبت غیرفعال است</span></span>
          </span>
        </button>
      </section>

      <!-- locked tab bar -->
      <ClientTabBar :locked="true" @open-log="sheetOpen = true" />

      <!-- renew sheet -->
      <div v-if="sheetOpen" class="modal-root">
        <button type="button" class="scrim" aria-label="بستن" @click="sheetOpen = false" />
        <section role="dialog" aria-modal="true" class="sheet">
          <span aria-hidden="true" class="handle" />
          <span aria-hidden="true" class="sh-ico">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
          </span>
          <h2>برای ثبت غذا باید تمدید کنی</h2>
          <p>تا تمدید نکنی، ثبت وعده، تقویم و برنامهٔ روزانه قفل می‌مانند. اطلاعات و سابقه‌ات محفوظ است.</p>
          <router-link to="/renew" class="btn-primary">تمدید اشتراک</router-link>
          <button type="button" class="btn-text" @click="sheetOpen = false">بعداً</button>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen { position: relative; width: 100%; max-width: 420px; min-height: 100dvh; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%); padding: 20px 16px 106px; display: flex; flex-direction: column; gap: 14px; }
.hdr { display: flex; align-items: center; justify-content: space-between; padding: 0 4px; }
.u-box { display: flex; align-items: center; gap: 10px; }
.av { width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; font-size: 17px; font-weight: 800; color: #ffffff; background: linear-gradient(160deg, #1b6e52, #0f4a37); }
.u-txt { display: flex; flex-direction: column; gap: 1px; }
.u-txt h1 { margin: 0; font-size: 17px; font-weight: 900; }
.u-txt span { font-size: 11px; font-weight: 600; color: #5d6a63; }
.icon-btn { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; color: #0d2a21; border: 1px solid rgb(13 42 33 / 0.08); background: rgb(255 255 255 / 0.7); text-decoration: none; }
.exp-banner { border-radius: 22px; padding: 14px; display: flex; align-items: center; gap: 12px; color: #ffffff; background: linear-gradient(160deg, #0f4a37, #0b3a2b); box-shadow: 0 20px 40px -20px rgb(13 42 33 / 0.7); text-decoration: none; }
.exp-ico { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; background: rgb(227 200 138 / 0.18); color: #e3c88a; flex: 0 0 auto; }
.exp-txt { flex: 1; display: flex; flex-direction: column; gap: 2px; }
.exp-t { font-size: 14.5px; font-weight: 900; }
.exp-s { font-size: 11.5px; font-weight: 500; color: rgb(255 255 255 / 0.78); }
.exp-cta { flex: 0 0 auto; padding: 8px 12px; border-radius: 12px; font-size: 12px; font-weight: 800; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.card { border-radius: 26px; background: linear-gradient(155deg, rgb(255 255 255 / 0.82), rgb(255 255 255 / 0.56)); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04); }
.locked { position: relative; width: 100%; border: 0; cursor: pointer; font-family: Vazirmatn, sans-serif; text-align: right; padding: 0; background: none; }
.lock-card { height: 200px; border-radius: 28px; overflow: hidden; }
.lock-inner { position: absolute; inset: 18px; display: flex; justify-content: space-between; }
.lock-bars { display: flex; flex-direction: column; gap: 8px; }
.dash { font-size: 34px; font-weight: 900; color: #9aa49f; }
.bar { height: 10px; border-radius: 5px; background: rgb(13 42 33 / 0.08); }
.veil { position: absolute; inset: 0; border-radius: inherit; display: grid; place-items: center; background: rgb(243 240 233 / 0.55); backdrop-filter: blur(5px); }
.lock-pill { display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; border-radius: 999px; font-size: 12px; font-weight: 800; color: #ffffff; background: #0d2a21; box-shadow: 0 10px 20px -10px rgb(13 42 33 / 0.6); }
.meals-sec { display: flex; flex-direction: column; gap: 6px; }
.meals-sec h2 { margin: 0 6px 2px; font-size: 16px; font-weight: 900; color: #6a776f; }
.mrow { min-height: 50px; border-radius: 18px; padding: 7px 12px; display: flex; align-items: center; gap: 10px; background: rgb(255 255 255 / 0.55); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05); }
.ico { width: 30px; height: 30px; border-radius: 10px; display: grid; place-items: center; color: #9aa49f; background: rgb(13 42 33 / 0.06); flex: 0 0 auto; }
.m-txt { flex: 1; display: flex; flex-direction: column; gap: 1px; }
.m-txt b { font-size: 14px; font-weight: 800; color: #7d8a83; }
.m-txt span { font-size: 11px; font-weight: 600; color: #9aa49f; }
.modal-root { position: fixed; inset: 0; z-index: 50; display: flex; justify-content: center; align-items: flex-end; }
.scrim { position: absolute; inset: 0; border: 0; padding: 0; cursor: pointer; background: rgb(13 42 33 / 0.42); backdrop-filter: blur(3px); }
.sheet { position: relative; z-index: 2; width: 100%; max-width: 420px; border-radius: 34px 34px 0 0; padding: 12px 22px 26px; display: flex; flex-direction: column; align-items: center; gap: 12px; text-align: center; background: #ffffff; box-shadow: 0 -24px 60px -20px rgb(13 42 33 / 0.4); }
.handle { width: 40px; height: 5px; border-radius: 999px; background: rgb(13 42 33 / 0.15); }
.sh-ico { width: 64px; height: 64px; border-radius: 22px; display: grid; place-items: center; color: #8a6a32; background: rgb(201 162 90 / 0.16); }
.sheet h2 { margin: 0; font-size: 20px; font-weight: 900; }
.sheet p { margin: 0; font-size: 13px; line-height: 1.9; font-weight: 500; color: #4f5d56; }
.btn-primary { width: 100%; height: 54px; border-radius: 18px; display: flex; align-items: center; justify-content: center; font: 800 15px/1 Vazirmatn, sans-serif; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a 60%, #b08a45); text-decoration: none; }
.btn-text { min-height: 44px; border: 0; background: none; cursor: pointer; font: 700 13px/1 Vazirmatn, sans-serif; color: #4f5d56; }
</style>
