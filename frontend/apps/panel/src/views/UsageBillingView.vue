<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import * as echarts from 'echarts'
import { extractErrorMessage } from '@heidari/api'
import { ClientAvatar, StatusPill, formatJalaliShort, formatNumber, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const loading = ref(true)
const period = ref<'all' | 'month' | '30d' | '7d' | 'today'>('all')
const search = ref('')
const data = ref<any>(null)

const chartRef = ref<HTMLElement | null>(null)
let spendChart: echarts.ECharts | null = null

const periods = [
  { id: 'all', label: 'همه زمان‌ها' },
  { id: 'month', label: 'ماه جاری' },
  { id: '30d', label: '۳۰ روز اخیر' },
  { id: '7d', label: '۷ روز اخیر' },
  { id: 'today', label: 'امروز' },
] as const

function formatUsd(val: number | string | null | undefined, digits = 6): string {
  const num = Number(val ?? 0)
  if (!Number.isFinite(num)) return '$0.000000'
  return `$${num.toFixed(digits)}`
}

function kindLabel(kind: string): string {
  if (kind === 'food_photo') return 'تحلیل عکس غذا'
  if (kind === 'food_text') return 'تحلیل متن غذا'
  if (kind === 'inbody') return 'استخراج InBody'
  return kind
}

const ai = computed(() => data.value?.ai ?? null)
const sms = computed(() => data.value?.sms ?? null)

async function load() {
  loading.value = true
  try {
    const res = await panelApi.get('/usage/overview', {
      params: {
        period: period.value,
        q: search.value.trim() || undefined,
      },
    })
    data.value = res.data
    requestAnimationFrame(renderChart)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

function renderChart() {
  if (!chartRef.value || !ai.value?.daily_14d) return
  spendChart?.dispose()
  spendChart = echarts.init(chartRef.value)
  const rows = ai.value.daily_14d
  spendChart.setOption({
    tooltip: {
      trigger: 'axis',
      formatter: (params: any) => {
        const p = Array.isArray(params) ? params[0] : params
        const row = rows[p.dataIndex]
        return `${p.name}<br/>هزینه: <b>$${Number(row.cost_usd).toFixed(6)}</b><br/>درخواست‌ها: ${row.requests}`
      },
    },
    grid: { top: 20, left: 60, right: 18, bottom: 30 },
    xAxis: {
      type: 'category',
      data: rows.map((d: any) => formatJalaliShort(d.day)),
      axisLabel: { fontFamily: 'Vazirmatn', fontSize: 10.5 },
    },
    yAxis: {
      type: 'value',
      axisLabel: {
        fontFamily: 'JetBrains Mono, monospace',
        fontSize: 10.5,
        formatter: (v: number) => `$${v.toFixed(4)}`,
      },
    },
    series: [
      {
        name: 'هزینه روزانه OpenAI (USD)',
        type: 'bar',
        data: rows.map((d: any) => Number(d.cost_usd)),
        itemStyle: { color: '#0f4a37', borderRadius: [5, 5, 0, 0] },
      },
    ],
  })
}

watch(period, () => {
  load()
})

onMounted(load)
onUnmounted(() => {
  spendChart?.dispose()
})
</script>

<template>
  <div class="page" data-testid="panel-usage-billing">
    <div class="hc-topbar">
      <div>
        <h1>گزارش مصرف OpenAI (USD) و پیامک SHSMS</h1>
        <p class="sub">پایش دقیق هزینه دلاری هوش مصنوعی به تفکیک هر مراجع و کل کلینیک + گزارش ارسال پیامک SHSMS</p>
      </div>
      <div class="top-acts">
        <router-link to="/settings" class="hc-pbtn">تنظیمات OpenAI و SHSMS</router-link>
        <button type="button" class="hc-pbtn pri" @click="load">بروزرسانی</button>
      </div>
    </div>

    <div class="toolbar hc-card">
      <div class="period-pills">
        <button
          v-for="p in periods"
          :key="p.id"
          type="button"
          class="hc-pbtn"
          :class="{ pri: period === p.id }"
          @click="period = p.id"
        >
          {{ p.label }}
        </button>
      </div>
      <form class="search-form" @submit.prevent="load">
        <input
          v-model="search"
          class="hc-pinput"
          placeholder="جستجوی مراجع (نام، کد یا موبایل)..."
        />
        <button type="submit" class="hc-pbtn">جستجو</button>
      </form>
    </div>

    <div v-if="loading && !data" class="hc-card">در حال بارگذاری گزارش مصرف...</div>

    <template v-else-if="ai && sms">
      <!-- Top KPI cards -->
      <section class="kpi-grid">
        <div class="hc-card kpi accent">
          <span>کل هزینه OpenAI (همه زمان‌ها)</span>
          <strong class="mono" dir="ltr" data-testid="ai-total-usd">{{ formatUsd(ai.totals.total_cost_usd) }}</strong>
          <small>
            ماه جاری: <b class="mono" dir="ltr">{{ formatUsd(ai.totals.month_cost_usd) }}</b> · امروز:
            <b class="mono" dir="ltr">{{ formatUsd(ai.totals.today_cost_usd) }}</b>
          </small>
        </div>

        <div class="hc-card kpi">
          <span>هزینه دوره انتخاب‌شده (USD)</span>
          <strong class="mono" dir="ltr" data-testid="ai-period-usd">{{ formatUsd(ai.totals.period_cost_usd) }}</strong>
          <small>
            میانگین هر درخواست: <b class="mono" dir="ltr">{{ formatUsd(ai.totals.avg_cost_per_request_usd) }}</b>
          </small>
        </div>

        <div class="hc-card kpi">
          <span>درخواست‌ها و توکن‌های OpenAI</span>
          <strong>{{ formatNumber(ai.totals.total_requests) }} درخواست</strong>
          <small>
            ورودی {{ formatNumber(ai.totals.total_tokens_in) }} · خروجی {{ formatNumber(ai.totals.total_tokens_out) }} توکن
          </small>
        </div>

        <div class="hc-card kpi">
          <span>پیامک‌های ارسالی SHSMS</span>
          <strong data-testid="sms-total-sent">{{ formatNumber(sms.totals.total_sent) }} پیامک</strong>
          <small>
            {{ formatNumber(sms.totals.total_segments) }} بخش · ناموفق: {{ formatNumber(sms.totals.total_failed) }} · سندباکس: {{ formatNumber(sms.totals.total_sandbox) }}
          </small>
        </div>

        <div class="hc-card kpi gold">
          <span>برآورد هزینه پیامک SHSMS</span>
          <strong>{{ formatNumber(sms.totals.total_cost_toman) }} تومان</strong>
          <small>
            ماه جاری: {{ formatNumber(sms.totals.month_sent) }} پیامک ({{ formatNumber(sms.totals.month_cost_toman) }} تومان)
          </small>
        </div>
      </section>

      <!-- 14-day USD spend chart + model/kind breakdowns -->
      <section class="split-grid">
        <div class="hc-card">
          <h3>روند هزینه روزانه OpenAI در ۱۴ روز اخیر (USD)</h3>
          <div ref="chartRef" class="chart-box" />
        </div>

        <div class="hc-card breakdown-col">
          <div>
            <h3>تفکیک بر اساس مدل OpenAI</h3>
            <div v-if="!ai.by_model?.length" class="empty">درخواستی ثبت نشده است.</div>
            <div v-for="m in ai.by_model" :key="m.model" class="mini-row">
              <div>
                <strong class="mono" dir="ltr">{{ m.model }}</strong>
                <small>{{ formatNumber(m.requests) }} درخواست · {{ formatNumber(m.tokens_in + m.tokens_out) }} توکن</small>
              </div>
              <span class="usd-chip mono" dir="ltr">{{ formatUsd(m.cost_usd) }}</span>
            </div>
          </div>

          <hr class="sep" />

          <div>
            <h3>تفکیک بر اساس نوع تحلیل</h3>
            <div v-if="!ai.by_kind?.length" class="empty">درخواستی ثبت نشده است.</div>
            <div v-for="k in ai.by_kind" :key="k.kind" class="mini-row">
              <div>
                <strong>{{ kindLabel(k.kind) }}</strong>
                <small>{{ formatNumber(k.requests) }} درخواست</small>
              </div>
              <span class="usd-chip mono" dir="ltr">{{ formatUsd(k.cost_usd) }}</span>
            </div>
          </div>
        </div>
      </section>

      <!-- Per-Client OpenAI USD Spend Table -->
      <section class="hc-card">
        <div class="sec-hd">
          <div>
            <h3>هزینه دقیق OpenAI به تفکیک هر مراجع (Per-User USD Spend)</h3>
            <p class="sub">مرتب‌شده از بیشترین مصرف دلاری به کمترین</p>
          </div>
          <span class="usd-chip mono" dir="ltr">مجموع: {{ formatUsd(ai.totals.period_cost_usd) }}</span>
        </div>

        <div v-if="!ai.by_client?.length" class="empty">هنوز هیچ مصرف هوش مصنوعی ثبت نشده است.</div>
        <div v-else class="table-wrap">
          <table class="hc-table" data-testid="ai-per-client-table">
            <thead>
              <tr>
                <th>مراجع</th>
                <th>کد / موبایل</th>
                <th>عکس غذا</th>
                <th>متن غذا</th>
                <th>InBody</th>
                <th>کل درخواست</th>
                <th>توکن (ورودی / خروجی)</th>
                <th>هزینه دقیق (USD)</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in ai.by_client" :key="row.client_id ?? 'global'">
                <td>
                  <router-link v-if="row.client_id" :to="`/clients/${row.client_id}`" class="r-link u-cell">
                    <ClientAvatar :name="row.full_name" :src="row.avatar_url" :size="28" :shape="8" />
                    <span>{{ row.full_name }}</span>
                  </router-link>
                  <span v-else class="u-cell">
                    <ClientAvatar :name="row.full_name" :src="row.avatar_url" :size="28" :shape="8" />
                    <span>{{ row.full_name }}</span>
                  </span>
                </td>
                <td>
                  <span class="mono" dir="ltr">{{ row.code }}</span>
                  <small class="block-sm">{{ toFaDigits(row.mobile) }}</small>
                </td>
                <td>{{ formatNumber(row.food_photo_count) }}</td>
                <td>{{ formatNumber(row.food_text_count) }}</td>
                <td>{{ formatNumber(row.inbody_count) }}</td>
                <td><strong>{{ formatNumber(row.requests) }}</strong></td>
                <td>
                  <span>{{ formatNumber(row.tokens_in) }}</span> /
                  <span>{{ formatNumber(row.tokens_out) }}</span>
                </td>
                <td>
                  <strong class="usd-val mono" dir="ltr">{{ formatUsd(row.cost_usd) }}</strong>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Per-Client SHSMS Usage Table -->
      <section class="hc-card">
        <div class="sec-hd">
          <div>
            <h3>مصرف پیامک SHSMS به تفکیک هر مراجع</h3>
            <p class="sub">تعداد پیامک ارسال‌شده، تعداد بخش (Segment فارسی UCS-2) و برآورد هزینه</p>
          </div>
          <span class="toman-chip">{{ formatNumber(sms.totals.total_cost_toman) }} تومان</span>
        </div>

        <div v-if="!sms.by_client?.length" class="empty">هنوز پیامکی ثبت نشده است.</div>
        <div v-else class="table-wrap">
          <table class="hc-table" data-testid="sms-per-client-table">
            <thead>
              <tr>
                <th>مراجع</th>
                <th>موبایل</th>
                <th>ارسال موفق</th>
                <th>ناموفق</th>
                <th>تعداد بخش</th>
                <th>برآورد هزینه (تومان)</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in sms.by_client" :key="row.client_id ?? row.mobile">
                <td>
                  <router-link v-if="row.client_id" :to="`/clients/${row.client_id}`" class="r-link u-cell">
                    <ClientAvatar :name="row.full_name" :src="row.avatar_url" :size="28" :shape="8" />
                    <span>{{ row.full_name }}</span>
                  </router-link>
                  <span v-else class="u-cell">
                    <ClientAvatar :name="row.full_name" :src="row.avatar_url" :size="28" :shape="8" />
                    <span>{{ row.full_name }}</span>
                  </span>
                </td>
                <td>{{ toFaDigits(row.mobile) }}</td>
                <td><strong>{{ formatNumber(row.sent_count) }}</strong></td>
                <td>{{ formatNumber(row.failed_count) }}</td>
                <td>{{ formatNumber(row.segments) }}</td>
                <td><strong>{{ formatNumber(row.cost_toman) }}</strong></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Recent Audit Logs (AI + SHSMS) -->
      <section class="logs-grid">
        <div class="hc-card">
          <h3>آخرین درخواست‌های OpenAI</h3>
          <div v-if="!ai.recent_requests?.length" class="empty">موردی ثبت نشده است.</div>
          <div v-else class="table-wrap">
            <table class="hc-table sm">
              <thead>
                <tr>
                  <th>مراجع</th>
                  <th>نوع</th>
                  <th>مدل</th>
                  <th>توکن</th>
                  <th>هزینه (USD)</th>
                  <th>وضعیت</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in ai.recent_requests" :key="r.id">
                  <td>{{ r.client_name }}</td>
                  <td>{{ kindLabel(r.kind) }}</td>
                  <td class="mono" dir="ltr">{{ r.model }}</td>
                  <td>{{ formatNumber(r.tokens_in + r.tokens_out) }}</td>
                  <td class="mono usd-val" dir="ltr">{{ formatUsd(r.cost_usd) }}</td>
                  <td>
                    <StatusPill
                      :label="r.status === 'ok' ? (r.is_simulated ? 'آزمایشی' : 'موفق') : 'خطا'"
                      :tone="r.status === 'ok' ? (r.is_simulated ? 'near' : 'ok') : 'over'"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="hc-card">
          <h3>آخرین پیامک‌های SHSMS</h3>
          <div v-if="!sms.recent_logs?.length" class="empty">موردی ثبت نشده است.</div>
          <div v-else class="table-wrap">
            <table class="hc-table sm">
              <thead>
                <tr>
                  <th>گیرنده</th>
                  <th>الگوی SHSMS</th>
                  <th>بخش</th>
                  <th>وضعیت</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="l in sms.recent_logs" :key="l.id">
                  <td>
                    <div>{{ l.client_name }}</div>
                    <small class="block-sm">{{ toFaDigits(l.mobile) }}</small>
                  </td>
                  <td class="mono" dir="ltr">{{ l.template_name }}</td>
                  <td>{{ formatNumber(l.segments) }}</td>
                  <td>
                    <StatusPill
                      :label="l.status === 'sent' ? (l.is_sandbox ? 'سندباکس' : 'ارسال‌شده') : l.status === 'held' ? 'در صف بازه' : 'ناموفق'"
                      :tone="l.status === 'sent' ? (l.is_sandbox ? 'near' : 'ok') : l.status === 'held' ? 'muted' : 'over'"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>

<style scoped>
.page { display: flex; flex-direction: column; gap: 14px; }
.sub { margin: 4px 0 0; font-size: 12.5px; color: #5d6a63; }
.top-acts { display: flex; gap: 8px; }
.toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; }
.period-pills { display: flex; gap: 6px; flex-wrap: wrap; }
.search-form { display: flex; gap: 6px; min-width: 260px; }
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
.kpi { display: flex; flex-direction: column; gap: 5px; }
.kpi span { font-size: 12px; font-weight: 700; color: #5d6a63; }
.kpi strong { font-size: 22px; font-weight: 900; color: #0f4a37; }
.kpi.accent { background: linear-gradient(135deg, #0f4a37, #165e46); color: #ffffff; }
.kpi.accent span, .kpi.accent small { color: rgba(255, 255, 255, 0.82); }
.kpi.accent strong { color: #f6e7c1; }
.kpi.gold strong { color: #9c7216; }
.kpi small { font-size: 11px; color: #5d6a63; }
.split-grid { display: grid; grid-template-columns: 1.6fr 1fr; gap: 14px; }
.logs-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
@media (max-width: 1040px) { .split-grid, .logs-grid { grid-template-columns: 1fr; } }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .kpi-grid { grid-template-columns: 1fr 1fr; }
  .search-form { min-width: 0; width: 100%; }
  .search-form .inp { flex: 1; font-size: 16px; height: 44px; }
  .period-pills { width: 100%; overflow-x: auto; flex-wrap: nowrap; }
  .table-wrap { -webkit-overflow-scrolling: touch; }
  .hc-table { min-width: 560px; }
  .chart-box { height: 220px; }
  .btn { min-height: 44px; }
}
@media (max-width: 430px) {
  .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .kpi .v { font-size: 20px; }
}
h3 { margin: 0 0 10px; font-size: 14.5px; font-weight: 800; color: #0f4a37; }
.chart-box { height: 250px; width: 100%; }
.breakdown-col { display: flex; flex-direction: column; gap: 10px; }
.sep { border: 0; border-top: 1px solid rgba(15, 74, 55, 0.1); margin: 4px 0; }
.mini-row { display: flex; justify-content: space-between; align-items: center; padding: 7px 0; border-bottom: 1px solid rgba(15, 74, 55, 0.08); }
.mini-row:last-child { border-bottom: 0; }
.mini-row small { display: block; font-size: 11px; color: #5d6a63; }
.sec-hd { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 10px; }
.usd-chip { padding: 4px 10px; border-radius: 999px; background: rgba(15, 74, 55, 0.1); color: #0f4a37; font-size: 12px; font-weight: 800; }
.toman-chip { padding: 4px 10px; border-radius: 999px; background: rgba(201, 162, 90, 0.18); color: #8c6512; font-size: 12px; font-weight: 800; }
.usd-val { color: #0f4a37; font-weight: 800; }
.mono { font-family: 'JetBrains Mono', monospace; }
.table-wrap { overflow-x: auto; }
.r-link { font-weight: 800; color: #0f4a37; text-decoration: none; }
.r-link:hover { text-decoration: underline; }
.u-cell { display: inline-flex; align-items: center; gap: 8px; }
.block-sm { display: block; font-size: 11px; color: #5d6a63; }
.hc-table.sm td, .hc-table.sm th { font-size: 12px; padding: 8px 6px; }
.empty { font-size: 12.5px; color: #5d6a63; padding: 8px 0; }
</style>
