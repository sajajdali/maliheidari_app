<script setup lang="ts">
defineProps<{
  title: string
  body: string
}>()

const emit = defineEmits<{
  (e: 'confirm'): void
  (e: 'cancel'): void
}>()
</script>

<template>
  <div class="modal-root" data-testid="past-day-confirm">
    <button type="button" class="scrim" aria-label="انصراف" @click="emit('cancel')" />
    <section role="alertdialog" aria-modal="true" class="confirm" aria-labelledby="past-day-title">
      <span aria-hidden="true" class="cf-ico">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 9v4M12 17h.01" />
          <path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
        </svg>
      </span>
      <h2 id="past-day-title">{{ title }}</h2>
      <p>{{ body }}</p>
      <div class="cf-acts">
        <button type="button" class="cf-ok" data-testid="past-day-confirm-ok" @click="emit('confirm')">
          تأیید ثبت برای این روز
        </button>
        <button type="button" class="cf-cancel" data-testid="past-day-confirm-cancel" @click="emit('cancel')">
          انصراف
        </button>
      </div>
    </section>
  </div>
</template>

<style scoped>
.modal-root {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
}
.scrim {
  position: absolute;
  inset: 0;
  border: 0;
  padding: 0;
  cursor: pointer;
  background: rgb(13 42 33 / 0.38);
  backdrop-filter: blur(3px);
}
.confirm {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 330px;
  border-radius: 28px;
  padding: 22px 18px 16px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  text-align: center;
  background: #ffffff;
  box-shadow: 0 40px 80px -30px rgb(0 0 0 / 0.5);
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
}
.cf-ico {
  width: 52px;
  height: 52px;
  border-radius: 18px;
  display: grid;
  place-items: center;
  color: #a67c1a;
  background: rgb(201 162 90 / 0.16);
}
.confirm h2 {
  margin: 0;
  font-size: 16px;
  font-weight: 900;
  line-height: 1.75;
}
.confirm p {
  margin: 0;
  font-size: 12.5px;
  line-height: 1.9;
  font-weight: 500;
  color: #4f5d56;
}
.cf-acts {
  display: flex;
  flex-direction: column;
  gap: 8px;
  width: 100%;
  margin-top: 4px;
}
.cf-ok {
  width: 100%;
  height: 48px;
  border: 0;
  border-radius: 15px;
  cursor: pointer;
  font: 800 13.5px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
}
.cf-cancel {
  width: 100%;
  height: 48px;
  border: 1px solid rgb(13 42 33 / 0.1);
  border-radius: 15px;
  cursor: pointer;
  font: 700 14px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
  background: #ffffff;
}
</style>
