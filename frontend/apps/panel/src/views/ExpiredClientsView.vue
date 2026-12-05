<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, toFaDigits } from '@heidari/ui'
import { ClientAvatar } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const clients = ref<any[]>([])
const loading = ref(true)
const range = ref<'all' | 'yesterday' | 'today' | 'week' | 'month'>('all')
const smsTpl = ref('renew-reminder')
const selected = reactive<Record<number, boolean>>({})
const sentBanner = ref('')

const AV_COLORS = ['#1f8a5f', '#3d4f86', '#b0573f', '#5e3f73', '#4f5d56', '#14553f']

async function load() {
  loading.value = true
  try {
    const { data } = await panelApi.get('/programs/expired-clients')
    clients.value = data.clients || []
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(load)

const filtered = computed(() => {
  return clients.value.filter((c) => {
    const d = Number(c.days_since_end ?? 999)
    if (range.value === 'today') return d === 0
    if (range.value === 'yesterday') return d === 1
    if (range.value === 'week') return d <= 7
    if (range.value === 'month') return d <= 31
    return true
  })
})

const selectedIds = computed(() => filtered.value.map((c) => c.id).filter((id) => selected[id]))
const allOn = computed(() => filtered.value.length > 0 && selectedIds.value.length === filtered.value.length)

function toggleAll() {
  const next = !allOn.value
  for (const c of filtered.value) {
    if (next) selected[c.id] = true
    else delete selected[c.id]
  }
}

async function sendGroup(channel: 'app' | 'sms') {
  if (!selectedIds.value.length) return
  try {
    await panelApi.post('/broadcasts', {
      title: 'یادآوری تمدید برنامه',
      body: 'سلام، دورهٔ برنامه شما به پایان رسیده است. برای ادامهٔ مسیر و تمدید در اپلیکیشن اقدام کنید.',
      audience: 'selected',
      client_ids: selectedIds.value,
      channel,
      sms_template: channel === 'sms' ? smsTpl.value : undefined,
    })
    sentBanner.value = `${channel === 'sms' ? 'پیامک تمدید' : 'پیغام تمدید'} برای ${toFaDigits(selectedIds.value.length)} مراجع فرستاده شد`
    for (const k of Object.keys(selected)) delete selected[Number(k)]
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="exp-wrap">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان</span>
        <h1>تمام‌شده و تمدیدنشده</h1>
      </div>
      <span class="sub">کسانی که برنامه‌شان تمام شده و هنوز تمدید نکرده‌اند</span>
    </header>

    <section class="card up tbl-card">
      <div class="ctrl-row">
        <div class="tabs" role="tablist" aria-label="بازهٔ پایان">
          <button type="button" :class="{ on: range === 'all' }" @click="range = 'all'">همه</button>
          <button type="button" :class="{ on: range === 'yesterday' }" @click="range = 'yesterday'">دیروز تمام شده</button>
          <button type="button" :class="{ on: range === 'today' }" @click="range = 'today'">امروز</button>
          <button type="button" :class="{ on: range === 'week' }" @click="range = 'week'">یک هفتهٔ اخیر</button>
          <button type="button" :class="{ on: range === 'month' }" @click="range = 'month'">یک ماه اخیر</button>
        </div>
      </div>

      <div v-if="sentBanner" class="toast-inline" role="status">✓ {{ sentBanner }}</div>

      <div v-if="selectedIds.length" class="bulk" role="region">
        <span class="bulk-t">{{ toFaDigits(selectedIds.length) }} مراجع انتخاب شد</span>
        <div class="bulk-r">
          <label for="tpl" class="bulk-lbl">الگوی پیامک</label>
          <select id="tpl" v-model="smsTpl" class="sel">
            <option value="renew-reminder">renew-reminder</option>
            <option value="renew-discount">renew-discount</option>
            <option value="we-miss-you">we-miss-you</option>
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
              <th>مراجع</th>
              <th>آخرین بسته</th>
              <th>تاریخ پایان</th>
              <th>چند روز گذشته</th>
              <th>نتیجهٔ دوره</th>
              <th>پایبندی</th>
              <th>آخرین پیام تمدید</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(c, idx) in filtered" :key="c.id" :class="{ 'sel-row': selected[c.id] }">
              <td><input type="checkbox" class="cb" :checked="!!selected[c.id]" @change="selected[c.id] = !selected[c.id]" /></td>
              <td>
                <router-link :to="`/clients/${c.id}`" class="u-cell">
                  <ClientAvatar class="av" :name="c.full_name" :src="c.avatar_url" :size="32" :shape="8" />
                  <span class="u-txt">
                    <b>{{ c.full_name }}</b>
                    <span dir="ltr">{{ c.mobile }}</span>
                  </span>
                </router-link>
              </td>
              <td>{{ c.last_package_name || '—' }}</td>
              <td>{{ c.ends_on ? formatJalaliShort(c.ends_on) : '—' }}</td>
              <td>
                <span
                  class="pill"
                  :style="{
                    color: (c.days_since_end || 0) > 14 ? '#a4321f' : '#7a5a22',
                    background: (c.days_since_end || 0) > 14 ? 'rgb(200 65 47 / 0.1)' : 'rgb(201 162 90 / 0.2)',
                  }"
                >
                  {{ c.days_since_end === 0 ? 'امروز' : c.days_since_end != null ? `${toFaDigits(c.days_since_end)} روز پیش` : '—' }}
                </span>
              </td>
              <td style="font-weight: 800; color: #14553f" dir="ltr">
                {{ c.weight_change_kg != null ? `${c.weight_change_kg > 0 ? '+' : ''}${c.weight_change_kg} kg` : '—' }}
              </td>
              <td style="font-weight: 800">{{ c.compliance_pct ? `${toFaDigits(c.compliance_pct)}٪` : '—' }}</td>
              <td style="font-size: 12px; color: #5d6a63">
                {{ c.last_renewal_msg_at ? formatJalaliShort(c.last_renewal_msg_at) : '—' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="!loading && !filtered.length" class="empty-box">در این بازه کسی نیست.</div>
    </section>
  </div>
</template>

<style scoped>
.exp-wrap { display: flex; flex-direction: column; gap: 16px; }
.top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.tbl-card { display: flex; flex-direction: column; gap: 12px; }
.ctrl-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 36px; padding: 0 14px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.toast-inline { padding: 10px 14px; border-radius: 10px; font-size: 13px; font-weight: 800; color: #14553f; background: rgb(27 110 82 / 0.12); }
.bulk { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; border-radius: 12px; color: #ffffff; background: linear-gradient(160deg, #0f4a37, #0b3a2b); }
.bulk-t { font-size: 13px; font-weight: 800; }
.bulk-r { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.bulk-lbl { font-size: 12px; font-weight: 700; }
.sel { height: 38px; border-radius: 8px; border: 1px solid rgb(255 255 255 / 0.2); background: rgb(255 255 255 / 0.12); color: #ffffff; padding: 0 10px; font: 600 12.5px/1 Vazirmatn, sans-serif; outline: none; }
.sel option { color: #0d2a21; }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { font-size: 11.5px; font-weight: 800; color: #6a776f; text-align: right; padding: 10px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
td { padding: 10px; border-bottom: 1px solid rgb(13 42 33 / 0.05); vertical-align: middle; }
tr.sel-row { background: rgb(27 110 82 / 0.06); }
.u-cell { display: flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; }
.av { flex: 0 0 auto; }
.u-txt { display: flex; flex-direction: column; gap: 1px; }
.u-txt b { font-weight: 800; }
.u-txt span { font-size: 11px; color: #6a776f; text-align: right; }
.pill { display: inline-flex; align-items: center; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; white-space: nowrap; }
.cb { width: 17px; height: 17px; accent-color: #1b6e52; cursor: pointer; }
.btn { min-height: 36px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; font: 800 12.5px/1 Vazirmatn, sans-serif; }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.85); }
.btn.gold { color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.empty-box { padding: 30px; text-align: center; border-radius: 10px; border: 1.5px dashed rgb(13 42 33 / 0.15); font-size: 12.5px; font-weight: 700; color: #5d6a63; }
@media (max-width: 900px) {
  .top h1 { font-size: 20px; }
  .tabs { width: 100%; overflow-x: auto; flex-wrap: nowrap; -webkit-overflow-scrolling: touch; }
  .tabs button { flex: 0 0 auto; min-height: 40px; }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  table { min-width: 640px; }
  .btn { min-height: 44px; }
}
@media (max-width: 720px) {
  .tbl-scroll table { min-width: 0; width: 100%; }
  .tbl-scroll thead { display: none; }
  .tbl-scroll tbody, .tbl-scroll tr, .tbl-scroll td { display: block; width: 100%; }
  .tbl-scroll tr {
    margin-bottom: 10px;
    padding: 12px;
    border-radius: 12px;
    background: rgb(255 255 255 / 0.78);
    border: 1px solid rgb(13 42 33 / 0.07);
  }
  .tbl-scroll td {
    padding: 6px 0;
    border: 0;
    display: flex;
    justify-content: space-between;
    gap: 10px;
    align-items: center;
  }
  .tbl-scroll td:first-child { justify-content: flex-start; }
}
</style>
