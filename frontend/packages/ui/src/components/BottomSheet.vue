<script setup lang="ts">
defineProps<{
  open: boolean
  title?: string
}>()

const emit = defineEmits<{
  close: []
}>()
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="hc-sheet-root" dir="rtl">
      <button type="button" class="hc-sheet-scrim" aria-label="بستن" @click="emit('close')" />
      <div class="hc-sheet-panel" role="dialog" :aria-label="title || 'جزئیات'">
        <div class="hc-sheet-handle" />
        <div v-if="title" class="hc-sheet-header">
          <h3 class="hc-sheet-title">{{ title }}</h3>
          <button type="button" class="hc-sheet-close" aria-label="بستن" @click="emit('close')">✕</button>
        </div>
        <div class="hc-sheet-body">
          <slot />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.hc-sheet-root {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: flex;
  align-items: flex-end;
  justify-content: center;
}

.hc-sheet-scrim {
  position: fixed;
  inset: 0;
  border: 0;
  background: rgba(13, 42, 33, 0.42);
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
  cursor: pointer;
  animation: hc-fade 0.25s ease both;
}

.hc-sheet-panel {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 460px;
  max-height: 85dvh;
  overflow-y: auto;
  border-radius: 30px 30px 0 0;
  padding: 12px 20px calc(24px + env(safe-area-inset-bottom, 0px));
  background: linear-gradient(165deg, rgba(255, 255, 255, 0.98), rgba(255, 255, 255, 0.92));
  backdrop-filter: blur(28px);
  box-shadow: 0 -24px 60px -20px rgba(13, 42, 33, 0.45);
  animation: hc-sheet-up 0.35s cubic-bezier(0.2, 0.9, 0.2, 1) both;
}

.hc-sheet-handle {
  width: 42px;
  height: 4px;
  border-radius: 999px;
  background: rgba(13, 42, 33, 0.16);
  margin: 0 auto 12px;
}

.hc-sheet-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.hc-sheet-title {
  margin: 0;
  font-size: 16px;
  font-weight: 900;
  color: #0d2a21;
}

.hc-sheet-close {
  width: 32px;
  height: 32px;
  border-radius: 10px;
  border: 0;
  cursor: pointer;
  background: rgba(13, 42, 33, 0.06);
  color: #4f5d56;
  font-weight: 800;
}

.hc-sheet-body {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
</style>
