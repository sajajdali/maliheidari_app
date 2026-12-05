<script setup lang="ts">
import { computed } from 'vue'
import { formatNumber } from '../utils/persian'

const props = withDefaults(
  defineProps<{
    consumed: number
    target: number
    status?: 'none' | 'partial' | 'ok' | 'near' | 'over' | string
  }>(),
  {
    status: 'ok',
  }
)

const ARC_LEN = 471.24 // semi-circle circumference for r=150

const ratio = computed(() => {
  if (props.target <= 0) return 0
  return Math.max(0, Math.min(1.15, props.consumed / props.target))
})

const clampedRatio = computed(() => Math.min(1, ratio.value))
const dashOffset = computed(() => ARC_LEN * (1 - clampedRatio.value))
const remaining = computed(() => props.target - props.consumed)
const isOver = computed(() => props.consumed > props.target || props.status === 'over')
const isNear = computed(() => !isOver.value && (props.status === 'near' || ratio.value >= 0.85))

const arcColor = computed(() => {
  if (isOver.value) return '#c8412f'
  if (isNear.value) return '#d9a62b'
  return '#1b6e52'
})

const needleAngle = computed(() => -90 + clampedRatio.value * 180)
</script>

<template>
  <div class="hc-gauge" :class="{ over: isOver, near: isNear }">
    <svg viewBox="0 0 340 190" class="hc-gauge-svg" aria-label="نمودار کالری روزانه">
      <defs>
        <linearGradient id="hcArcGrad" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" :stop-color="isOver ? '#d4513d' : isNear ? '#e5b842' : '#1b6e52'" />
          <stop offset="100%" :stop-color="isOver ? '#b8382a' : isNear ? '#b9861d' : '#0f4a37'" />
        </linearGradient>
      </defs>

      <!-- Track -->
      <path
        d="M 20 170 A 150 150 0 0 1 320 170"
        fill="none"
        stroke="rgba(13, 42, 33, 0.08)"
        stroke-width="18"
        stroke-linecap="round"
      />

      <!-- Progress arc -->
      <path
        d="M 20 170 A 150 150 0 0 1 320 170"
        fill="none"
        stroke="url(#hcArcGrad)"
        stroke-width="18"
        stroke-linecap="round"
        :stroke-dasharray="ARC_LEN"
        :stroke-dashoffset="dashOffset"
        class="hc-gauge-arc"
      />

      <!-- Needle indicator -->
      <g :transform="`translate(170, 170) rotate(${needleAngle})`" class="hc-gauge-needle">
        <line x1="0" y1="0" x2="0" y2="-118" :stroke="arcColor" stroke-width="2.5" stroke-linecap="round" opacity="0.32" />
        <circle cx="0" cy="-150" r="6" :fill="arcColor" stroke="#ffffff" stroke-width="2.5" />
      </g>
    </svg>

    <div class="hc-gauge-center">
      <span class="hc-gauge-lbl">{{ isOver ? 'مازاد کالری' : 'مانده تا سقف' }}</span>
      <strong class="hc-gauge-val" :style="{ color: isOver ? '#c8412f' : '#0d2a21' }">
        {{ formatNumber(Math.abs(remaining)) }}
      </strong>
      <span class="hc-gauge-sub">
        {{ formatNumber(consumed) }} از {{ formatNumber(target) }} کالری
      </span>
    </div>
  </div>
</template>

<style scoped>
.hc-gauge {
  position: relative;
  width: 100%;
  max-width: 310px;
  margin: 0 auto;
  padding-top: 4px;
}

.hc-gauge-svg {
  width: 100%;
  height: auto;
  display: block;
}

.hc-gauge-arc {
  transition: stroke-dashoffset 0.75s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.hc-gauge-needle {
  transition: transform 0.75s cubic-bezier(0.2, 0.8, 0.2, 1);
}

.hc-gauge-center {
  position: absolute;
  inset: auto 0 10px 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  text-align: center;
}

.hc-gauge-lbl {
  font-size: 11px;
  font-weight: 700;
  color: #5d6a63;
}

.hc-gauge-val {
  font-size: 36px;
  font-weight: 900;
  line-height: 1.08;
}

.hc-gauge-sub {
  font-size: 11.5px;
  font-weight: 600;
  color: #4f5d56;
}
</style>
