<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, formatTimeFa, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'

const auth = useClientAuthStore()
const toast = useClientToastStore()

const loading = ref(true)
const messages = ref<any[]>([])
const yesterdayMeals = ref<Array<{ id: number; name: string; logged: boolean }>>([])
const yesterdayDate = ref<string>('')
const mustRead = ref<any>(null)

const unreadCount = computed(() => messages.value.filter((m) => !m.read_at).length)
const missedYesterday = computed(() => yesterdayMeals.value.filter((m) => !m.logged))
const loggedYesterday = computed(() => yesterdayMeals.value.filter((m) => m.logged))
const firstName = computed(() => auth.client?.first_name || (auth.client?.full_name || '').split(' ')[0] || 'دوست عزیز')

async function load() {
  loading.value = true
  try {
    const { data } = await clientApi.get('/inbox')
    messages.value = data.messages || []
    // Backend only fills yesterday_meals when yesterday is inside [starts_on..ends_on].
    // Empty array hides the missed-yesterday card (e.g. program starts today).
    yesterdayMeals.value = data.yesterday_meals || []
    yesterdayDate.value = data.yesterday_date || data.yesterday || ''
    mustRead.value = data.must_read_article || null
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

async function markRead(m: any) {
  if (m.read_at) return
  try {
    await clientApi.post(`/inbox/${m.id}/read`)
    m.read_at = new Date().toISOString()
  } catch {}
}

function formatMsgTime(iso?: string | null) {
  if (!iso) return ''
  const d = iso.slice(0, 10)
  return `${formatJalaliShort(d)} · ${formatTimeFa(iso)}`
}

function iconPalette(kind?: string) {
  if (kind === 'alert' || kind === 'missed') return { bg: 'rgb(196 109 85 / 0.14)', color: '#8f3f2a' }
  if (kind === 'encourage' || kind === 'celebrate') return { bg: 'rgb(27 110 82 / 0.12)', color: '#1b6e52' }
  if (kind === 'reminder') return { bg: 'rgb(201 162 90 / 0.18)', color: '#8a6a32' }
  return { bg: 'rgb(122 168 138 / 0.18)', color: '#3f7356' }
}

onMounted(load)
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <header class="hdr up">
        <router-link to="/home" class="icon-btn" aria-label="بازگشت به خانه">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </router-link>
        <div class="hdr-mid">
          <h1>پیغام‌ها</h1>
          <span>از طرف کلینیک · {{ toFaDigits(unreadCount) }} خوانده‌نشده</span>
        </div>
        <span style="width: 44px" />
      </header>

      <div class="scroll-col">
        <!-- important: missed meals from yesterday -->
        <article v-if="missedYesterday.length > 0" class="glass up imp-card" style="animation-delay: 0.08s">
          <div class="mgr-row">
            <img src="/assets/ec0b5230fa33aa3af0511a1ea5aabcb8.jpg" alt="مدیر کلینیک" class="mgr-avatar" />
            <div class="mgr-meta">
              <span class="mgr-name">مدیر کلینیک</span>
              <span class="m-time">امروز · ۹:۰۰</span>
            </div>
            <span class="imp-pill">مهم</span>
          </div>

          <h2>دیروز {{ toFaDigits(missedYesterday.length) }} وعده ثبت نکردی</h2>

          <div class="pills-wrap" aria-label="وضعیت وعده‌های دیروز">
            <span v-for="ym in yesterdayMeals" :key="ym.id" class="mealpill" :class="ym.logged ? 'ok' : 'miss'">
              <svg v-if="ym.logged" aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                <path d="M5 12.5l4.5 4.5L19 7.5" />
              </svg>
              <svg v-else aria-hidden="true" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round">
                <path d="M6 6l12 12M18 6 6 18" />
              </svg>
              {{ ym.name }}
            </span>
          </div>

          <p class="imp-p">
            {{ firstName }} جان، دیروز
            {{ loggedYesterday.length ? `فقط ${loggedYesterday.map((m) => m.name).join(' و ')} ثبت شده بود` : 'هیچ وعده‌ای ثبت نشده بود' }}
            و راستش کمی ناراحت شدم. وقتی وعده‌ها ثبت نشوند، ما نمی‌توانیم بگوییم امروز چقدر دیگر جا داری و زحمت جلسه‌های دستگاه هم کمتر نتیجه می‌دهد.
          </p>

          <div class="why-box">
            <span class="why-t">چرا ثبت هر وعده مهم است؟</span>
            <ul>
              <li>سقف کالری و درشت‌مغذی‌های فردا را بر اساس امروز تنظیم می‌کنیم.</li>
              <li>اگر چیزی جا بماند، حساب «چقدر مانده» اشتباه می‌شود.</li>
              <li>حتی یک عکس ساده از بشقاب هم کافی است.</li>
            </ul>
          </div>

          <div class="imp-acts">
            <router-link :to="{ path: '/log', query: yesterdayDate ? { day: yesterdayDate } : {} }" class="btn-primary">
              ثبت وعده‌های دیروز
            </router-link>
            <router-link to="/home" class="btn-sec">باشه، امروز ثبت می‌کنم</router-link>
          </div>
        </article>

        <!-- must-read article -->
        <router-link v-if="mustRead" :to="`/blog/${mustRead.slug}`" class="glass msg up art-card" style="animation-delay: 0.12s">
          <img
            :src="mustRead.cover_url || '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg'"
            alt=""
            class="art-thumb"
          />
          <div class="msg-body-col">
            <span class="art-kicker">امروز حتماً این رو بخون</span>
            <span class="m-title">{{ mustRead.title }}</span>
            <span class="m-time">
              {{ (mustRead.kind || mustRead.type) === 'video' ? 'ویدئو' : 'مقاله' }} · {{ toFaDigits(mustRead.read_minutes || 4) }} دقیقه
            </span>
          </div>
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#7d8a83" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="flex: 0 0 auto">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </router-link>

        <!-- daily messages -->
        <span class="up sec-lbl" style="animation-delay: 0.16s">پیغام‌های روزانه</span>

        <div v-if="loading" class="glass msg">در حال بارگذاری پیغام‌ها…</div>
        <div v-else-if="!messages.length" class="glass msg">هنوز پیغامی برای شما ثبت نشده است.</div>

        <button
          v-for="(m, idx) in messages"
          :key="m.id"
          type="button"
          class="glass msg up msg-btn"
          :style="{ animationDelay: `${0.2 + idx * 0.05}s` }"
          @click="markRead(m)"
        >
          <span class="m-ico" aria-hidden="true" :style="{ background: iconPalette(m.kind).bg, color: iconPalette(m.kind).color }">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path v-if="m.kind === 'encourage' || m.kind === 'celebrate'" d="M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z" />
              <path v-else-if="m.kind === 'reminder'" d="M8 3v4M16 3v4M3.5 10h17M3.5 5h17v15h-17z" />
              <path v-else d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z" />
            </svg>
          </span>
          <div class="msg-body-col">
            <div class="msg-top">
              <span class="m-title">{{ m.title || 'پیغام کلینیک' }}</span>
              <span class="m-time">{{ formatMsgTime(m.created_at) }}</span>
            </div>
            <span class="m-body">{{ m.body }}</span>
          </div>
          <span v-if="!m.read_at" class="unread" aria-label="خوانده‌نشده" />
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen {
  position: relative;
  width: 100%;
  max-width: 420px;
  min-height: 100dvh;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  padding: 20px 16px 24px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.glass {
  position: relative;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.84), rgb(255 255 255 / 0.58));
  backdrop-filter: blur(26px) saturate(160%);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(40 34 20 / 0.3), 0 0 0 1px rgb(13 42 33 / 0.04);
}
.hdr { display: flex; align-items: center; justify-content: space-between; padding: 0 4px; }
.hdr-mid { display: flex; flex-direction: column; align-items: center; gap: 1px; }
.hdr-mid h1 { margin: 0; font-size: 17px; font-weight: 900; }
.hdr-mid span { font-size: 11px; font-weight: 600; color: #5d6a63; }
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
.scroll-col { display: flex; flex-direction: column; gap: 10px; }
.imp-card {
  border-radius: 26px;
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 22px 44px -26px rgb(143 63 42 / 0.45), 0 0 0 1px rgb(196 109 85 / 0.25);
}
.imp-card h2 { margin: 0; font-size: 17px; font-weight: 900; }
.mgr-row { display: flex; align-items: center; gap: 10px; }
.mgr-avatar {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  object-fit: cover;
  object-position: 55% 18%;
  box-shadow: 0 0 0 2px #ffffff, 0 0 0 3.5px rgb(201 162 90 / 0.7);
}
.mgr-meta { flex: 1; display: flex; flex-direction: column; gap: 1px; }
.mgr-name { font-size: 13px; font-weight: 800; }
.imp-pill { font-size: 10.5px; font-weight: 800; color: #8f3f2a; background: rgb(196 109 85 / 0.12); padding: 4px 10px; border-radius: 999px; }
.pills-wrap { display: flex; flex-wrap: wrap; gap: 6px; }
.mealpill { display: inline-flex; align-items: center; gap: 4px; padding: 5px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; }
.mealpill.ok { color: #14553f; background: rgb(27 110 82 / 0.12); }
.mealpill.miss { color: #8f3f2a; background: rgb(196 109 85 / 0.12); }
.imp-p { margin: 0; font-size: 13px; line-height: 1.95; font-weight: 500; color: #34433c; }
.why-box { border-radius: 16px; padding: 12px 14px; background: rgb(27 110 82 / 0.07); display: flex; flex-direction: column; gap: 6px; }
.why-t { font-size: 12px; font-weight: 800; color: #14553f; }
.why-box ul { margin: 0; padding: 0 16px 0 0; font-size: 12px; line-height: 1.9; font-weight: 500; color: #34433c; }
.imp-acts { display: flex; gap: 8px; }
.btn-primary {
  flex: 1 1 auto;
  height: 50px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font: 700 14px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52 0%, #0f4a37 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.25) inset, 0 12px 24px -10px rgb(15 74 55 / 0.7);
  text-decoration: none;
}
.btn-sec {
  flex: 0 0 auto;
  height: 50px;
  padding: 0 14px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  font: 700 13px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
  background: rgb(255 255 255 / 0.7);
  border: 1px solid rgb(13 42 33 / 0.08);
  text-decoration: none;
}
.art-card { align-items: center; text-decoration: none; color: inherit; }
.art-thumb { width: 56px; height: 56px; border-radius: 14px; object-fit: cover; object-position: 50% 25%; flex: 0 0 auto; }
.art-kicker { font-size: 10.5px; font-weight: 800; color: #8a6a32; }
.sec-lbl { font-size: 12px; font-weight: 800; color: #5d6a63; padding: 6px 6px 0; }
.msg { border-radius: 22px; padding: 14px; display: flex; gap: 12px; align-items: flex-start; }
.msg-btn { width: 100%; border: 0; text-align: right; font-family: Vazirmatn, sans-serif; cursor: pointer; }
.m-ico { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; flex: 0 0 auto; }
.msg-body-col { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.msg-top { display: flex; justify-content: space-between; gap: 8px; }
.m-title { font-size: 14px; font-weight: 800; color: #0d2a21; }
.m-body { font-size: 12px; line-height: 1.8; font-weight: 500; color: #4f5d56; }
.m-time { font-size: 10.5px; font-weight: 600; color: #6a776f; white-space: nowrap; }
.unread { width: 8px; height: 8px; border-radius: 50%; background: #c9a25a; flex: 0 0 auto; margin-top: 6px; }
.up { animation: up 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes up { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
</style>
