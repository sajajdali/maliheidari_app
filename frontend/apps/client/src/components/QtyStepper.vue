<script setup lang="ts">
/**
 * Amount control: − / + for small nudges, and the number itself is a field the client can tap and type
 * (e.g. "3" cucumbers straight away). Persian/Arabic digits and "/" or "٫" decimals are accepted.
 */
import { nextTick, ref } from 'vue'
import { toEnDigits, toFaDigits } from '@heidari/ui'

const props = withDefaults(defineProps<{ modelValue: number; label?: string; min?: number; max?: number; step?: number }>(), {
  label: 'مقدار',
  min: 0.5,
  max: 99,
  step: 0.5,
})
const emit = defineEmits<{ (e: 'update:modelValue', v: number): void }>()

const editing = ref(false)
const draft = ref('')

function clamp(n: number) {
  return Math.min(props.max, Math.max(props.min, Math.round(n * 4) / 4))
}
function nudge(d: number) {
  emit('update:modelValue', clamp(Number(props.modelValue || 0) + d))
}
function parse(v: string): number | null {
  const s = toEnDigits(v).replace(/[٫،,/]/g, '.').replace(/[^\d.]/g, '')
  if (!s || s === '.') return null
  const n = Number(s)
  return Number.isFinite(n) && n > 0 ? n : null
}
function onFocus(ev: FocusEvent) {
  const el = ev.target as HTMLInputElement
  editing.value = true
  draft.value = String(props.modelValue)
  // select the whole number so typing replaces it (tap «5», type 3 → 3)
  el.value = draft.value
  el.select()
  nextTick(() => el.select())
}
function onInput(ev: Event) {
  draft.value = (ev.target as HTMLInputElement).value
  const n = parse(draft.value)
  if (n !== null) emit('update:modelValue', clamp(n))
}
function onBlur() {
  editing.value = false
  const n = parse(draft.value)
  emit('update:modelValue', clamp(n ?? props.modelValue))
}
</script>

<template>
  <div class="qs" :aria-label="`تغییر ${label}`">
    <button type="button" aria-label="بیشتر" @click="nudge(step)">
      <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
    </button>
    <input
      class="qs-in"
      type="text"
      inputmode="decimal"
      enterkeyhint="done"
      :aria-label="label"
      :value="editing ? draft : toFaDigits(modelValue)"
      data-testid="qty-input"
      @focus="onFocus"
      @input="onInput"
      @blur="onBlur"
      @keydown.enter.prevent="($event.target as HTMLInputElement).blur()"
    />
    <button type="button" aria-label="کمتر" @click="nudge(-step)">
      <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M5 12h14" /></svg>
    </button>
  </div>
</template>

<style scoped>
.qs { display: flex; align-items: center; gap: 3px; background: #fff; border-radius: 13px; padding: 3px; box-shadow: 0 0 0 1px rgb(13 42 33 / 0.08); }
.qs button { width: 32px; height: 32px; border: 0; border-radius: 10px; background: rgb(13 42 33 / 0.05); cursor: pointer; display: grid; place-items: center; color: #0d2a21; flex: 0 0 auto; }
.qs-in {
  width: 46px; height: 32px; border: 1px dashed rgb(27 110 82 / 0.35); border-radius: 9px; background: rgb(27 110 82 / 0.05);
  text-align: center; font: 900 15px/1 Vazirmatn, sans-serif; color: #0d2a21; padding: 0; outline: none;
  font-size: 16px; /* ≥16px keeps iOS from zooming in */
}
.qs-in:focus { border-style: solid; border-color: #1b6e52; background: #fff; box-shadow: 0 0 0 3px rgb(27 110 82 / 0.15); }
</style>
