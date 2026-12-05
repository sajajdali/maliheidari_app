<script setup lang="ts">
import { computed } from 'vue'
import { formatNumber } from '../utils/persian'

const props = defineProps<{
  carbs: number
  carbsTarget: number
  protein: number
  proteinTarget: number
  fat: number
  fatTarget: number
  fiber: number
  fiberTarget: number
}>()

const items = computed(() => [
  { key: 'protein', label: 'پروتئین', val: props.protein, target: props.proteinTarget, color: '#1b6e52' },
  { key: 'carbs', label: 'کربوهیدرات', val: props.carbs, target: props.carbsTarget, color: '#c9a25a' },
  { key: 'fat', label: 'چربی', val: props.fat, target: props.fatTarget, color: '#d97f36' },
  { key: 'fiber', label: 'فیبر', val: props.fiber, target: props.fiberTarget, color: '#4c8c64' },
])

function pct(val: number, target: number): string {
  if (target <= 0) return '0%'
  return `${Math.min(100, Math.round((val / target) * 100))}%`
}
</script>

<template>
  <div class="hc-macros">
    <div v-for="m in items" :key="m.key" class="hc-macro" :style="{ '--c': m.color }">
      <span class="hc-m-name">{{ m.label }}</span>
      <span class="hc-m-val">
        {{ formatNumber(Math.round(m.val)) }}
        <span class="hc-m-unit">گرم</span>
      </span>
      <span class="hc-m-of">از {{ formatNumber(Math.round(m.target)) }}</span>
      <span class="hc-m-track">
        <span class="hc-m-fill" :style="{ width: pct(m.val, m.target) }"></span>
      </span>
    </div>
  </div>
</template>

<style scoped>
.hc-macros {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  padding-top: 10px;
  border-top: 1px solid rgba(13, 42, 33, 0.06);
}

.hc-macro {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  padding: 0 4px;
  position: relative;
}

.hc-macro + .hc-macro::before {
  content: '';
  position: absolute;
  right: 0;
  top: 12%;
  bottom: 12%;
  width: 1px;
  background: linear-gradient(180deg, transparent, rgba(13, 42, 33, 0.1), transparent);
}

.hc-m-name {
  font-size: 10px;
  font-weight: 700;
  color: #4f5d56;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.hc-m-name::before {
  content: '';
  width: 6px;
  height: 6px;
  border-radius: 2px;
  background: var(--c);
}

.hc-m-val {
  font-size: 15px;
  font-weight: 900;
  color: #0d2a21;
  display: inline-flex;
  align-items: baseline;
  gap: 2px;
}

.hc-m-unit {
  font-size: 9px;
  font-weight: 600;
  color: #5d6a63;
}

.hc-m-of {
  font-size: 9.5px;
  color: #5d6a63;
}

.hc-m-track {
  margin-top: 4px;
  width: 72%;
  height: 4px;
  border-radius: 999px;
  background: rgba(13, 42, 33, 0.08);
  overflow: hidden;
}

.hc-m-fill {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--c);
  transition: width 0.55s ease;
}
</style>
