<script setup lang="ts">
export interface ToastItem {
  id: number
  tone: 'ok' | 'error' | 'warn' | 'info'
  message: string
}

defineProps<{
  items: ToastItem[]
}>()

const emit = defineEmits<{
  dismiss: [id: number]
}>()
</script>

<template>
  <TransitionGroup tag="div" name="hc-t" class="hc-toasts" aria-live="polite" dir="rtl">
    <div v-for="t in items" :key="t.id" class="hc-toast" :class="`t-${t.tone}`" role="status" @click="emit('dismiss', t.id)">
      <span class="hc-toast-ic" aria-hidden="true">
        <svg v-if="t.tone === 'ok'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
        <svg v-else-if="t.tone === 'error'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M12 7v6M12 17h.01" /></svg>
        <svg v-else-if="t.tone === 'warn'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 8v5M12 16.5h.01" /></svg>
        <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 11v6M12 7.5h.01" /></svg>
      </span>
      <span class="hc-toast-msg">{{ t.message }}</span>
      <button type="button" class="hc-toast-x" aria-label="بستن" @click.stop="emit('dismiss', t.id)">
        <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
      </button>
    </div>
  </TransitionGroup>
</template>

<style scoped>
.hc-toasts {
  position: fixed;
  top: calc(12px + env(safe-area-inset-top, 0px));
  left: 50%;
  transform: translateX(-50%);
  z-index: 220;
  width: min(400px, calc(100vw - 24px));
  display: flex;
  flex-direction: column;
  gap: 8px;
  pointer-events: none;
}

.hc-toast {
  --tc: #1b6e52;
  pointer-events: auto;
  position: relative;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 10px 10px 12px;
  border-radius: 16px;
  font-size: 13px;
  font-weight: 700;
  line-height: 1.8;
  color: #0d2a21;
  background: rgba(255, 255, 255, 0.94);
  backdrop-filter: blur(18px) saturate(150%);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  border: 1px solid rgba(255, 255, 255, 0.95);
  box-shadow: 0 18px 38px -18px rgba(13, 42, 33, 0.45), 0 0 0 1px rgba(13, 42, 33, 0.05);
  cursor: pointer;
  overflow: hidden;
}
.hc-toast::after {
  content: '';
  position: absolute;
  inset: auto 0 0 0;
  height: 2.5px;
  background: var(--tc);
  opacity: 0.55;
  transform-origin: right;
  animation: hc-life 4s linear forwards;
}
.hc-toast.t-ok { --tc: #1b6e52; }
.hc-toast.t-error { --tc: #c8412f; }
.hc-toast.t-warn { --tc: #c9962a; }
.hc-toast.t-info { --tc: #3d5f86; }

.hc-toast-ic {
  flex: 0 0 auto;
  width: 30px;
  height: 30px;
  border-radius: 10px;
  display: grid;
  place-items: center;
  color: #fff;
  background: var(--tc);
}
.hc-toast-msg { flex: 1; min-width: 0; }
.hc-toast-x {
  flex: 0 0 auto;
  border: 0;
  width: 26px;
  height: 26px;
  border-radius: 8px;
  display: grid;
  place-items: center;
  background: rgba(13, 42, 33, 0.06);
  color: #6a776f;
  cursor: pointer;
}

.hc-t-enter-active, .hc-t-leave-active { transition: opacity 0.25s, transform 0.25s; }
.hc-t-enter-from { opacity: 0; transform: translateY(-14px) scale(0.97); }
.hc-t-leave-to { opacity: 0; transform: translateY(-10px); }
@keyframes hc-life { from { transform: scaleX(1); } to { transform: scaleX(0); } }
</style>
