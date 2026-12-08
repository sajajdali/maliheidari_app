<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { busy } from '../stores/busy'

/** Thin gold bar for any loading + a soft centered spinner when a page takes a moment. */
const active = computed(() => busy.route || busy.api > 0)
const showBar = ref(false)
const showOverlay = ref(false)
let barT: ReturnType<typeof setTimeout> | undefined
let ovT: ReturnType<typeof setTimeout> | undefined

watch(active, (on) => {
  clearTimeout(barT)
  if (on) barT = setTimeout(() => (showBar.value = true), 120)
  else barT = setTimeout(() => (showBar.value = false), 180)
})
watch(() => busy.route, (on) => {
  clearTimeout(ovT)
  if (on) ovT = setTimeout(() => (showOverlay.value = true), 260)
  else showOverlay.value = false
})
onBeforeUnmount(() => { clearTimeout(barT); clearTimeout(ovT) })
</script>

<template>
  <div class="ld-bar" :class="{ on: showBar }" aria-hidden="true"><i /></div>
  <Transition name="ld-fade">
    <div v-if="showOverlay" class="ld-ov" role="status" aria-live="polite">
      <div class="ld-card">
        <svg class="ld-ring" width="58" height="58" viewBox="0 0 58 58" aria-hidden="true">
          <circle cx="29" cy="29" r="24" fill="none" stroke="rgba(27,110,82,0.14)" stroke-width="5" />
          <circle class="ld-arc" cx="29" cy="29" r="24" fill="none" stroke="url(#ldg)" stroke-width="5" stroke-linecap="round" stroke-dasharray="48 151" />
          <defs><linearGradient id="ldg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1b6e52" /><stop offset="1" stop-color="#c9a25a" /></linearGradient></defs>
        </svg>
        <svg class="ld-leaf" width="22" height="22" viewBox="0 0 24 24" fill="#1b6e52" aria-hidden="true"><path d="M19 4C11 4 5 9 5 16c0 1.3.3 2.6.8 3.7C7 15 10 11.5 14.5 9.5 11 12 8.6 15.4 7.3 20.4c1.1.4 2.3.6 3.7.6 6 0 9-6 9-14 0-1-.4-3-1-3z" /></svg>
        <span>یک لحظه…</span>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
.ld-bar { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 200; pointer-events: none; opacity: 0; transition: opacity 0.2s; overflow: hidden; }
.ld-bar.on { opacity: 1; }
.ld-bar i { position: absolute; inset: 0 auto 0 0; width: 40%; border-radius: 3px; background: linear-gradient(90deg, transparent, #c9a25a, #1b6e52, transparent); animation: ld-slide 1.1s ease-in-out infinite; }
@keyframes ld-slide { from { transform: translateX(-110%); } to { transform: translateX(260%); } }
.ld-ov { position: fixed; inset: 0; z-index: 190; display: grid; place-items: center; background: rgba(239, 236, 229, 0.55); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); }
.ld-card { position: relative; display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 22px 28px 18px; border-radius: 22px; background: rgba(255, 255, 255, 0.92); box-shadow: 0 24px 50px -22px rgba(13, 42, 33, 0.45); }
.ld-card span { font-size: 12.5px; font-weight: 800; color: #3d4b44; }
.ld-ring { animation: ld-spin 0.9s linear infinite; }
.ld-leaf { position: absolute; top: 40px; left: 50%; margin-left: -11px; animation: ld-pulse 1.2s ease-in-out infinite; }
@keyframes ld-spin { to { transform: rotate(360deg); } }
@keyframes ld-pulse { 50% { transform: scale(0.8); opacity: 0.6; } }
.ld-fade-enter-active, .ld-fade-leave-active { transition: opacity 0.2s; }
.ld-fade-enter-from, .ld-fade-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) { .ld-ring, .ld-leaf, .ld-bar i { animation-duration: 3s; } }
</style>
