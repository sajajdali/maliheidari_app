<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, formatNumber, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const rules = ref<any[]>([])
const kpis = ref({ sent_today: 0, sms_month: 0, post_reminder_pct: 64 })
const q = ref('')
const stFilter = ref<'all' | 'on' | 'off'>('all')
const chFilter = ref<'all' | 'app' | 'sms'>('all')
const grpFilter = ref('all')
const delTarget = ref<any>(null)

const COND_META: Record<string, [string, string, string, string]> = {
  miss_meal: ['ثبت وعده', 'M12 9v4M12 17h.01M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z', 'rgb(210 154 30 / 0.16)', '#7a5410'],
  no_log: ['ثبت وعده', 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2', 'rgb(200 65 47 / 0.1)', '#a4321f'],
  no_log_streak: ['ثبت وعده', 'M4 5h16v15H4zM4 10h16M9 3v4M15 3v4', 'rgb(200 65 47 / 0.1)', '#a4321f'],
  all_meals: ['تشویق', 'M20 6 9 17l-5-5', 'rgb(27 110 82 / 0.12)', '#14553f'],
  start_day: ['روزهای دوره', 'M13 3 4 14h7l-1 7 9-11h-7z', 'rgb(27 110 82 / 0.12)', '#14553f'],
  end_before: ['تمدید', 'M3 7l9-4 9 4-9 4zM3 7v10l9 4 9-4V7', 'rgb(201 162 90 / 0.2)', '#7a5a22'],
  after_end: ['تمدید', 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5', 'rgb(201 162 90 / 0.2)', '#7a5a22'],
  over_cap: ['کالری', 'M12 19V5M5 12l7-7 7 7', 'rgb(200 65 47 / 0.1)', '#a4321f'],
}
const GRPS = ['ثبت وعده', 'تشویق', 'روزهای دوره', 'تمدید', 'کالری']

async function load() {
  try {
    const { data } = await panelApi.get('/auto-rules')
    rules.value = data.rules || []
    if (data.kpis) kpis.value = { ...kpis.value, ...data.kpis }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)

function metaFor(trigger: string) {
  return COND_META[trigger] || COND_META.miss_meal
}

const activeText = computed(() => `${toFaDigits(rules.value.filter((r) => r.is_active).length)} از ${toFaDigits(rules.value.length)}`)

const filtered = computed(() => {
  return rules.value.filter((r) => {
    const title = String(r.title || r.name || '')
    if (q.value.trim() && !title.includes(q.value.trim())) return false
    if (stFilter.value === 'on' && !r.is_active) return false
    if (stFilter.value === 'off' && r.is_active) return false
    if (chFilter.value === 'app' && !r.channel_app) return false
    if (chFilter.value === 'sms' && !r.channel_sms) return false
    if (grpFilter.value !== 'all' && metaFor(r.condition_type)[0] !== grpFilter.value) return false
    return true
  })
})

const grouped = computed(() => {
  return GRPS.map((g) => ({
    t: g,
    rows: filtered.value.filter((r) => metaFor(r.condition_type)[0] === g),
  })).filter((g) => g.rows.length > 0)
})

async function toggleRule(r: any) {
  try {
    const next = !r.is_active
    await panelApi.patch(`/auto-rules/${r.id}`, { is_active: next })
    r.is_active = next
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function confirmDelete() {
  if (!delTarget.value) return
  try {
    await panelApi.delete(`/auto-rules/${delTarget.value.id}`)
    rules.value = rules.value.filter((x) => x.id !== delTarget.value.id)
    delTarget.value = null
    toast.ok('قانون حذف شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="ar-wrap">
    <div class="hdr-bar">
      <div>
        <span class="crumb">ارتباط</span>
        <h1 class="h1">پیام‌های خودکار</h1>
        <span class="sub">فهرست قانون‌ها. برای ساختن یا ویرایش، وارد صفحهٔ قانون شو.</span>
      </div>
      <router-link to="/auto-rules/new" class="btn pri" data-testid="new-auto-rule">+ قانون جدید</router-link>
    </div>

    <div class="kpi-row up">
      <div class="card kpi-c"><span class="sub">قانون‌های فعال</span><b>{{ activeText }}</b></div>
      <div class="card kpi-c"><span class="sub">ارسال امروز</span><b>{{ formatNumber(kpis.sent_today) }}</b></div>
      <div class="card kpi-c"><span class="sub">پیامک این ماه</span><b>{{ formatNumber(kpis.sms_month) }}</b></div>
      <div class="card kpi-c"><span class="sub">ثبت وعده بعد از یادآوری</span><b style="color: #14553f">{{ toFaDigits((kpis as any).recovery_pct ?? kpis.post_reminder_pct) }}٪</b></div>
    </div>

    <section class="card up tbl-card" aria-label="قانون‌ها">
      <div class="filters">
        <input v-model="q" class="inp search-in" placeholder="جستجوی نام قانون…" />
        <div class="tabs" role="tablist">
          <button type="button" :class="{ on: stFilter === 'all' }" @click="stFilter = 'all'">همه</button>
          <button type="button" :class="{ on: stFilter === 'on' }" @click="stFilter = 'on'">فعال</button>
          <button type="button" :class="{ on: stFilter === 'off' }" @click="stFilter = 'off'">غیرفعال</button>
        </div>
        <select v-model="chFilter" class="sel" aria-label="کانال">
          <option value="all">همهٔ کانال‌ها</option>
          <option value="app">داخل اپ</option>
          <option value="sms">پیامک</option>
        </select>
        <select v-model="grpFilter" class="sel" aria-label="گروه">
          <option value="all">همهٔ گروه‌ها</option>
          <option v-for="g in GRPS" :key="g" :value="g">{{ g }}</option>
        </select>
        <span class="sub" style="margin-right: auto">{{ toFaDigits(filtered.length) }} قانون</span>
      </div>

      <div class="tbl-scroll">
        <table>
          <thead>
            <tr>
              <th>قانون</th>
              <th>شرط و زمان</th>
              <th>کانال</th>
              <th>ارسال ۷ روز</th>
              <th>آخرین اجرا</th>
              <th>فعال</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <template v-for="g in grouped" :key="g.t">
              <tr class="grp-h"><td colspan="7">{{ g.t }} · {{ toFaDigits(g.rows.length) }} قانون</td></tr>
              <tr v-for="r in g.rows" :key="r.id" :class="{ off: !r.is_active }">
                <td>
                  <router-link :to="`/auto-rules/${r.id}`" class="r-link">
                    <span class="ic" :style="{ background: metaFor(r.condition_type)[2], color: metaFor(r.condition_type)[3] }">
                      <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path :d="metaFor(r.condition_type)[1]" /></svg>
                    </span>
                    <b>{{ r.title || r.name }}</b>
                  </router-link>
                </td>
                <td style="font-size: 12px; color: #34433c">{{ r.condition_params?.send_time || 'بلافاصله' }}</td>
                <td>
                  <span class="ch-pills">
                    <span v-if="r.channel_app" class="pill green">داخل اپ</span>
                    <span v-if="r.channel_sms" class="pill gold">پیامک{{ r.sms_template?.provider_name ? ` · ${r.sms_template.provider_name}` : '' }}</span>
                  </span>
                </td>
                <td style="font-weight: 800">{{ formatNumber(r.runs_7d || 0) }}</td>
                <td class="sub" style="font-size: 11.5px">{{ r.last_run_at ? formatJalaliShort(r.last_run_at) : '—' }}</td>
                <td>
                  <button type="button" class="toggle" @click="toggleRule(r)">
                    <span class="sw" :class="{ on: r.is_active }" />
                  </button>
                </td>
                <td style="white-space: nowrap">
                  <router-link :to="`/auto-rules/${r.id}`" class="btn gh sm">ویرایش</router-link>
                  <button type="button" class="btn red sm" style="margin-right: 4px" @click="delTarget = r">حذف</button>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <span v-if="!filtered.length" class="sub" style="text-align: center; padding: 20px">قانونی با این فیلتر نیست</span>
    </section>

    <div v-if="delTarget" class="modal-bg" @click.self="delTarget = null">
      <div class="card modal-box">
        <b>«{{ delTarget.title || delTarget.name }}» حذف شود؟</b>
        <span class="sub">دیگر پیامی با این قانون ارسال نمی‌شود. برای توقف موقت، فقط غیرفعالش کن.</span>
        <div class="modal-acts">
          <button type="button" class="btn red" style="flex: 1" @click="confirmDelete">بله، حذف کن</button>
          <button type="button" class="btn gh" style="flex: 1" @click="delTarget = null">انصراف</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ar-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.kpi-c { padding: 14px; }
.kpi-c b { display: block; font-size: 22px; font-weight: 900; }
.tbl-card { display: flex; flex-direction: column; gap: 12px; padding: 14px; }
.filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.inp, .sel { height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.search-in { max-width: 260px; flex: 1; }
.tabs { display: inline-flex; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 34px; padding: 0 13px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { text-align: right; font-size: 11.5px; font-weight: 800; color: #6a776f; padding: 10px 12px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
td { padding: 12px; border-bottom: 1px solid rgb(13 42 33 / 0.06); vertical-align: middle; }
tr.off td { opacity: 0.55; }
tr.off td:last-child, tr.off td:nth-last-child(2) { opacity: 1; }
.grp-h td { background: rgb(13 42 33 / 0.035); font-size: 11.5px; font-weight: 900; color: #4f5d56; padding: 8px 12px; }
.r-link { display: flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; }
.r-link b { font-size: 13px; }
.ic { width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center; flex: 0 0 auto; }
.ch-pills { display: flex; gap: 4px; flex-wrap: wrap; }
.pill { display: inline-flex; align-items: center; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; white-space: nowrap; }
.pill.green { background: rgb(27 110 82 / 0.1); color: #14553f; }
.pill.gold { background: rgb(201 162 90 / 0.2); color: #7a5a22; }
.toggle { display: inline-flex; align-items: center; cursor: pointer; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.sm { min-height: 32px; padding: 0 10px; font-size: 11.5px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.red { color: #a4321f; background: rgb(200 65 47 / 0.08); border: 1px solid rgb(200 65 47 / 0.25); }
.modal-bg { position: fixed; inset: 0; z-index: 40; background: rgb(8 30 23 / 0.35); backdrop-filter: blur(4px); display: grid; place-items: center; padding: 20px; }
.modal-box { width: 380px; max-width: 100%; background: #ffffff; display: flex; flex-direction: column; gap: 12px; }
.modal-acts { display: flex; gap: 8px; }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .ctrl-row { flex-direction: column; align-items: stretch; }
  .tabs { width: 100%; overflow-x: auto; flex-wrap: nowrap; }
  .tabs button { flex: 0 0 auto; min-height: 40px; }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  table { min-width: 680px; }
  .btn { min-height: 44px; }
  .modal-box { width: 100%; }
}
</style>
