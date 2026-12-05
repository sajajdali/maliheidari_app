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
  <div class="hc-toasts" aria-live="polite" dir="rtl">
    <div v-for="t in items" :key="t.id" class="hc-toast" :class="`t-${t.tone}`">
      <span class="hc-toast-msg">{{ t.message }}</span>
      <button type="button" class="hc-toast-x" aria-label="بستن" @click="emit('dismiss', t.id)">✕</button>
    </div>
  </div>
</template>

<style scoped>
.hc-toasts {
  position: fixed;
  top: auto;
  bottom: calc(24px + env(safe-area-inset-bottom, 0px));
  left: 50%;
  transform: translateX(-50%);
  z-index: 120;
  width: min(400px, calc(100vw - 24px));
  display: flex;
  flex-direction: column;
  gap: 8px;
  pointer-events: none;
}

.hc-toast {
  pointer-events: auto;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 14px;
  font-size: 13px;
  font-weight: 700;
  color: #ffffff;
  background: #0d2a21;
  box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.45);
  animation: hc-up 0.25s ease both;
}

.hc-toast.t-ok {
  background: linear-gradient(135deg, #1b6e52, #0f4a37);
}

.hc-toast.t-error {
  background: linear-gradient(135deg, #d4513d, #b8382a);
}

.hc-toast.t-warn {
  background: linear-gradient(135deg, #c7921e, #9c6e0e);
}

.hc-toast-x {
  border: 0;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
  width: 26px;
  height: 26px;
  border-radius: 8px;
  cursor: pointer;
}
</style>
