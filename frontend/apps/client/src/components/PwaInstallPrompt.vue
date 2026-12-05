<script setup lang="ts">
import { ref } from 'vue'
import { usePwaInstallOffer } from '../utils/pwaInstall'

const { shouldOffer, canNativeInstall, isIos, promptNativeInstall, markPwaDismissed } = usePwaInstallOffer()
const iosSheetOpen = ref(false)
const installing = ref(false)

async function onInstallClick() {
  if (canNativeInstall.value) {
    installing.value = true
    try {
      await promptNativeInstall()
    } finally {
      installing.value = false
    }
    return
  }
  if (isIos.value) {
    iosSheetOpen.value = true
  }
}

function dismissCard() {
  markPwaDismissed()
  iosSheetOpen.value = false
}

function closeIosSheet() {
  // Closing the sheet without finishing counts as dismiss so we never nag again.
  markPwaDismissed()
  iosSheetOpen.value = false
}

function dismissIosOnly() {
  markPwaDismissed()
  iosSheetOpen.value = false
}
</script>

<template>
  <section v-if="shouldOffer" class="install-card" data-testid="pwa-install-card" aria-labelledby="pwa-install-title">
    <div class="install-icon" aria-hidden="true">
      <img src="/icons/pwa-192.png?v=7" width="44" height="44" alt="" />
    </div>
    <div class="install-body">
      <h2 id="pwa-install-title">نصب اپلیکیشن</h2>
      <p>Heidari Diet را روی گوشی نصب کن تا مثل یک اپ واقعی باز شود.</p>
      <div class="install-acts">
        <button type="button" class="install-btn" data-testid="pwa-install-cta" :disabled="installing" @click="onInstallClick">
          {{ installing ? 'در حال نصب…' : canNativeInstall ? 'نصب روی گوشی' : 'راهنمای نصب' }}
        </button>
        <button type="button" class="dismiss-btn" data-testid="pwa-install-dismiss" @click="dismissCard">
          فعلاً نه
        </button>
      </div>
    </div>
  </section>

  <div v-if="iosSheetOpen" class="modal-root" data-testid="pwa-ios-sheet" dir="rtl">
    <button type="button" class="scrim" aria-label="بستن" @click="closeIosSheet" />
    <section class="sheet" role="dialog" aria-modal="true" aria-labelledby="ios-install-title">
      <span aria-hidden="true" class="handle" />
      <div class="sheet-hdr">
        <div>
          <h2 id="ios-install-title">افزودن به صفحهٔ اصلی</h2>
          <p class="sheet-sub">در Safari این مراحل را یک‌بار انجام بده:</p>
        </div>
        <button type="button" class="icon-btn" aria-label="بستن" @click="closeIosSheet">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <path d="M6 6l12 12M18 6 6 18" />
          </svg>
        </button>
      </div>
      <ol class="steps">
        <li>
          روی دکمهٔ
          <span class="share" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 3v12" /><path d="M8 7l4-4 4 4" /><path d="M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5" />
            </svg>
          </span>
          <b>Share</b>
          در پایین Safari بزن.
        </li>
        <li>گزینهٔ <b>Add to Home Screen</b> / <b>افزودن به صفحهٔ اصلی</b> را انتخاب کن.</li>
        <li>روی <b>Add</b> / <b>افزودن</b> تأیید کن.</li>
      </ol>
      <button type="button" class="sheet-done" data-testid="pwa-ios-done" @click="dismissIosOnly">
        متوجه شدم
      </button>
    </section>
  </div>
</template>

<style scoped>
.install-card {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 14px;
  border-radius: 22px;
  background: linear-gradient(155deg, #0f4a37, #0b3a2b);
  color: #ffffff;
  box-shadow: 0 18px 34px -20px rgb(15 74 55 / 0.85);
}
.install-icon {
  flex: 0 0 auto;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  overflow: hidden;
  box-shadow: 0 0 0 2px rgb(255 255 255 / 0.2);
}
.install-icon img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.install-body {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.install-body h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 900;
}
.install-body p {
  margin: 0;
  font-size: 12px;
  line-height: 1.7;
  font-weight: 600;
  color: rgb(255 255 255 / 0.78);
}
.install-acts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 4px;
}
.install-btn {
  min-height: 36px;
  padding: 0 14px;
  border-radius: 11px;
  border: 0;
  cursor: pointer;
  font: 800 12px/1 Vazirmatn, sans-serif;
  color: #2a1f0c;
  background: linear-gradient(180deg, #f3dfaa, #c9a25a);
}
.install-btn:disabled {
  opacity: 0.7;
  cursor: wait;
}
.dismiss-btn {
  min-height: 36px;
  padding: 0 12px;
  border-radius: 11px;
  border: 1px solid rgb(255 255 255 / 0.28);
  cursor: pointer;
  font: 700 12px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: transparent;
}
.modal-root {
  position: fixed;
  inset: 0;
  z-index: 70;
  display: flex;
  align-items: flex-end;
  justify-content: center;
}
.scrim {
  position: absolute;
  inset: 0;
  border: 0;
  padding: 0;
  cursor: pointer;
  background: rgb(13 42 33 / 0.4);
  backdrop-filter: blur(3px);
}
.sheet {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 420px;
  border-radius: 28px 28px 0 0;
  padding: 10px 18px calc(22px + env(safe-area-inset-bottom, 0px));
  display: flex;
  flex-direction: column;
  gap: 12px;
  background: #fbfaf7;
  box-shadow: 0 -24px 48px -28px rgb(0 0 0 / 0.45);
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  animation: sheetUp 0.35s cubic-bezier(0.2, 0.9, 0.2, 1) both;
}
@keyframes sheetUp {
  from { transform: translateY(24px); opacity: 0.6; }
  to { transform: translateY(0); opacity: 1; }
}
.handle {
  align-self: center;
  width: 42px;
  height: 5px;
  border-radius: 999px;
  background: rgb(13 42 33 / 0.14);
}
.sheet-hdr {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}
.sheet-hdr h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 900;
}
.sheet-sub {
  margin: 4px 0 0;
  font-size: 12.5px;
  font-weight: 600;
  color: #5d6a63;
  line-height: 1.7;
}
.icon-btn {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: #ffffff;
  color: #0d2a21;
  cursor: pointer;
}
.steps {
  margin: 0;
  padding: 0 18px 0 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-size: 13.5px;
  line-height: 1.8;
  font-weight: 600;
  color: #34433c;
}
.steps b {
  font-weight: 900;
  color: #0d2a21;
}
.share {
  display: inline-flex;
  vertical-align: middle;
  margin: 0 2px;
  color: #1b6e52;
}
.sheet-done {
  height: 48px;
  border: 0;
  border-radius: 15px;
  cursor: pointer;
  font: 800 14px/1 Vazirmatn, sans-serif;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 12px 24px -10px rgb(15 74 55 / 0.7);
}
</style>
