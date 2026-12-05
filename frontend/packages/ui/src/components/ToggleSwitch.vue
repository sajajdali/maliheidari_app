<script setup lang="ts">
const props = withDefaults(
  defineProps<{
    modelValue: boolean
    disabled?: boolean
    label?: string
  }>(),
  {
    disabled: false,
    label: '',
  }
)

const emit = defineEmits<{
  'update:modelValue': [value: boolean]
}>()

function toggle() {
  if (props.disabled) return
  emit('update:modelValue', !props.modelValue)
}
</script>

<template>
  <button
    type="button"
    role="switch"
    :aria-checked="modelValue"
    :aria-label="label || 'تغییر وضعیت'"
    :disabled="disabled"
    class="hc-switch"
    :class="{ on: modelValue }"
    @click="toggle"
  >
    <span class="hc-switch-knob" />
  </button>
</template>

<style scoped>
.hc-switch {
  width: 44px;
  height: 25px;
  border-radius: 999px;
  border: 0;
  padding: 3px;
  cursor: pointer;
  background: rgba(13, 42, 33, 0.2);
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
  transition: background 0.2s ease;
}

.hc-switch.on {
  background: #1b6e52;
  justify-content: flex-start;
}

.hc-switch:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.hc-switch-knob {
  width: 19px;
  height: 19px;
  border-radius: 50%;
  background: #ffffff;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
}
</style>
