<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toFaDigits } from '@heidari/ui'

const props = withDefaults(
  defineProps<{
    unreadChat?: number
    locked?: boolean
    useSheetEmit?: boolean
  }>(),
  {
    unreadChat: 0,
    locked: false,
    useSheetEmit: false,
  }
)

const emit = defineEmits<{
  (e: 'open-log'): void
}>()

const route = useRoute()
const router = useRouter()
const is = (names: string[]) => names.includes(String(route.name || ''))

/** first-use guide above the + button; gone for good after the first tap (or ✕) */
const HINT_KEY = 'heidari.client.fabHintDone'
const showHint = ref(localStorage.getItem(HINT_KEY) !== '1')
function hideHint() {
  showHint.value = false
  localStorage.setItem(HINT_KEY, '1')
}

function onFabClick() {
  hideHint()
  if (props.locked) {
    router.push('/renew')
    return
  }
  if (props.useSheetEmit) {
    emit('open-log')
  } else {
    router.push('/log')
  }
}
</script>

<template>
  <nav class="tb-glass tabbar" aria-label="منوی اصلی">
    <router-link to="/home" class="tab" :class="{ on: is(['home', 'expired']) }" :aria-current="is(['home']) ? 'page' : undefined">
      <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
        <path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-4.5v-6h-5v6H5a1 1 0 0 1-1-1z" />
      </svg>
      خانه
    </router-link>

    <router-link :to="locked ? '/renew' : '/calendar'" class="tab" :class="{ on: is(['calendar']), muted: locked }">
      <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3.5" y="5" width="17" height="15" rx="3" />
        <path d="M3.5 10h17M8 3v4M16 3v4" />
      </svg>
      تقویم
    </router-link>

    <div class="fab-slot">
      <Transition name="fh">
        <div v-if="showHint && !locked" class="fab-hint" role="note" data-testid="fab-hint">
          <button type="button" class="fh-x" aria-label="بستن راهنما" @click="hideHint">
            <svg aria-hidden="true" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
          </button>
          <b>ثبت غذا از اینجا 👇</b>
          <span>هر وعده را با عکس یا نوشتن ثبت کن</span>
        </div>
      </Transition>
      <button
        type="button"
        class="fab"
        :class="{ locked, pulse: showHint && !locked }"
        :aria-label="locked ? 'ثبت وعده قفل است — تمدید اشتراک' : 'ثبت وعدهٔ جدید'"
        data-testid="fab-log"
        @click="onFabClick"
      >
        <svg v-if="locked" aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
          <rect x="5" y="11" width="14" height="10" rx="2.5" />
          <path d="M8 11V8a4 4 0 0 1 8 0v3" />
        </svg>
        <svg v-else aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
          <path d="M12 5v14M5 12h14" />
        </svg>
      </button>
      <span class="fab-lbl" aria-hidden="true">ثبت غذا</span>
    </div>

    <router-link :to="locked ? '/renew' : '/chat'" class="tab" :class="{ on: is(['chat']), muted: locked }">
      <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
        <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" />
        <path d="M8.5 12h.01M12 12h.01M15.5 12h.01" />
      </svg>
      گفتگو
      <span v-if="!locked && unreadChat > 0" class="unread-badge" :aria-label="`${toFaDigits(unreadChat)} پیام جدید`">
        {{ toFaDigits(unreadChat) }}
      </span>
    </router-link>

    <router-link to="/profile" class="tab" :class="{ on: is(['profile']) }">
      <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="8" r="4" />
        <path d="M4 21a8 8 0 0 1 16 0" />
      </svg>
      پروفایل
    </router-link>
  </nav>
</template>

<style scoped>
.tb-glass {
  position: relative;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.88), rgb(255 255 255 / 0.64));
  backdrop-filter: blur(26px) saturate(160%);
  -webkit-backdrop-filter: blur(26px) saturate(160%);
  box-shadow:
    0 1px 0 rgb(255 255 255 / 0.9) inset,
    0 22px 44px -26px rgb(40 34 20 / 0.3),
    0 0 0 1px rgb(13 42 33 / 0.04);
}
.tb-glass::before {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  padding: 1px;
  background: linear-gradient(160deg, rgb(255 255 255 / 1), rgb(255 255 255 / 0.3) 40%, rgb(255 255 255 / 0.2) 70%, rgb(176 138 69 / 0.4));
  -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
  -webkit-mask-composite: xor;
  mask-composite: exclude;
  pointer-events: none;
}
.tabbar.tabbar {
  position: fixed;
  left: 50%;
  transform: translateX(-50%);
  bottom: calc(12px + env(safe-area-inset-bottom, 0px));
  width: min(calc(100% - 24px), 416px);
  height: 72px;
  border-radius: 28px;
  padding: 0 8px;
  display: flex;
  align-items: center;
  z-index: 30;
}
.tab {
  flex: 1 1 0;
  min-width: 0;
  min-height: 52px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  background: none;
  border: 0;
  cursor: pointer;
  font: 600 10px/1 Vazirmatn, sans-serif;
  color: #6a776f;
  position: relative;
  z-index: 1;
  text-decoration: none;
}
.tab.on {
  color: #0f4a37;
  font-weight: 800;
}
.tab.muted {
  opacity: 0.55;
}
.tab:hover {
  color: #0d2a21;
  text-decoration: none;
}
.fab-slot {
  flex: 1 1 0;
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 9px;
}
.fab-lbl { font: 800 10px/1 Vazirmatn, sans-serif; color: #0f4a37; }
.fab.pulse::after {
  content: '';
  position: absolute;
  inset: -6px;
  border-radius: 24px;
  border: 2.5px solid #c9a25a;
  animation: fab-pulse 1.6s ease-out infinite;
  pointer-events: none;
}
@keyframes fab-pulse { from { transform: scale(0.92); opacity: 1; } to { transform: scale(1.25); opacity: 0; } }
.fab-hint {
  position: absolute;
  bottom: calc(100% + 54px);
  left: 50%;
  transform: translateX(-50%);
  width: max-content;
  max-width: 230px;
  padding: 11px 30px 11px 14px;
  border-radius: 16px;
  background: linear-gradient(150deg, #f6dc9c, #d6ac5c);
  color: #0b2a20;
  text-align: center;
  display: flex;
  flex-direction: column;
  gap: 2px;
  box-shadow: 0 18px 34px -14px rgb(8 30 23 / 0.7), 0 0 0 3px rgb(255 255 255 / 0.85);
  animation: fh-bob 1.8s ease-in-out infinite;
  z-index: 2;
}
.fab-hint::after {
  content: '';
  position: absolute;
  top: 100%;
  left: 50%;
  margin-left: -8px;
  border: 8px solid transparent;
  border-top-color: #d6ac5c;
}
.fab-hint b { font-size: 13.5px; font-weight: 900; }
.fab-hint span { font-size: 11px; font-weight: 700; opacity: 0.75; }
.fh-x { position: absolute; top: 7px; right: 7px; width: 20px; height: 20px; border: 0; border-radius: 7px; display: grid; place-items: center; background: rgb(11 42 32 / 0.1); color: #0b2a20; cursor: pointer; }
@keyframes fh-bob { 0%, 100% { transform: translateX(-50%) translateY(0); } 50% { transform: translateX(-50%) translateY(-6px); } }
.fh-enter-active, .fh-leave-active { transition: opacity 0.25s; }
.fh-enter-from, .fh-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) { .fab-hint, .fab.pulse::after { animation: none; } }
.fab {
  width: 58px;
  height: 58px;
  border-radius: 20px;
  border: 0;
  cursor: pointer;
  display: grid;
  place-items: center;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow:
    0 1px 0 rgb(255 255 255 / 0.25) inset,
    0 16px 30px -10px rgb(15 74 55 / 0.75);
  margin-top: -30px;
  transition: transform 0.2s;
  position: relative;
  z-index: 1;
}
.fab:hover:not(.locked) {
  transform: translateY(-2px) rotate(90deg);
}
.fab.locked {
  background: linear-gradient(180deg, #98a39d, #79857e);
  box-shadow: 0 12px 24px -12px rgb(13 42 33 / 0.45);
}
.unread-badge {
  position: absolute;
  top: 4px;
  left: 50%;
  margin-left: -18px;
  min-width: 16px;
  height: 16px;
  padding: 0 4px;
  border-radius: 999px;
  background: #c8412f;
  color: #ffffff;
  font-size: 9.5px;
  font-weight: 800;
  display: grid;
  place-items: center;
  border: 2px solid #ffffff;
}
</style>
