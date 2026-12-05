<script setup lang="ts">
import type { LogDayGate } from '../utils/programDay'

defineProps<{
  gate: LogDayGate
}>()

const emit = defineEmits<{
  (e: 'go-today'): void
}>()
</script>

<template>
  <div class="gate" data-testid="log-day-gate" role="status">
    <p class="gate-title">{{ gate.title }}</p>
    <p v-if="gate.body" class="gate-body">{{ gate.body }}</p>
    <button
      v-if="gate.showGoToday"
      type="button"
      class="gate-cta"
      data-testid="log-go-today"
      @click="emit('go-today')"
    >
      برو به امروز
    </button>
  </div>
</template>

<style scoped>
.gate {
  border-radius: 18px;
  border: 1.5px dashed rgb(27 110 82 / 0.28);
  background: rgb(27 110 82 / 0.05);
  padding: 18px 16px;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 8px;
  text-align: center;
}
.gate-title {
  margin: 0;
  font-size: 13.5px;
  font-weight: 800;
  color: #0d2a21;
  line-height: 1.7;
}
.gate-body {
  margin: 0;
  font-size: 12.5px;
  font-weight: 600;
  color: #5d6a63;
  line-height: 1.8;
}
.gate-cta {
  margin-top: 6px;
  align-self: center;
  min-height: 44px;
  padding: 0 18px;
  border: 0;
  border-radius: 14px;
  cursor: pointer;
  font: 800 13px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 10px 20px -10px rgb(15 74 55 / 0.65);
}
</style>
