<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    tone?: 'ok' | 'near' | 'over' | 'muted' | 'gold' | 'info'
    label: string
  }>(),
  {
    tone: 'muted',
  }
)

const cls = computed(() => `hc-pill hc-pill-${props.tone}`)
</script>

<template>
  <span :class="cls">{{ label }}</span>
</template>

<style scoped>
.hc-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 11.5px;
  font-weight: 800;
  padding: 4px 10px;
  border-radius: 8px;
  white-space: nowrap;
}

.hc-pill-ok {
  color: #14553f;
  background: rgba(27, 110, 82, 0.12);
}

.hc-pill-near {
  color: #8a6010;
  background: rgba(217, 166, 43, 0.18);
}

.hc-pill-over {
  color: #a82d1d;
  background: rgba(200, 65, 47, 0.14);
}

.hc-pill-gold {
  color: #6b4e18;
  background: rgba(201, 162, 90, 0.22);
}

.hc-pill-info {
  color: #1f4d6b;
  background: rgba(31, 77, 107, 0.12);
}

.hc-pill-muted {
  color: #5d6a63;
  background: rgba(13, 42, 33, 0.07);
}
</style>
