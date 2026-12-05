<script setup lang="ts">
withDefaults(
  defineProps<{
    open: boolean
    title: string
    message: string
    confirmText?: string
    cancelText?: string
    danger?: boolean
    loading?: boolean
  }>(),
  {
    confirmText: 'تایید',
    cancelText: 'انصراف',
    danger: true,
    loading: false,
  }
)

const emit = defineEmits<{
  confirm: []
  cancel: []
}>()
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="hc-modal-root" dir="rtl">
      <button type="button" class="hc-modal-scrim" aria-label="انصراف" @click="emit('cancel')" />
      <div class="hc-modal-card" role="alertdialog" :aria-label="title">
        <div class="hc-modal-ico" :class="{ danger }">
          {{ danger ? '!' : '✓' }}
        </div>
        <h3 class="hc-modal-title">{{ title }}</h3>
        <p class="hc-modal-msg">{{ message }}</p>
        <div class="hc-modal-actions">
          <button
            type="button"
            class="hc-m-btn"
            :class="danger ? 'danger' : 'pri'"
            :disabled="loading"
            @click="emit('confirm')"
          >
            {{ loading ? 'در حال انجام...' : confirmText }}
          </button>
          <button type="button" class="hc-m-btn cancel" :disabled="loading" @click="emit('cancel')">
            {{ cancelText }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.hc-modal-root {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: grid;
  place-items: center;
  padding: 20px;
}

.hc-modal-scrim {
  position: fixed;
  inset: 0;
  border: 0;
  background: rgba(13, 42, 33, 0.45);
  backdrop-filter: blur(4px);
  cursor: pointer;
}

.hc-modal-card {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 360px;
  border-radius: 26px;
  padding: 22px 20px 18px;
  text-align: center;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  background: linear-gradient(160deg, rgba(255, 255, 255, 0.98), rgba(255, 255, 255, 0.93));
  box-shadow: 0 36px 72px -28px rgba(0, 0, 0, 0.48);
  animation: hc-pop 0.3s cubic-bezier(0.2, 0.9, 0.3, 1.15) both;
}

.hc-modal-ico {
  width: 46px;
  height: 46px;
  border-radius: 15px;
  display: grid;
  place-items: center;
  font-size: 20px;
  font-weight: 900;
  color: #ffffff;
  background: #1b6e52;
}

.hc-modal-ico.danger {
  background: #c8412f;
}

.hc-modal-title {
  margin: 0;
  font-size: 16px;
  font-weight: 900;
  color: #0d2a21;
}

.hc-modal-msg {
  margin: 0;
  font-size: 13px;
  line-height: 1.75;
  color: #4f5d56;
}

.hc-modal-actions {
  width: 100%;
  display: flex;
  gap: 10px;
  margin-top: 8px;
}

.hc-m-btn {
  flex: 1 1 0;
  height: 46px;
  border-radius: 14px;
  border: 0;
  cursor: pointer;
  font-size: 13.5px;
  font-weight: 800;
}

.hc-m-btn.danger {
  color: #ffffff;
  background: linear-gradient(180deg, #d4513d, #b8382a);
}

.hc-m-btn.pri {
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
}

.hc-m-btn.cancel {
  color: #0d2a21;
  background: #ffffff;
  border: 1px solid rgba(13, 42, 33, 0.12);
}
</style>
