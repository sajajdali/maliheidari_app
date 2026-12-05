<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = withDefaults(
  defineProps<{
    name?: string | null
    src?: string | null
    size?: number
    /** 'circle' or a corner radius in px */
    shape?: 'circle' | number
    ring?: boolean
  }>(),
  { name: '', src: null, size: 36, shape: 'circle', ring: false }
)

const PALETTE = ['#1f8a5f', '#1b6e52', '#5e3f73', '#8a6a32', '#3d4f86', '#b0573f', '#c46d55', '#4f5d56', '#14553f']

const failed = ref(false)
watch(
  () => props.src,
  () => {
    failed.value = false
  }
)

const initial = computed(() => {
  const n = String(props.name || '').replace(/^(دکتر|آقای|خانم)\s+/, '').trim()
  return n ? n.charAt(0) : 'ک'
})
const bg = computed(() => {
  let h = 0
  for (const ch of String(props.name || '')) h = (h * 31 + ch.charCodeAt(0)) >>> 0
  return PALETTE[h % PALETTE.length]
})
const radius = computed(() => (props.shape === 'circle' ? '50%' : `${props.shape}px`))
const showImg = computed(() => !!props.src && !failed.value)
</script>

<template>
  <span
    class="hc-av"
    :class="{ ring }"
    :style="{ width: size + 'px', height: size + 'px', borderRadius: radius, background: showImg ? '#e9e5dc' : bg, fontSize: Math.round(size * 0.42) + 'px' }"
    aria-hidden="true"
  >
    <img v-if="showImg" :src="src!" alt="" loading="lazy" decoding="async" @error="failed = true" />
    <template v-else>{{ initial }}</template>
  </span>
</template>

<style scoped>
.hc-av {
  position: relative;
  display: inline-grid;
  place-items: center;
  flex: 0 0 auto;
  overflow: hidden;
  color: #ffffff;
  font-family: Vazirmatn, sans-serif;
  font-weight: 800;
  line-height: 1;
  user-select: none;
}
.hc-av img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.hc-av.ring {
  box-shadow: 0 0 0 2px #ffffff, 0 0 0 4px #c9a25a;
}
</style>
