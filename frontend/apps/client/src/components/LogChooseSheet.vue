<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { formatNumber } from '@heidari/ui'

interface MealChoice {
  id: number
  name: string
}

const props = withDefaults(
  defineProps<{
    open: boolean
    meals: MealChoice[]
    selectedMealId?: number | null
    remainingKcal?: number
    day?: string
  }>(),
  {
    selectedMealId: null,
    remainingKcal: 0,
    day: '',
  }
)

const emit = defineEmits<{
  (e: 'close'): void
}>()

const router = useRouter()
const activeMealId = ref<number | null>(props.selectedMealId || props.meals[0]?.id || null)

watch(
  () => [props.selectedMealId, props.meals],
  () => {
    if (props.selectedMealId) activeMealId.value = props.selectedMealId
    else if (!activeMealId.value && props.meals.length) activeMealId.value = props.meals[0].id
  },
  { immediate: true }
)

function go(path: string, extra: Record<string, string> = {}) {
  const query: Record<string, string> = { ...extra }
  if (activeMealId.value) query.meal = String(activeMealId.value)
  if (props.day) query.day = props.day
  emit('close')
  router.push({ path, query })
}
</script>

<template>
  <div v-if="open" class="overlay-root" dir="rtl">
    <button type="button" class="scrim" aria-label="بستن" @click="emit('close')" />

    <section class="glass sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-title">
      <span aria-hidden="true" class="handle" />

      <div class="sheet-hdr">
        <div class="sheet-hdr-txt">
          <h2 id="sheet-title">ثبت وعده</h2>
          <span>می‌توانی چند غذا را با هم ثبت کنی.</span>
        </div>
        <button type="button" class="icon-btn" aria-label="بستن" @click="emit('close')">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <path d="M6 6l12 12M18 6 6 18" />
          </svg>
        </button>
      </div>

      <fieldset class="up meal-fs" style="animation-delay: 0.1s">
        <legend>برای کدام وعده؟</legend>
        <div class="chips">
          <button
            v-for="m in meals"
            :key="m.id"
            type="button"
            class="chip"
            :class="{ on: activeMealId === m.id }"
            :aria-pressed="activeMealId === m.id"
            @click="activeMealId = m.id"
          >
            {{ m.name }}
          </button>
        </div>
      </fieldset>

      <div class="opts">
        <button type="button" class="opt opt-ai up" style="animation-delay: 0.18s" data-testid="choose-photo" @click="go('/log/photo')">
          <span class="opt-ico ico-ai" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
              <circle cx="12" cy="13" r="3.5" />
            </svg>
            <span class="scan-bar" />
          </span>
          <span class="opt-body">
            <span class="opt-t">از غذا عکس می‌گیرم</span>
            <span class="opt-d">عکس بشقابت را بفرست؛ تشخیص می‌دهیم چیست و می‌گوییم چقدر از آن می‌توانی بخوری.</span>
          </span>
          <svg class="arrow-go" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </button>

        <button type="button" class="opt opt-man up" style="animation-delay: 0.26s" data-testid="choose-manual" @click="go('/log/manual')">
          <span class="opt-ico ico-man" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 20h4L19 9l-4-4L4 16z" />
              <path d="M13.5 6.5l4 4" />
            </svg>
          </span>
          <span class="opt-body">
            <span class="opt-t">می‌پرسم چقدر بخورم</span>
            <span class="opt-d">بنویس چه می‌خواهی بخوری؛ می‌گوییم چه چیزهایی دارد و چقدر از آن بخوری.</span>
          </span>
          <svg class="arrow-go" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </button>

        <button type="button" class="opt opt-man opt-ate up" style="animation-delay: 0.32s" data-testid="choose-eaten" @click="go('/log/manual', { mode: 'eaten' })">
          <span class="opt-ico ico-ate" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
              <path d="M8 6h12M8 12h12M8 18h12" />
              <path d="M3.5 6l1 1 2-2M3.5 12l1 1 2-2M3.5 18l1 1 2-2" />
            </svg>
          </span>
          <span class="opt-body">
            <span class="opt-t">خوردم؛ با مقدارش می‌نویسم</span>
            <span class="opt-d">مثلاً «۵ عدد خرما»؛ همان مقدار را حساب و ثبت می‌کنیم.</span>
          </span>
          <svg class="arrow-go" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 6l-6 6 6 6" />
          </svg>
        </button>
      </div>

      <p class="up remain-note" style="animation-delay: 0.4s">
        <b>{{ formatNumber(Math.max(0, remainingKcal)) }}</b> کالری تا سقف امروز جا داری
      </p>
    </section>
  </div>
</template>

<style scoped>
.overlay-root {
  position: fixed;
  inset: 0;
  z-index: 50;
  display: flex;
  justify-content: center;
  align-items: flex-end;
}
.scrim {
  position: absolute;
  inset: 0;
  border: 0;
  padding: 0;
  cursor: pointer;
  background: rgb(13 42 33 / 0.38);
  backdrop-filter: blur(3px);
  -webkit-backdrop-filter: blur(3px);
  animation: fade 0.3s ease both;
}
.glass {
  position: relative;
  background: linear-gradient(155deg, rgb(255 255 255 / 0.94), rgb(255 255 255 / 0.78));
  backdrop-filter: blur(28px) saturate(160%);
  -webkit-backdrop-filter: blur(28px) saturate(160%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 -20px 60px -20px rgb(13 42 33 / 0.35);
}
.sheet {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 420px;
  border-radius: 36px 36px 0 0;
  padding: 12px 20px calc(26px + env(safe-area-inset-bottom, 0px));
  display: flex;
  flex-direction: column;
  gap: 18px;
  animation: sheet 0.45s cubic-bezier(0.2, 0.9, 0.2, 1) both;
}
.handle {
  align-self: center;
  width: 40px;
  height: 5px;
  border-radius: 999px;
  background: rgb(13 42 33 / 0.15);
}
.sheet-hdr {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.sheet-hdr-txt {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.sheet-hdr-txt h2 {
  margin: 0;
  font-size: 22px;
  font-weight: 900;
}
.sheet-hdr-txt span {
  font-size: 12px;
  font-weight: 600;
  color: #5d6a63;
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  cursor: pointer;
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
}
.icon-btn:hover {
  background: #ffffff;
}
.meal-fs {
  border: 0;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.meal-fs legend {
  padding: 0;
  margin-bottom: 10px;
  font-size: 12px;
  font-weight: 700;
  color: #4f5d56;
}
.chips {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}
.chip {
  min-height: 44px;
  padding: 0 12px;
  border-radius: 14px;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.6);
  cursor: pointer;
  font: 700 13px/1 Vazirmatn, sans-serif;
  color: #4f5d56;
  transition: all 0.2s;
  flex: 1 1 0;
  min-width: 72px;
}
.chip.on {
  background: #0d2a21;
  color: #ffffff;
  border-color: #0d2a21;
}
.opts {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.opt {
  position: relative;
  overflow: hidden;
  width: 100%;
  border: 0;
  cursor: pointer;
  text-align: right;
  font-family: Vazirmatn, sans-serif;
  display: flex;
  align-items: flex-start;
  gap: 14px;
  border-radius: 26px;
  padding: 18px;
  transition: transform 0.2s;
}
.opt:hover {
  transform: translateY(-2px);
}
.opt-ai {
  color: #ffffff;
  background: linear-gradient(160deg, #1b6e52 0%, #0f4a37 60%, #0b3a2b 100%);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.2) inset, 0 20px 40px -18px rgb(15 74 55 / 0.8);
}
.opt-ai::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  width: 50%;
  left: -60%;
  background: linear-gradient(100deg, transparent, rgb(255 255 255 / 0.14), transparent);
  animation: shine 3.6s ease-in-out infinite 1s;
}
.opt-man {
  color: #0d2a21;
  background: rgb(255 255 255 / 0.78);
  border: 1px solid rgb(13 42 33 / 0.08);
}
.opt-ico {
  width: 48px;
  height: 48px;
  border-radius: 16px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  position: relative;
  overflow: hidden;
}
.ico-ai {
  background: rgb(255 255 255 / 0.14);
  border: 1px solid rgb(255 255 255 / 0.2);
}
.ico-ate {
  background: rgb(201 162 90 / 0.16);
  color: #8a6420;
}
.ico-man {
  background: rgb(27 110 82 / 0.08);
  color: #1b6e52;
}
.scan-bar {
  position: absolute;
  left: 8px;
  right: 8px;
  top: 50%;
  height: 1.5px;
  background: #e9cf93;
  box-shadow: 0 0 8px #e9cf93;
  animation: scan 2.2s ease-in-out infinite;
}
.opt-body {
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}
.opt-t {
  font-size: 17px;
  font-weight: 900;
}
.opt-d {
  font-size: 12px;
  line-height: 1.8;
  font-weight: 500;
}
.opt-ai .opt-d {
  color: rgb(255 255 255 / 0.82);
}
.opt-man .opt-d {
  color: #4f5d56;
}
.arrow-go {
  margin-inline-start: auto;
  align-self: center;
  opacity: 0.7;
  flex: 0 0 auto;
}
.remain-note {
  margin: 0;
  text-align: center;
  font-size: 12px;
  font-weight: 600;
  color: #5d6a63;
}
.remain-note b {
  color: #1b6e52;
  font-weight: 800;
}
.up {
  animation: up 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes shine { 0% { left: -60%; } 55%, 100% { left: 120%; } }
@keyframes sheet { from { transform: translateY(100%); } to { transform: none; } }
@keyframes fade { from { opacity: 0; } to { opacity: 1; } }
@keyframes up { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }
@keyframes scan { 0%, 100% { transform: translateY(-12px); } 50% { transform: translateY(12px); } }
</style>
