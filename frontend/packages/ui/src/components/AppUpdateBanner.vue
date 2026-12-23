<script setup lang="ts">
/**
 * «نسخهٔ جدید آمد»: checks /version.json (written at build time) when the app opens, every few minutes
 * and whenever the user comes back to it. On «به‌روزرسانی»: activate the newest service worker, drop
 * all caches, reload. The push subscription (tied to the SW registration) is kept.
 */
import { onMounted, onUnmounted, ref } from 'vue'
import { toFaDigits } from '../utils/persian'

const props = withDefaults(defineProps<{ build: string; intervalMs?: number; bottom?: number }>(), { intervalMs: 5 * 60 * 1000, bottom: 14 })

const newVersion = ref<string | null>(null)
const updating = ref(false)
const hidden = ref(false)
let timer: number | null = null

async function check() {
  if (!props.build || import.meta.env.DEV) return
  try {
    const res = await fetch(`/version.json?t=${Date.now()}`, { cache: 'no-store' })
    if (!res.ok) return
    const info = await res.json()
    if (info?.build && info.build !== props.build) newVersion.value = String(info.version || '')
  } catch {
    /* offline: try later */
  }
}

async function update() {
  updating.value = true
  try {
    if ('serviceWorker' in navigator) {
      const reg = await navigator.serviceWorker.getRegistration('/')
      if (reg) {
        await reg.update().catch(() => {})
        reg.waiting?.postMessage({ type: 'SKIP_WAITING' })
        // give a freshly installed worker a moment to take over
        await new Promise((r) => setTimeout(r, 900))
      }
    }
    if ('caches' in window) {
      const keys = await caches.keys()
      await Promise.all(keys.map((k) => caches.delete(k)))
    }
  } catch {
    /* reload anyway */
  }
  const url = new URL(window.location.href)
  url.searchParams.set('v', String(Date.now()))
  window.location.replace(url.toString())
}

function onVisible() {
  if (document.visibilityState === 'visible') check()
}

onMounted(() => {
  check()
  timer = window.setInterval(check, props.intervalMs)
  document.addEventListener('visibilitychange', onVisible)
})
onUnmounted(() => {
  if (timer) window.clearInterval(timer)
  document.removeEventListener('visibilitychange', onVisible)
})
</script>

<template>
  <div v-if="newVersion && !hidden" class="upd" :style="{ bottom: `calc(${bottom}px + env(safe-area-inset-bottom))` }" role="alertdialog" aria-live="polite" data-testid="app-update-banner">
    <span class="upd-ic" aria-hidden="true">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7" /><path d="M21 4v5h-5" /></svg>
    </span>
    <span class="upd-t">
      <b>نسخهٔ جدید آمد</b>
      <small>نسخهٔ {{ toFaDigits(newVersion) }} آماده است؛ برای دیدن تغییرات به‌روزرسانی کن.</small>
    </span>
    <button type="button" class="upd-go" :disabled="updating" data-testid="app-update-now" @click="update">
      {{ updating ? 'در حال به‌روزرسانی…' : 'به‌روزرسانی' }}
    </button>
    <button type="button" class="upd-x" aria-label="بعداً" @click="hidden = true">✕</button>
  </div>
</template>

<style scoped>
.upd {
  position: fixed; z-index: 9999; inset-inline: 12px; bottom: calc(14px + env(safe-area-inset-bottom));
  max-width: 460px; margin: 0 auto; display: flex; align-items: center; gap: 10px;
  padding: 12px 12px 12px 10px; border-radius: 18px; direction: rtl;
  background: linear-gradient(160deg, #1b6e52, #0f4a37); color: #fff;
  box-shadow: 0 18px 40px -14px rgb(8 40 30 / 0.7); font-family: Vazirmatn, Tahoma, sans-serif;
  animation: upd-in 0.35s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
}
.upd-ic { width: 38px; height: 38px; flex: 0 0 auto; display: grid; place-items: center; border-radius: 12px; background: rgb(255 255 255 / 0.14); color: #e9cf93; }
.upd-t { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1; }
.upd-t b { font-size: 14px; font-weight: 900; }
.upd-t small { font-size: 11.5px; line-height: 1.7; opacity: 0.85; }
.upd-go { flex: 0 0 auto; min-height: 38px; padding: 0 14px; border: 0; border-radius: 12px; background: #e9cf93; color: #3d2c0b; font: inherit; font-size: 13px; font-weight: 900; cursor: pointer; }
.upd-go:disabled { opacity: 0.75; }
.upd-x { flex: 0 0 auto; width: 28px; height: 28px; border: 0; border-radius: 9px; background: transparent; color: rgb(255 255 255 / 0.7); cursor: pointer; font-size: 13px; }
@keyframes upd-in { from { opacity: 0; transform: translateY(20px); } }
</style>
