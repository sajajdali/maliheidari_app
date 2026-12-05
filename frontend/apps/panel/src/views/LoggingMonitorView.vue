<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { addDaysIso, formatJalaliShort, formatNumber, formatTimeFa, toFaDigits } from '@heidari/ui'
import { ClientAvatar } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const todayIso = new Date().toISOString().slice(0, 10)
const yesterdayIso = addDaysIso(todayIso, -1)

const dayOffset = ref<0 | 1>(0)
const filter = ref<'miss' | 'none' | 'ok' | 'all'>('miss')
const mealFilter = ref('all')
const smsTpl = ref('missed-meal-reminder')
const rows = ref<any[]>([])
const stats = ref({ all_logged: 0, has_missed: 0, has_due: 0, no_logs: 0 })
const selected = reactive<Record<number, boolean>>({})
const sentBanner = ref('')
const loading = ref(true)

const AV_COLORS = ['#1f8a5f', '#1b6e52', '#5e3f73', '#8a6a32', '#3d4f86', '#b0573f', '#c46d55', '#4f5d56', '#14553f']

const nowTime = computed(() => {
  const d = new Date()
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`
})

async function load() {
  loading.value = true
  try {
    const day = dayOffset.value === 0 ? todayIso : yesterdayIso
    const { data } = await panelApi.get('/logging/today', { params: { day } })
    rows.value = data.rows || []
    stats.value = data.kpis || data.stats || {
      all_logged: rows.value.filter((r: any) => r.missed_count === 0 && r.meals_logged > 0).length,
      has_missed: rows.value.filter((r: any) => r.missed_count > 0).length,
      has_due: rows.value.filter((r: any) => r.due_count > 0).length,
      no_logs: rows.value.filter((r: any) => r.meals_logged === 0).length,
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(dayOffset, () => {
  for (const k of Object.keys(selected)) delete selected[Number(k)]
  sentBanner.value = ''
  load()
})

const mealNames = computed(() => {
  const s = new Set<string>()
  for (const r of rows.value) for (const m of r.meals || []) s.add(m.name)
  return Array.from(s)
})

const filteredRows = computed(() => {
  return rows.value
    .filter((r) => {
      if (mealFilter.value === 'all') return true
      return (r.meals || []).some((m: any) => m.name === mealFilter.value && m.state === 'missed')
    })
    .filter((r) => {
      if (filter.value === 'miss') return r.missed_count > 0
      if (filter.value === 'none') return r.meals_logged === 0
      if (filter.value === 'ok') return r.missed_count === 0 && r.due_count === 0 && r.meals_logged > 0
      return true
    })
})

const selectedIds = computed(() => filteredRows.value.map((r) => r.client_id).filter((id) => selected[id]))
const allOn = computed(() => filteredRows.value.length > 0 && selectedIds.value.length === filteredRows.value.length)

function toggleAll() {
  const next = !allOn.value
  for (const r of filteredRows.value) {
    if (next) selected[r.client_id] = true
    else delete selected[r.client_id]
  }
}

function cellClass(state: string) {
  if (state === 'logged') return 'cell c-ok'
  if (state === 'missed') return 'cell c-miss'
  if (state === 'due') return 'cell c-due'
  return 'cell c-up'
}

function cellText(m: any) {
  if (m.state === 'logged') return `✓ ${formatNumber(m.logged_kcal)}`
  if (m.state === 'missed') return 'ثبت نشده'
  if (m.state === 'due') return 'الان'
  return m.window_start && m.window_end ? `${toFaDigits(m.window_start)}–${toFaDigits(m.window_end)}` : '…'
}

async function sendGroup(channel: 'app' | 'sms') {
  if (!selectedIds.value.length) return
  try {
    await panelApi.post('/broadcasts', {
      title: 'یادآوری ثبت وعده',
      body: 'سلام، یادآوری ثبت وعده‌های امروز در اپلیکیشن Heidari Diet.',
      audience: 'selected',
      client_ids: selectedIds.value,
      channel,
      sms_template: channel === 'sms' ? smsTpl.value : undefined,
    })
    const n = selectedIds.value.length
    sentBanner.value = `${channel === 'sms' ? 'پیامک' : 'پیغام داخل اپ'} برای ${toFaDigits(n)} مراجع فرستاده شد`
    for (const k of Object.keys(selected)) delete selected[Number(k)]
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="log-wrap">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان فعال</span>
        <h1>پایش ثبت وعده‌ها</h1>
      </div>
      <div class="top-r">
        <span class="sub">ساعت فعلی <b dir="ltr" style="color: #0d2a21">{{ nowTime }}</b></span>
        <div class="tabs" role="tablist" aria-label="روز">
          <button type="button" :class="{ on: dayOffset === 0 }" @click="dayOffset = 0">امروز · {{ formatJalaliShort(todayIso) }}</button>
          <button type="button" :class="{ on: dayOffset === 1 }" @click="dayOffset = 1">دیروز · {{ formatJalaliShort(yesterdayIso) }}</button>
        </div>
      </div>
    </header>

    <section class="kpis up">
      <div class="kpi"><i style="color: #14553f; background: rgb(31 138 95 / 0.12)">✓</i><div><b>{{ toFaDigits(stats.all_logged) }}</b><div class="sub">همهٔ وعده‌ها تا الان ثبت شده</div></div></div>
      <div class="kpi"><i style="color: #ffffff; background: #c8412f">!</i><div><b>{{ toFaDigits(stats.has_missed) }}</b><div class="sub">وعدهٔ موعدگذشته دارند</div></div></div>
      <div class="kpi"><i style="color: #7a5410; background: rgb(210 154 30 / 0.2)">◷</i><div><b>{{ toFaDigits(stats.has_due) }}</b><div class="sub">الان وقت وعده‌شان است</div></div></div>
      <div class="kpi"><i style="color: #4f5d56; background: rgb(13 42 33 / 0.07)">∅</i><div><b>{{ toFaDigits(stats.no_logs) }}</b><div class="sub">امروز هیچ ثبتی ندارند</div></div></div>
    </section>

    <section class="card up tbl-card">
      <div class="ctrl-row">
        <div class="tabs" role="tablist">
          <button type="button" :class="{ on: filter === 'miss' }" @click="filter = 'miss'">موعدگذشته دارند</button>
          <button type="button" :class="{ on: filter === 'none' }" @click="filter = 'none'">هیچ ثبتی ندارند</button>
          <button type="button" :class="{ on: filter === 'ok' }" @click="filter = 'ok'">کامل</button>
          <button type="button" :class="{ on: filter === 'all' }" @click="filter = 'all'">همه</button>
        </div>
        <label class="meal-lbl">
          وعدهٔ خاص
          <select v-model="mealFilter" class="sel">
            <option value="all">همهٔ وعده‌ها</option>
            <option v-for="m in mealNames" :key="m" :value="m">جاافتاده: {{ m }}</option>
          </select>
        </label>
        <div class="legend">
          <span class="lg"><span class="cell c-ok">✓</span>ثبت شده</span>
          <span class="lg"><span class="cell c-miss">!</span>موعد گذشته</span>
          <span class="lg"><span class="cell c-due">◷</span>الان وقتشه</span>
          <span class="lg"><span class="cell c-up">…</span>هنوز نرسیده</span>
        </div>
      </div>

      <div v-if="sentBanner" class="toast-inline" role="status">✓ {{ sentBanner }}</div>

      <div v-if="selectedIds.length" class="bulk" role="region">
        <span class="bulk-t">{{ toFaDigits(selectedIds.length) }} مراجع انتخاب شد</span>
        <div class="bulk-r">
          <label for="tpl" class="bulk-lbl">الگوی پیامک</label>
          <select id="tpl" v-model="smsTpl" class="sel">
            <option value="missed-meal-reminder">missed-meal-reminder</option>
            <option value="meal-time-now">meal-time-now</option>
          </select>
          <button type="button" class="btn gh" @click="sendGroup('app')">پیغام داخل اپ</button>
          <button type="button" class="btn gold" @click="sendGroup('sms')">ارسال پیامک</button>
        </div>
      </div>

      <div class="tbl-scroll">
        <table>
          <thead>
            <tr>
              <th><input type="checkbox" class="cb" :checked="allOn" @change="toggleAll" /></th>
              <th class="l">مراجع</th>
              <th class="l">وعده‌های برنامهٔ همین مراجع<small>هر مراجع وعده‌ها و ساعت‌های خودش را دارد</small></th>
              <th class="l">ثبت‌نشده</th>
              <th>کالری</th>
              <th class="l">آخرین پیام</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!filteredRows.length">
              <td colspan="6" class="empty-td">{{ loading ? 'در حال بارگذاری…' : 'مراجعی در این وضعیت نیست.' }}</td>
            </tr>
            <tr v-for="(r, idx) in filteredRows" :key="r.client_id" :class="{ 'sel-row': selected[r.client_id] }">
              <td><input type="checkbox" class="cb" :checked="!!selected[r.client_id]" @change="selected[r.client_id] = !selected[r.client_id]" /></td>
              <td class="l">
                <router-link :to="`/clients/${r.client_id}`" class="u-cell">
                  <ClientAvatar class="av" :name="r.full_name" :src="r.avatar_url" :size="32" :shape="8" />
                  <span class="u-txt">
                    <b>{{ r.full_name }}</b>
                    <span>{{ toFaDigits(r.meals_expected) }} وعده</span>
                  </span>
                </router-link>
              </td>
              <td class="l">
                <div class="ml">
                  <span v-for="m in r.meals || []" :key="m.program_meal_id" :class="cellClass(m.state)">
                    {{ m.name }} <small>{{ cellText(m) }}</small>
                  </span>
                </div>
              </td>
              <td class="l">
                <template v-if="(r.meals || []).some((m: any) => m.state === 'missed')">
                  <span v-for="m in (r.meals || []).filter((x: any) => x.state === 'missed')" :key="m.program_meal_id" class="mtag">{{ m.name }}</span>
                </template>
                <span v-else style="font-size: 11.5px; color: #8a968f">—</span>
              </td>
              <td :style="{ fontWeight: 800, color: r.kcal_consumed > r.daily_kcal ? '#a4321f' : '#0d2a21', whiteSpace: 'nowrap' }">
                {{ formatNumber(r.kcal_consumed) }} / {{ formatNumber(r.daily_kcal) }}
              </td>
              <td class="l" style="font-size: 11.5px; color: #5d6a63">
                {{ r.last_message_at ? `${formatJalaliShort(r.last_message_at)} · ${formatTimeFa(r.last_message_at)}` : '—' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<style scoped>
.log-wrap { display: flex; flex-direction: column; gap: 16px; }
.top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.top-r { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
.kpi { display: flex; align-items: center; gap: 12px; padding: 14px; border-radius: 12px; background: rgb(255 255 255 / 0.6); border: 1px solid rgb(13 42 33 / 0.06); }
.kpi b { font-size: 24px; font-weight: 900; }
.kpi i { width: 34px; height: 34px; border-radius: 8px; display: grid; place-items: center; font-style: normal; font-weight: 900; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.tbl-card { display: flex; flex-direction: column; gap: 12px; }
.ctrl-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 36px; padding: 0 14px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.meal-lbl { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; }
.sel { height: 38px; border-radius: 8px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 10px; font: 600 12.5px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.legend { display: flex; flex-wrap: wrap; gap: 12px; }
.lg { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; color: #34433c; }
.toast-inline { padding: 10px 14px; border-radius: 10px; font-size: 13px; font-weight: 800; color: #14553f; background: rgb(27 110 82 / 0.12); }
.bulk { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; border-radius: 12px; color: #ffffff; background: linear-gradient(160deg, #0f4a37, #0b3a2b); }
.bulk-t { font-size: 13px; font-weight: 800; }
.bulk-r { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.bulk-lbl { font-size: 12px; font-weight: 700; }
.bulk .sel { background: rgb(255 255 255 / 0.12); color: #ffffff; border-color: rgb(255 255 255 / 0.2); }
.bulk .sel option { color: #0d2a21; }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { font-size: 11.5px; font-weight: 800; color: #6a776f; text-align: center; padding: 10px 6px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
th small { display: block; font-size: 10px; font-weight: 600; color: #8a968f; }
td { padding: 9px 6px; border-bottom: 1px solid rgb(13 42 33 / 0.05); vertical-align: middle; text-align: center; }
td.l, th.l { text-align: right; }
tr.sel-row { background: rgb(27 110 82 / 0.06); }
.empty-td { text-align: center; padding: 28px; color: #6a776f; }
.u-cell { display: flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; }
.av { flex: 0 0 auto; }
.u-txt { display: flex; flex-direction: column; gap: 1px; }
.u-txt b { font-weight: 800; }
.u-txt span { font-size: 11px; color: #6a776f; }
.ml { display: flex; flex-wrap: wrap; gap: 4px; }
.cell { display: inline-flex; align-items: center; justify-content: center; gap: 4px; height: 30px; padding: 0 8px; border-radius: 7px; font-size: 11px; font-weight: 800; white-space: nowrap; }
.cell small { font-size: 10px; font-weight: 700; opacity: 0.75; }
.c-ok { color: #14553f; background: rgb(31 138 95 / 0.12); }
.c-miss { color: #ffffff; background: #c8412f; }
.c-due { color: #7a5410; background: rgb(210 154 30 / 0.18); box-shadow: inset 0 0 0 1px rgb(210 154 30 / 0.45); }
.c-up { color: #8a968f; background: rgb(13 42 33 / 0.04); }
.mtag { display: inline-block; font-size: 11px; font-weight: 800; color: #a4321f; background: rgb(200 65 47 / 0.08); padding: 3px 7px; border-radius: 5px; margin: 1px; }
.cb { width: 17px; height: 17px; accent-color: #1b6e52; cursor: pointer; }
.btn { min-height: 36px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font: 800 12.5px/1 Vazirmatn, sans-serif; }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.85); }
.btn.gold { color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
@media (max-width: 900px) {
  .top h1 { font-size: 20px; }
  .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .ctrl-row { flex-direction: column; align-items: stretch; }
  .tabs { width: 100%; overflow-x: auto; flex-wrap: nowrap; -webkit-overflow-scrolling: touch; }
  .tabs button { flex: 0 0 auto; min-height: 40px; }
  .sel { width: 100%; min-height: 44px; font-size: 16px; }
  .tbl-scroll {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    margin-inline: -6px;
    padding-inline: 6px;
  }
  table { min-width: 720px; }
  th { position: sticky; top: 0; background: rgb(255 255 255 / 0.94); z-index: 1; }
  td.l, th.l { position: sticky; right: 0; background: rgb(255 255 255 / 0.96); z-index: 2; }
  .bulk-r { width: 100%; }
  .bulk .btn { flex: 1; min-height: 44px; }
  .cell { min-height: 36px; }
}
</style>
