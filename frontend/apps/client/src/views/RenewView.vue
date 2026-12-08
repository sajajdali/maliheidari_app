<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { addDaysIso, formatJalaliShort, formatNumber, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'
import { LOGO_HD_SRC } from '../branding/logo'

const logoHd = LOGO_HD_SRC

const auth = useClientAuthStore()
const toast = useClientToastStore()

const phase = ref<'form' | 'paying' | 'done'>('form')
const packages = ref<any[]>([])
const selectedId = ref<number | null>(null)
const code = ref('')
const appliedCode = ref(false)
const discountAmount = ref(0)

async function load() {
  try {
    const { data } = await clientApi.get('/packages')
    packages.value = data.packages || []
    const best = packages.value.find((p) => p.is_featured || p.is_popular) || packages.value[0]
    if (best) selectedId.value = best.id
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)

const selectedPkg = computed(() => packages.value.find((p) => p.id === selectedId.value) || packages.value[0] || null)
const basePrice = computed(() => Number(selectedPkg.value?.discount_price_toman || selectedPkg.value?.price_toman || 0))
const finalPrice = computed(() => Math.max(0, basePrice.value - discountAmount.value))
const activeUntil = computed(() => {
  const days = Number(selectedPkg.value?.duration_days || 90)
  const untilIso = addDaysIso(new Date().toISOString().slice(0, 10), days)
  return formatJalaliShort(untilIso)
})

function applyCode() {
  if (!code.value.trim()) return
  appliedCode.value = true
  discountAmount.value = Math.round(basePrice.value * 0.1)
  toast.ok('کد تخفیف اعمال شد.')
}

async function pay() {
  if (!selectedPkg.value) return
  phase.value = 'paying'
  try {
    const { data } = await clientApi.post('/orders', {
      package_id: selectedPkg.value.id,
    })
    if (data.gateway === 'stub' && data.authority) {
      await clientApi.get(`/payments/callback/stub`, {
        params: { Authority: data.authority, Status: 'OK' },
      })
      await auth.fetchMe()
      phase.value = 'done'
    } else if (data.redirect_url) {
      window.location.href = data.redirect_url
    } else {
      await auth.fetchMe()
      phase.value = 'done'
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
    phase.value = 'form'
  }
}

// each step of this page starts at the top
watch(phase, () => window.scrollTo({ top: 0, behavior: 'smooth' }))
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <!-- FORM -->
      <div v-if="phase === 'form'" class="scroll-col">
        <header class="hdr">
          <router-link to="/home" class="icon-btn" aria-label="بازگشت">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M9 6l6 6-6 6" />
            </svg>
          </router-link>
          <h1>تمدید اشتراک</h1>
          <span style="width: 44px" />
        </header>

        <div class="card app-card">
          <img :src="logoHd" alt="لوگوی Heidari Diet" class="app-logo" />
          <div class="app-txt">
            <span class="app-t" dir="ltr">Heidari Diet</span>
            <span class="app-s">دسترسی کامل به برنامهٔ غذایی و کارشناس</span>
          </div>
        </div>

        <h2 class="sec-h">مدت تمدید را انتخاب کن</h2>
        <div role="radiogroup" aria-label="مدت اشتراک" class="plans">
          <button
            v-for="p in packages"
            :key="p.id"
            type="button"
            role="radio"
            :aria-checked="selectedId === p.id"
            class="plan"
            :class="{ on: selectedId === p.id }"
            @click="selectedId = p.id"
          >
            <span v-if="p.is_featured || p.is_popular" class="badge">پیشنهاد کلینیک</span>
            <span class="radio" aria-hidden="true" />
            <span class="p-mid">
              <span class="p-name">{{ p.name || p.name_fa }}</span>
              <span class="p-sub">{{ p.note || p.description || `${toFaDigits(p.duration_days)} روز دسترسی کامل` }}</span>
            </span>
            <span class="p-price">{{ formatNumber(p.discount_price_toman || p.price_toman) }} تومان</span>
          </button>
        </div>

        <div class="card inc-card">
          <span class="inc-h">همه‌چیز در اشتراک:</span>
          <ul>
            <li>ثبت وعده با عکس و هوش مصنوعی</li>
            <li>سقف کالری و درشت‌مغذی‌ها بر اساس InBody</li>
            <li>چت با کارشناس کلینیک و مقاله‌های ویژه</li>
          </ul>
        </div>

        <form class="code-form" @submit.prevent="applyCode">
          <input v-model="code" class="in" placeholder="کد تخفیف (اختیاری)" @input="appliedCode = false; discountAmount = 0" />
          <button type="submit" class="apply">اعمال</button>
        </form>

        <div v-if="selectedPkg" class="card sum-card">
          <div class="line"><span>اشتراک {{ selectedPkg.name || selectedPkg.name_fa }}</span><b>{{ formatNumber(basePrice) }} تومان</b></div>
          <div v-if="appliedCode && discountAmount > 0" class="line" style="color: #14553f">
            <span>تخفیف</span>
            <b style="color: #14553f">{{ formatNumber(discountAmount) }} تومان</b>
          </div>
          <div class="line total">
            <span>قابل پرداخت</span>
            <b>{{ formatNumber(finalPrice) }} تومان</b>
          </div>
          <span class="until">فعال تا {{ activeUntil }} · پرداخت از درگاه امن بانکی</span>
        </div>

        <button type="button" class="pay" :disabled="!selectedPkg" @click="pay">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="5" y="11" width="14" height="9" rx="2" />
            <path d="M8 11V8a4 4 0 0 1 8 0v3" />
          </svg>
          پرداخت و فعال‌سازی
        </button>
      </div>

      <!-- PAYING -->
      <div v-if="phase === 'paying'" class="center-box">
        <span aria-hidden="true" class="spinner" />
        <span class="pay-msg">در حال انتقال به درگاه پرداخت…</span>
      </div>

      <!-- DONE -->
      <div v-if="phase === 'done'" class="center-box">
        <span aria-hidden="true" class="ok-circle">
          <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12.5l4.5 4.5L19 7.5" />
          </svg>
        </span>
        <h1 class="done-h">اشتراکت فعال شد</h1>
        <p class="done-p">دسترسی تو تا <b>{{ activeUntil }}</b> فعال است. همه‌چیز از همان‌جایی که بودی ادامه پیدا می‌کند.</p>
        <router-link to="/home" class="pay" style="margin-top: 10px; text-decoration: none">رفتن به خانه</router-link>
      </div>
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen { position: relative; width: 100%; max-width: 420px; min-height: 100dvh; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%); display: flex; flex-direction: column; }
.scroll-col { padding: 20px 16px 28px; display: flex; flex-direction: column; gap: 12px; }
.hdr { display: flex; align-items: center; justify-content: space-between; }
.hdr h1 { margin: 0; font-size: 17px; font-weight: 900; }
.icon-btn { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; color: #0d2a21; border: 1px solid rgb(13 42 33 / 0.08); background: rgb(255 255 255 / 0.7); text-decoration: none; }
.card { border-radius: 24px; padding: 14px; background: linear-gradient(155deg, rgb(255 255 255 / 0.88), rgb(255 255 255 / 0.62)); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04); }
.app-card { display: flex; align-items: center; gap: 12px; }
.app-logo { width: 38px; height: 38px; border-radius: 12px; object-fit: contain; background: #ffffff; }
.app-txt { display: flex; flex-direction: column; gap: 2px; }
.app-t { font-size: 14px; font-weight: 900; }
.app-s { font-size: 11.5px; font-weight: 700; color: #5d6a63; }
.sec-h { margin: 6px 4px 2px; font-size: 15px; font-weight: 900; }
.plans { display: flex; flex-direction: column; gap: 12px; }
.plan { position: relative; width: 100%; border: 0; cursor: pointer; text-align: right; font-family: Vazirmatn, sans-serif; border-radius: 22px; padding: 14px; display: flex; align-items: center; gap: 12px; background: rgb(255 255 255 / 0.72); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.08); }
.plan.on { background: #ffffff; box-shadow: 0 0 0 2px #1b6e52, 0 16px 30px -18px rgb(15 74 55 / 0.6); }
.radio { width: 22px; height: 22px; border-radius: 50%; border: 2px solid rgb(13 42 33 / 0.25); display: grid; place-items: center; flex: 0 0 auto; }
.plan.on .radio { border-color: #1b6e52; }
.plan.on .radio::after { content: ''; width: 10px; height: 10px; border-radius: 50%; background: #1b6e52; }
.p-mid { flex: 1; display: flex; flex-direction: column; gap: 2px; }
.p-name { font-size: 15px; font-weight: 900; color: #0d2a21; }
.p-sub { font-size: 11px; font-weight: 600; color: #5d6a63; }
.p-price { font-size: 14px; font-weight: 900; color: #0d2a21; white-space: nowrap; }
.badge { position: absolute; top: -9px; left: 14px; font-size: 10px; font-weight: 800; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); padding: 3px 9px; border-radius: 999px; }
.inc-card { display: flex; flex-direction: column; gap: 8px; }
.inc-h { font-size: 12px; font-weight: 800; color: #4f5d56; }
.inc-card ul { margin: 0; padding: 0 18px 0 0; font-size: 12.5px; line-height: 2; font-weight: 600; color: #34433c; }
.code-form { display: flex; gap: 8px; margin: 0; }
.in { flex: 1; min-width: 0; height: 46px; border-radius: 14px; border: 1px solid rgb(13 42 33 / 0.1); background: #ffffff; padding: 0 12px; font: 600 14px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.apply { height: 46px; padding: 0 14px; border: 0; border-radius: 14px; cursor: pointer; font: 800 13px/1 Vazirmatn, sans-serif; color: #14553f; background: rgb(27 110 82 / 0.1); }
.sum-card { display: flex; flex-direction: column; gap: 2px; }
.line { display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #4f5d56; padding: 4px 0; }
.line b { color: #0d2a21; font-weight: 800; }
.line.total { border-top: 1px solid rgb(13 42 33 / 0.08); margin-top: 4px; padding-top: 8px; font-size: 14px; }
.line.total span { font-weight: 800; color: #0d2a21; }
.line.total b { font-size: 16px; }
.until { font-size: 11px; font-weight: 600; color: #5d6a63; margin-top: 4px; }
.pay { width: 100%; height: 56px; border: 0; border-radius: 18px; cursor: pointer; font: 800 16px/1 Vazirmatn, sans-serif; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 14px 28px -10px rgb(15 74 55 / 0.7); display: flex; align-items: center; justify-content: center; gap: 8px; }
.center-box { flex: 1; padding: 28px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; text-align: center; }
.spinner { width: 56px; height: 56px; border-radius: 50%; border: 4px solid rgb(27 110 82 / 0.15); border-top-color: #1b6e52; animation: spin 0.9s linear infinite; }
.pay-msg { font-size: 15px; font-weight: 800; }
.ok-circle { width: 96px; height: 96px; border-radius: 50%; display: grid; place-items: center; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 24px 50px -16px rgb(15 74 55 / 0.7), 0 0 0 10px rgb(27 110 82 / 0.1); }
.done-h { margin: 6px 0 0; font-size: 22px; font-weight: 900; }
.done-p { margin: 0; font-size: 13.5px; line-height: 1.9; font-weight: 500; color: #4f5d56; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>
