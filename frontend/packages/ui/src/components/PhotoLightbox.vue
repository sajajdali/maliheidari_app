<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'

const props = defineProps<{
  src: string | null
  alt?: string
}>()

const emit = defineEmits<{ close: [] }>()

const scale = ref(1)
const imgEl = ref<HTMLImageElement | null>(null)

function close() {
  emit('close')
}

function onKey(ev: KeyboardEvent) {
  if (ev.key === 'Escape') close()
  if (ev.key === '+' || ev.key === '=') scale.value = Math.min(3, +(scale.value + 0.25).toFixed(2))
  if (ev.key === '-' || ev.key === '_') scale.value = Math.max(1, +(scale.value - 0.25).toFixed(2))
  if (ev.key === '0') scale.value = 1
}

function onWheel(ev: WheelEvent) {
  if (!props.src) return
  ev.preventDefault()
  const next = scale.value + (ev.deltaY < 0 ? 0.12 : -0.12)
  scale.value = Math.min(3, Math.max(1, +next.toFixed(2)))
}

watch(
  () => props.src,
  () => {
    scale.value = 1
  }
)

onMounted(() => window.addEventListener('keydown', onKey))
onUnmounted(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <div
      v-if="src"
      class="lb-root"
      role="dialog"
      aria-modal="true"
      aria-label="نمایش تصویر"
      @click.self="close"
    >
      <button type="button" class="lb-close" aria-label="بستن" @click="close">
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
          <path d="M6 6l12 12M18 6 6 18" />
        </svg>
      </button>
      <div class="lb-stage" @wheel.prevent="onWheel">
        <img
          ref="imgEl"
          :src="src"
          :alt="alt || 'تصویر چت'"
          class="lb-img"
          :style="{ transform: `scale(${scale})` }"
          @click.stop
        />
      </div>
      <div class="lb-hint" dir="rtl">
        بزرگ‌نمایی با اسکرول · Esc برای بستن
        <span v-if="scale > 1" dir="ltr"> · {{ Math.round(scale * 100) }}%</span>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.lb-root {
  position: fixed;
  inset: 0;
  z-index: 12000;
  display: grid;
  place-items: center;
  padding: 28px 20px 48px;
  background: rgb(8 22 18 / 0.78);
  backdrop-filter: blur(14px);
  animation: lbIn 0.22s ease-out both;
}
.lb-close {
  position: absolute;
  top: 18px;
  left: 18px;
  width: 44px;
  height: 44px;
  border: 0;
  border-radius: 14px;
  cursor: pointer;
  color: #f4f7f5;
  background: rgb(255 255 255 / 0.12);
  display: grid;
  place-items: center;
}
.lb-stage {
  max-width: min(920px, 94vw);
  max-height: min(78vh, 860px);
  overflow: hidden;
  border-radius: 18px;
  box-shadow: 0 30px 80px -28px rgb(0 0 0 / 0.55);
}
.lb-img {
  display: block;
  max-width: min(920px, 94vw);
  max-height: min(78vh, 860px);
  object-fit: contain;
  border-radius: 18px;
  transform-origin: center center;
  transition: transform 0.15s ease-out;
  background: #0d2a21;
}
.lb-hint {
  position: absolute;
  bottom: 16px;
  font: 700 12px/1 Vazirmatn, Tahoma, sans-serif;
  color: rgb(244 247 245 / 0.78);
  letter-spacing: 0.01em;
}
@keyframes lbIn {
  from { opacity: 0; }
  to { opacity: 1; }
}
</style>
