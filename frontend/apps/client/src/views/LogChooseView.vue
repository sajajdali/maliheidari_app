<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { clientApi } from '../api'
import LogChooseSheet from '../components/LogChooseSheet.vue'
import LogDayGatePanel from '../components/LogDayGatePanel.vue'
import { evaluateLogDay } from '../utils/programDay'
import { goAppBack } from '../utils/navigation'

const route = useRoute()
const router = useRouter()

const meals = ref<Array<{ id: number; name: string }>>([])
const remainingKcal = ref(0)
const selectedMealId = ref<number | null>(route.query.meal ? Number(route.query.meal) : null)
const day = ref(String(route.query.day || ''))
const today = ref('')
const startsOn = ref<string | null>(null)
const endsOn = ref<string | null>(null)
const ready = ref(false)

const gate = computed(() =>
  evaluateLogDay({
    day: day.value || today.value,
    today: today.value || day.value,
    startsOn: startsOn.value,
    endsOn: endsOn.value,
  }),
)

onMounted(async () => {
  try {
    const { data } = await clientApi.get('/home/today', { params: day.value ? { day: day.value } : {} })
    day.value = data.day || day.value
    today.value = data.today || data.day || ''
    startsOn.value = data.program?.starts_on || null
    endsOn.value = data.program?.ends_on || null
    meals.value = (data.meals || []).map((m: any) => ({ id: m.id, name: m.name }))
    remainingKcal.value = Math.max(0, Number(data.summary?.kcal_remaining ?? 0))
    if (!selectedMealId.value) {
      const due = (data.meals || []).find((m: any) => m.state === 'due' || m.state === 'missed')
      selectedMealId.value = due?.id || meals.value[0]?.id || null
    }
  } catch {
    meals.value = [
      { id: 1, name: 'صبحانه' },
      { id: 2, name: 'ناهار' },
      { id: 3, name: 'میان‌وعده' },
      { id: 4, name: 'شام' },
    ]
  } finally {
    ready.value = true
  }
})

function goToday() {
  goAppBack(router, '/home')
}

function closeChoose() {
  goAppBack(router, '/home')
}
</script>

<template>
  <div class="choose-page">
    <LogChooseSheet
      v-if="ready && gate.canLog"
      :open="true"
      :meals="meals"
      :selected-meal-id="selectedMealId"
      :remaining-kcal="remainingKcal"
      :day="day"
      @close="closeChoose"
    />
    <div v-else-if="ready" class="gate-wrap" dir="rtl">
      <LogDayGatePanel :gate="gate" @go-today="goToday" />
      <button type="button" class="back" @click="closeChoose">بازگشت</button>
    </div>
  </div>
</template>

<style scoped>
.choose-page {
  min-height: 100dvh;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
}
.gate-wrap {
  min-height: 100dvh;
  max-width: 420px;
  margin: 0 auto;
  padding: 48px 20px 32px;
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 14px;
  font-family: Vazirmatn, Tahoma, sans-serif;
}
.back {
  align-self: center;
  min-height: 44px;
  padding: 0 18px;
  border-radius: 14px;
  border: 1px solid rgb(13 42 33 / 0.12);
  background: rgb(255 255 255 / 0.8);
  cursor: pointer;
  font: 700 13px/1 Vazirmatn, sans-serif;
  color: #0d2a21;
}
</style>
