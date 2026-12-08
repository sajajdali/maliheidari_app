<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, toFaDigits } from '@heidari/ui'
import { ClientAvatar } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const route = useRoute()
const toast = usePanelToastStore()

const loading = ref(true)
const rows = ref<any[]>([])
const counts = ref<Record<string, number>>({})
const dietOptions = ref<any[]>([])
const pkgOptions = ref<any[]>([])

const tab = ref<'all' | 'active' | 'expiring' | 'ended' | 'no_program'>('all')
const q = ref(String(route.query.q || ''))
const dietFilter = ref('')
const pkgFilter = ref('')
const sortBy = ref('newest')
const selected = reactive<Record<number, boolean>>({})
const bulkModal = ref<'app' | 'sms' | null>(null)
const bulkBody = ref('')
const sendingBulk = ref(false)

const AV_COLORS = ['#1b6e52', '#1f8a5f', '#8a6a32', '#3d4f86', '#b0573f', '#5e3f73', '#4f5d56', '#14553f', '#c46d55']

async function load() {
  loading.value = true
  try {
    const [res, dRes, pRes] = await Promise.all([
      panelApi.get('/programs', {
        params: {
          filter: tab.value,
          q: q.value.trim() || undefined,
          diet_template_id: dietFilter.value || undefined,
          package_id: pkgFilter.value || undefined,
          sort: sortBy.value,
        },
      }),
      dietOptions.value.length ? Promise.resolve(null) : panelApi.get('/diet-templates'),
      pkgOptions.value.length ? Promise.resolve(null) : panelApi.get('/packages'),
    ])
    rows.value = res.data.rows || res.data.programs || []
    counts.value = res.data.counts || {}
    if (dRes) dietOptions.value = dRes.data.templates || dRes.data.diet_templates || []
    if (pRes) pkgOptions.value = pRes.data.packages || []
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch([tab, dietFilter, pkgFilter, sortBy], () => {
  for (const k of Object.keys(selected)) delete selected[Number(k)]
  load()
})

let searchTimer: number | null = null
function onSearchInput() {
  if (searchTimer) window.clearTimeout(searchTimer)
  searchTimer = window.setTimeout(load, 260)
}

const tabsList = computed(() => [
  { id: 'all' as const, name: 'همه', count: counts.value.all ?? rows.value.length },
  { id: 'active' as const, name: 'فعال', count: counts.value.active ?? 0 },
  { id: 'expiring' as const, name: 'رو به اتمام (۷ روز)', count: counts.value.expiring ?? 0 },
  { id: 'ended' as const, name: 'تمام‌شده', count: counts.value.ended ?? 0 },
  { id: 'no_program' as const, name: 'بدون برنامه', count: counts.value.no_program ?? 0 },
])

const selectedIds = computed(() => rows.value.map((r) => r.client_id).filter((id) => selected[id]))
const allOn = computed(() => rows.value.length > 0 && selectedIds.value.length === rows.value.length)

function toggleAll() {
  const next = !allOn.value
  for (const r of rows.value) {
    if (next) selected[r.client_id] = true
    else delete selected[r.client_id]
  }
}

function statusMeta(r: any) {
  const st = r.client?.status || r.status
  if (st === 'active' && (r.days_remaining ?? 99) <= 7) {
    return { t: 'رو به اتمام', fg: '#7a5a22', bg: 'rgb(201 162 90 / 0.2)', lc: '#b9861d' }
  }
  if (st === 'active') return { t: 'فعال', fg: '#14553f', bg: 'rgb(27 110 82 / 0.1)', lc: '#1b6e52' }
  if (st === 'expired') return { t: 'تمام‌شده', fg: '#a4321f', bg: 'rgb(200 65 47 / 0.1)', lc: '#a4321f' }
  return { t: 'بدون برنامه', fg: '#4f5d56', bg: 'rgb(13 42 33 / 0.07)', lc: '#8a968f' }
}

async function sendBulk() {
  if (!bulkBody.value.trim() || !bulkModal.value || !selectedIds.value.length) return
  sendingBulk.value = true
  try {
    await panelApi.post('/broadcasts', {
      title: 'پیام گروهی Heidari Diet',
      body: bulkBody.value.trim(),
      audience: 'selected',
      client_ids: selectedIds.value,
      channel: bulkModal.value,
    })
    toast.ok(`${bulkModal.value === 'sms' ? 'پیامک' : 'پیغام داخل اپ'} برای ${toFaDigits(selectedIds.value.length)} مراجع ارسال شد.`)
    bulkBody.value = ''
    bulkModal.value = null
    for (const k of Object.keys(selected)) delete selected[Number(k)]
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sendingBulk.value = false
  }
}
</script>

<template>
  <div class="pg-wrap">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان</span>
        <h1>مراجعان و برنامه‌ها</h1>
      </div>
      <div class="top-r">
        <label class="search">
          <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#6a776f" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
          <input v-model="q" placeholder="نام، موبایل یا شمارهٔ کاربری" @input="onSearchInput" />
        </label>
        <router-link to="/clients/new" class="btn pri">
          <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
          مراجع جدید
        </router-link>
      </div>
    </header>

    <section class="card up tbl-card">
      <div class="ctrl-row">
        <div class="tabs" role="tablist" aria-label="وضعیت برنامه">
          <button v-for="t in tabsList" :key="t.id" type="button" role="tab" :class="{ on: tab === t.id }" @click="tab = t.id">
            {{ t.name }}<span>{{ toFaDigits(t.count) }}</span>
          </button>
        </div>
        <div class="sel-row">
          <select v-model="dietFilter" class="sel" aria-label="الگوی رژیم">
            <option value="">همهٔ الگوها</option>
            <option v-for="d in dietOptions" :key="d.id" :value="String(d.id)">{{ d.name_fa || d.name }}</option>
          </select>
          <select v-model="pkgFilter" class="sel" aria-label="بسته">
            <option value="">همهٔ بسته‌ها</option>
            <option v-for="p in pkgOptions" :key="p.id" :value="String(p.id)">{{ p.name_fa || p.name }}</option>
          </select>
          <select v-model="sortBy" class="sel" aria-label="مرتب‌سازی">
            <option value="newest">ترتیب ثبت: جدیدترین اول</option>
            <option value="oldest">ترتیب ثبت: قدیمی‌ترین اول</option>
            <option value="ends_soon">نزدیک‌ترین پایان</option>
            <option value="lowest_compliance">کمترین پایبندی</option>
          </select>
        </div>
      </div>

      <div v-if="selectedIds.length" class="bulk" role="region" aria-label="اقدام گروهی">
        <span class="bulk-t">{{ toFaDigits(selectedIds.length) }} مراجع انتخاب شد</span>
        <div class="bulk-btns">
          <button type="button" class="btn gh" @click="bulkModal = 'app'">ارسال پیغام داخل اپ</button>
          <button type="button" class="btn gold" @click="bulkModal = 'sms'">ارسال پیامک</button>
        </div>
      </div>

      <div class="tbl-scroll desk-only">
        <table>
          <thead>
            <tr>
              <th><input type="checkbox" class="cb" aria-label="انتخاب همه" :checked="allOn" @change="toggleAll" /></th>
              <th>#</th>
              <th>مراجع</th>
              <th>تاریخ ثبت</th>
              <th>مراجعه‌ها</th>
              <th>بسته</th>
              <th>الگوی رژیم</th>
              <th>شروع / پایان</th>
              <th>زمان باقی‌مانده</th>
              <th>پایبندی</th>
              <th>تغییر وزن</th>
              <th>وضعیت</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-if="!rows.length">
              <td colspan="13" class="empty-td">{{ loading ? 'در حال بارگذاری…' : 'مراجعی با این فیلتر پیدا نشد.' }}</td>
            </tr>
            <tr v-for="(r, idx) in rows" :key="r.client_id" :class="{ 'sel-row': selected[r.client_id] }">
              <td><input type="checkbox" class="cb" :checked="!!selected[r.client_id]" @change="selected[r.client_id] = !selected[r.client_id]" /></td>
              <td class="rn">{{ toFaDigits(r.client_id) }}</td>
              <td>
                <router-link :to="`/clients/${r.client_id}`" class="u-cell">
                  <ClientAvatar class="av" :name="r.client?.full_name" :src="r.client?.avatar_url" :size="34" :shape="8" />
                  <span class="u-txt">
                    <b>{{ r.client?.full_name }}</b>
                    <span dir="ltr">{{ r.client?.code }} · {{ r.client?.mobile }}</span>
                  </span>
                </router-link>
              </td>
              <td class="reg-d">{{ r.registered_at ? formatJalaliShort(r.registered_at) : '—' }}</td>
              <td>
                <span class="vc" :title="`با دستگاه: ${r.visits?.inbody || 0} — بدون دستگاه: ${r.visits?.manual || 0}`">
                  <b>{{ toFaDigits(r.visits?.total || 0) }}</b>
                  <small><i class="ib">{{ toFaDigits(r.visits?.inbody || 0) }}</i> با دستگاه<br /><i class="mn">{{ toFaDigits(r.visits?.manual || 0) }}</i> بدون</small>
                </span>
              </td>
              <td>{{ r.package_name || '—' }}</td>
              <td style="font-size: 12.5px">{{ r.diet_template_name || '—' }}</td>
              <td style="font-size: 12px; color: #4f5d56; white-space: nowrap">
                {{ r.starts_on ? `${formatJalaliShort(r.starts_on)} ← ${formatJalaliShort(r.ends_on)}` : '—' }}
              </td>
              <td>
                <span class="left-col">
                  <span class="left-t" :style="{ color: statusMeta(r).lc }">
                    {{ r.client?.status === 'expired' ? 'تمام شده' : r.client?.status === 'no_program' ? '—' : `${toFaDigits(r.days_remaining ?? 0)} روز مانده` }}
                  </span>
                  <span class="prog"><span :style="{ width: `${Math.min(100, Math.round(((r.days_remaining || 0) / Math.max(1, r.days_total || 30)) * 100))}%`, background: statusMeta(r).lc }" /></span>
                </span>
              </td>
              <td :style="{ fontWeight: 800, color: (r.compliance_pct || 0) >= 75 ? '#14553f' : (r.compliance_pct || 0) >= 50 ? '#7a5410' : r.compliance_pct ? '#a4321f' : '#8a968f' }">
                {{ r.compliance_pct ? `${toFaDigits(r.compliance_pct)}٪` : '—' }}
              </td>
              <td :style="{ fontWeight: 800, color: (r.weight_change_kg || 0) > 0 ? '#a4321f' : '#14553f' }" dir="ltr">
                {{ r.weight_change_kg != null ? `${r.weight_change_kg > 0 ? '+' : ''}${r.weight_change_kg}` : '—' }}
              </td>
              <td><span class="pill" :style="{ color: statusMeta(r).fg, background: statusMeta(r).bg }">{{ statusMeta(r).t }}</span></td>
              <td>
                <span class="acts">
                  <router-link :to="`/clients/${r.client_id}`" class="act" :aria-label="`پروندهٔ ${r.client?.full_name}`">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h9l4 4v14H6z" /><path d="M9 12h7M9 16h5" /></svg>
                  </router-link>
                  <router-link :to="{ path: '/chat', query: { client: String(r.client_id) } }" class="act" :aria-label="`چت با ${r.client?.full_name}`">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" /></svg>
                  </router-link>
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="m-cards" aria-label="فهرست موبایل">
        <p v-if="!rows.length" class="empty-td">{{ loading ? 'در حال بارگذاری…' : 'مراجعی با این فیلتر پیدا نشد.' }}</p>
        <article v-for="r in rows" :key="`m-${r.client_id}`" class="m-card" :class="{ 'sel-row': selected[r.client_id] }">
          <div class="m-card-top">
            <input type="checkbox" class="cb" :checked="!!selected[r.client_id]" :aria-label="`انتخاب ${r.client?.full_name}`" @change="selected[r.client_id] = !selected[r.client_id]" />
            <router-link :to="`/clients/${r.client_id}`" class="u-cell">
              <ClientAvatar class="av" :name="r.client?.full_name" :src="r.client?.avatar_url" :size="34" :shape="8" />
              <span class="u-txt">
                <b>{{ r.client?.full_name }}</b>
                <span dir="ltr">{{ r.client?.code }} · {{ r.client?.mobile }}</span>
              </span>
            </router-link>
            <span class="pill" :style="{ color: statusMeta(r).fg, background: statusMeta(r).bg }">{{ statusMeta(r).t }}</span>
          </div>
          <div class="m-card-meta">
            <span>ثبت {{ r.registered_at ? formatJalaliShort(r.registered_at) : '—' }}</span>
            <span>{{ toFaDigits(r.visits?.total || 0) }} مراجعه ({{ toFaDigits(r.visits?.inbody || 0) }} InBody · {{ toFaDigits(r.visits?.manual || 0) }} دستی)</span>
            <span>{{ r.package_name || '—' }}</span>
            <span>{{ r.diet_template_name || '—' }}</span>
            <span :style="{ color: statusMeta(r).lc, fontWeight: 800 }">
              {{ r.client?.status === 'expired' ? 'تمام شده' : r.client?.status === 'no_program' ? '—' : `${toFaDigits(r.days_remaining ?? 0)} روز مانده` }}
            </span>
            <span :style="{ fontWeight: 800, color: (r.compliance_pct || 0) >= 75 ? '#14553f' : (r.compliance_pct || 0) >= 50 ? '#7a5410' : r.compliance_pct ? '#a4321f' : '#8a968f' }">
              پایبندی {{ r.compliance_pct ? `${toFaDigits(r.compliance_pct)}٪` : '—' }}
            </span>
          </div>
          <div class="m-card-acts">
            <router-link :to="`/clients/${r.client_id}`" class="btn gh sm">پرونده</router-link>
            <router-link :to="{ path: '/chat', query: { client: String(r.client_id) } }" class="btn gh sm">چت</router-link>
          </div>
        </article>
      </div>

      <div class="foot-row">
        <span>{{ toFaDigits(rows.length) }} مراجع</span>
      </div>
    </section>

    <div v-if="bulkModal" class="modal-bg" @click.self="bulkModal = null">
      <div class="card modal-box">
        <h3>{{ bulkModal === 'sms' ? 'ارسال پیامک گروهی' : 'ارسال پیغام داخل اپ' }} ({{ toFaDigits(selectedIds.length) }} مراجع)</h3>
        <textarea v-model="bulkBody" placeholder="متن پیام را بنویسید…" />
        <div class="modal-acts">
          <button type="button" class="btn gh" @click="bulkModal = null">انصراف</button>
          <button type="button" class="btn pri" :disabled="sendingBulk || !bulkBody.trim()" @click="sendBulk">ارسال</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pg-wrap { display: flex; flex-direction: column; gap: 16px; }
.top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.top-r { display: flex; flex-wrap: wrap; gap: 8px; flex: 1 1 360px; justify-content: flex-end; }
.search { display: flex; align-items: center; gap: 8px; height: 40px; padding: 0 14px; border-radius: 9px; background: rgb(255 255 255 / 0.65); border: 1px solid rgb(255 255 255 / 0.8); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.06); flex: 1 1 240px; max-width: 380px; }
.search input { flex: 1; min-width: 0; border: 0; outline: none; background: transparent; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.tbl-card { display: flex; flex-direction: column; gap: 14px; }
.ctrl-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.tabs { display: flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 36px; padding: 0 14px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; display: inline-flex; align-items: center; gap: 8px; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.tabs button span { font-size: 11px; font-weight: 800; padding: 1px 7px; border-radius: 5px; background: rgb(13 42 33 / 0.07); }
.sel-row { display: flex; flex-wrap: wrap; gap: 6px; }
.sel { height: 38px; border-radius: 8px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 10px; font: 600 12.5px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.bulk { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; border-radius: 12px; color: #ffffff; background: linear-gradient(160deg, #0f4a37, #0b3a2b); }
.bulk-t { font-size: 13px; font-weight: 800; }
.bulk-btns { display: flex; gap: 6px; }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { font-size: 11.5px; font-weight: 800; color: #6a776f; text-align: right; padding: 10px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
td { padding: 10px; border-bottom: 1px solid rgb(13 42 33 / 0.05); vertical-align: middle; }
tbody tr:hover { background: rgb(255 255 255 / 0.55); }
tr.sel-row { background: rgb(27 110 82 / 0.06); }
.empty-td { text-align: center; padding: 28px; color: #6a776f; }
.u-cell { display: flex; align-items: center; gap: 10px; text-decoration: none; color: inherit; }
.av { flex: 0 0 auto; }
.u-txt { display: flex; flex-direction: column; gap: 1px; }
.u-txt b { font-weight: 800; }
.u-txt span { font-size: 11px; color: #6a776f; text-align: right; }
.left-col { display: flex; flex-direction: column; gap: 4px; }
.left-t { font-size: 12px; font-weight: 800; }
.prog { width: 90px; height: 6px; border-radius: 3px; background: rgb(13 42 33 / 0.08); overflow: hidden; }
.prog span { display: block; height: 100%; border-radius: 3px; }
.pill { display: inline-flex; align-items: center; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; white-space: nowrap; }
.acts { display: flex; gap: 6px; }
.act { width: 32px; height: 32px; border-radius: 8px; display: grid; place-items: center; color: #14553f; background: rgb(27 110 82 / 0.08); text-decoration: none; }
.act:hover { background: rgb(27 110 82 / 0.16); }
.cb { width: 17px; height: 17px; accent-color: #1b6e52; cursor: pointer; }
.btn { min-height: 40px; padding: 0 16px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 13px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.gold { color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.foot-row { display: flex; justify-content: space-between; font-size: 12px; color: #5d6a63; font-weight: 600; }
.modal-bg { position: fixed; inset: 0; z-index: 60; background: rgb(13 42 33 / 0.4); backdrop-filter: blur(4px); display: grid; place-items: center; padding: 20px; }
.modal-box { width: 100%; max-width: 440px; background: #ffffff; display: flex; flex-direction: column; gap: 12px; }
.modal-box h3 { margin: 0; font-size: 16px; font-weight: 900; }
.modal-box textarea { width: 100%; min-height: 90px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); padding: 10px 12px; font: 500 13px/1.8 Vazirmatn, sans-serif; outline: none; }
.modal-acts { display: flex; justify-content: flex-end; gap: 8px; }
.m-cards { display: none; }
.btn.sm { min-height: 36px; padding: 0 12px; font-size: 12px; }
@media (max-width: 900px) {
  .top h1 { font-size: 20px; }
  .top-r { flex: 1 1 100%; justify-content: stretch; }
  .search { max-width: none; flex: 1 1 100%; }
  .search input { font-size: 16px; }
  .sel { width: 100%; min-height: 44px; font-size: 16px; }
  .sel-row { width: 100%; }
  .sel-row .sel { flex: 1 1 140px; }
  .tabs { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; flex-wrap: nowrap; }
  .tabs button { flex: 0 0 auto; min-height: 40px; }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  .bulk-btns { width: 100%; }
  .bulk-btns .btn { flex: 1; min-height: 44px; }
  .modal-box { max-width: 100%; }
  .modal-box textarea { font-size: 16px; }
}
@media (max-width: 720px) {
  .desk-only { display: none; }
  .m-cards { display: flex; flex-direction: column; gap: 10px; }
  .m-card {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 12px;
    border-radius: 12px;
    background: rgb(255 255 255 / 0.78);
    border: 1px solid rgb(13 42 33 / 0.07);
  }
  .m-card.sel-row { background: rgb(27 110 82 / 0.08); border-color: rgb(27 110 82 / 0.25); }
  .m-card-top { display: flex; align-items: center; gap: 10px; }
  .m-card-top .u-cell { flex: 1; min-width: 0; }
  .m-card-meta { display: flex; flex-wrap: wrap; gap: 6px 12px; font-size: 12px; font-weight: 600; color: #5d6a63; }
  .m-card-acts { display: flex; gap: 8px; }
  .m-card-acts .btn { flex: 1; justify-content: center; }
  .act { width: 40px; height: 40px; }
}
.rn { font-size: 12px; font-weight: 800; color: #8a968f; }
.reg-d { font-size: 12px; color: #4f5d56; white-space: nowrap; }
.vc { display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; }
.vc b { min-width: 24px; height: 24px; border-radius: 8px; display: inline-grid; place-items: center; background: #0f4a37; color: #fff; font-size: 12px; }
.vc small { font-size: 10.5px; line-height: 1.6; color: #6a776f; }
.vc i { font-style: normal; font-weight: 900; }
.vc i.ib { color: #1b6e52; }
.vc i.mn { color: #8a6a32; }
</style>
