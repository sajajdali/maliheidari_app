<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, formatTimeFa, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const staff = ref<any[]>([])
const q = ref('')
const roleFilter = ref<'all' | 'admin' | 'expert' | 'reception' | 'content'>('all')
const resetTarget = ref<any>(null)
const newPassword = ref('')
const resetting = ref(false)

const ROLE_META: Record<string, [string, string, string]> = {
  owner: ['مالک', '#2a1f0c', 'linear-gradient(180deg,#f3dfaa,#c9a25a)'],
  admin: ['مدیر', '#ffffff', '#0f4a37'],
  expert: ['کارشناس تغذیه', '#14553f', 'rgb(27 110 82 / 0.12)'],
  reception: ['پذیرش', '#3d4f86', 'rgb(61 79 134 / 0.12)'],
  content: ['محتوا', '#5e3f73', 'rgb(94 63 115 / 0.12)'],
}

const PERM_FA: Record<string, string> = {
  'dashboard.view': 'داشبورد',
  'clients.view': 'همهٔ مراجعان',
  'clients.view.own': 'مراجعان من',
  'clients.create': 'مراجع جدید',
  'clients.edit': 'ویرایش پرونده',
  'inbody.upload': 'InBody',
  'programs.manage': 'برنامه‌ها',
  'chat.reply': 'چت آنلاین',
  'chat.reply.own': 'چت مراجعان من',
  'chat.toggle': 'بستن چت',
  'broadcasts.send': 'پیام گروهی',
  'auto_rules.manage': 'پیام خودکار',
  'diets.manage': 'الگوهای رژیم',
  'packages.manage': 'بسته‌ها',
  'articles.manage': 'مقاله‌ها',
  'staff.manage': 'کارکنان',
  'settings.manage': 'تنظیمات',
}

const COLS = ['#c9a25a', '#0f4a37', '#1f8a5f', '#2f7d74', '#3d4f86', '#5e3f73']

async function load() {
  try {
    const { data } = await panelApi.get('/staff')
    staff.value = data.staff || []
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)

function roleOf(m: any) {
  if (m.is_owner) return 'owner'
  return (m.roles || [])[0] || 'expert'
}

function roleGroup(r: string) {
  return r === 'owner' || r === 'admin' ? 'admin' : r
}

function permChips(m: any) {
  const r = roleOf(m)
  if (r === 'owner') return ['همهٔ بخش‌ها']
  const list = (m.permissions || []).map((p: string) => PERM_FA[p]).filter(Boolean)
  const uniq = Array.from(new Set(list)) as string[]
  return uniq.length > 5 ? [...uniq.slice(0, 4), `+${toFaDigits(uniq.length - 4)} مورد`] : uniq
}

const kpis = computed(() => [
  { t: 'همهٔ کارکنان', v: staff.value.length },
  { t: 'مدیران', v: staff.value.filter((m) => roleGroup(roleOf(m)) === 'admin').length },
  { t: 'کارشناسان تغذیه', v: staff.value.filter((m) => roleOf(m) === 'expert').length },
  { t: 'فعال', v: staff.value.filter((m) => m.is_active).length },
])

const filtered = computed(() => {
  return staff.value.filter((m) => {
    if (roleFilter.value !== 'all' && roleGroup(roleOf(m)) !== roleFilter.value) return false
    if (q.value.trim() && !String(m.name || '').includes(q.value.trim()) && !String(m.username || '').includes(q.value.trim())) return false
    return true
  })
})

async function toggleActive(m: any) {
  if (m.is_owner) return
  try {
    const next = !m.is_active
    await panelApi.patch(`/staff/${m.id}`, { is_active: next })
    m.is_active = next
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

function openReset(m: any) {
  resetTarget.value = m
  newPassword.value = `Hd-${Math.random().toString(36).slice(2, 7)}!${Math.floor(10 + Math.random() * 89)}`
}

async function doReset() {
  if (!resetTarget.value || newPassword.value.length < 8) return
  resetting.value = true
  try {
    await panelApi.patch(`/staff/${resetTarget.value.id}`, { password: newPassword.value })
    toast.ok(`رمز عبور جدید برای ${resetTarget.value.name} ثبت شد.`)
    resetTarget.value = null
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    resetting.value = false
  }
}
</script>

<template>
  <div class="st-wrap">
    <div class="hdr-bar">
      <div>
        <span class="crumb">سیستم</span>
        <h1 class="h1">کارشناسان و مدیران</h1>
        <span class="sub">هر کس با نام کاربری و رمز خودش وارد پنل می‌شود و فقط بخش‌هایی را می‌بیند که دسترسی دارد.</span>
      </div>
      <router-link to="/staff/new" class="btn pri" data-testid="new-staff-btn">+ افزودن کارشناس</router-link>
    </div>

    <div class="kpi-row up">
      <div v-for="k in kpis" :key="k.t" class="card kpi-c">
        <span class="sub">{{ k.t }}</span>
        <b>{{ toFaDigits(k.v) }}</b>
      </div>
    </div>

    <section class="card up tbl-card">
      <div class="ctrl-row">
        <input v-model="q" class="inp search-in" placeholder="جستجوی نام یا نام کاربری…" />
        <div class="tabs">
          <button type="button" :class="{ on: roleFilter === 'all' }" @click="roleFilter = 'all'">همه</button>
          <button type="button" :class="{ on: roleFilter === 'admin' }" @click="roleFilter = 'admin'">مدیران</button>
          <button type="button" :class="{ on: roleFilter === 'expert' }" @click="roleFilter = 'expert'">کارشناسان</button>
          <button type="button" :class="{ on: roleFilter === 'reception' }" @click="roleFilter = 'reception'">پذیرش</button>
          <button type="button" :class="{ on: roleFilter === 'content' }" @click="roleFilter = 'content'">محتوا</button>
        </div>
      </div>

      <div class="tbl-scroll">
        <table>
          <thead>
            <tr>
              <th>نام</th>
              <th>نام کاربری</th>
              <th>نقش</th>
              <th>دسترسی‌ها</th>
              <th>مراجعان</th>
              <th>آخرین ورود</th>
              <th>فعال</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="(m, idx) in filtered" :key="m.id" :class="{ off: !m.is_active }">
              <td>
                <span class="u-cell">
                  <span class="av" :style="{ background: COLS[idx % COLS.length] }">
                    {{ String(m.name || 'ک').replace('دکتر ', '').charAt(0) }}
                    <i class="on-dot" :style="{ background: m.is_active ? '#1f8a5f' : '#b9c2bd' }" />
                  </span>
                  <span class="u-txt">
                    <b>{{ m.name }}</b>
                    <span class="sub" style="font-size: 11px" dir="ltr">{{ m.mobile || '—' }}</span>
                  </span>
                </span>
              </td>
              <td dir="ltr" style="text-align: right; font-weight: 700">{{ m.username }}</td>
              <td>
                <span class="pill" :style="{ background: (ROLE_META[roleOf(m)] || ROLE_META.expert)[2], color: (ROLE_META[roleOf(m)] || ROLE_META.expert)[1] }">
                  {{ (ROLE_META[roleOf(m)] || ROLE_META.expert)[0] }}
                </span>
              </td>
              <td style="max-width: 300px">
                <span v-for="p in permChips(m)" :key="p" class="perm">{{ p }}</span>
              </td>
              <td style="font-weight: 800">{{ m.clients_count ? toFaDigits(m.clients_count) : '—' }}</td>
              <td class="sub" style="font-size: 11.5px">
                {{ m.last_login_at ? `${formatJalaliShort(m.last_login_at)} · ${formatTimeFa(m.last_login_at)}` : '—' }}
              </td>
              <td>
                <button type="button" class="toggle" :disabled="m.is_owner" @click="toggleActive(m)">
                  <span class="sw" :class="{ on: m.is_active }" />
                </button>
              </td>
              <td style="white-space: nowrap">
                <button type="button" class="btn gh sm" @click="openReset(m)">بازنشانی رمز</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <div v-if="resetTarget" class="modal-bg" @click.self="resetTarget = null">
      <div class="card modal-box">
        <b>بازنشانی رمز عبور برای {{ resetTarget.name }}</b>
        <input v-model="newPassword" class="inp" dir="ltr" placeholder="رمز عبور جدید (حداقل ۸ کاراکتر)" />
        <div class="modal-acts">
          <button type="button" class="btn pri" style="flex: 1" :disabled="resetting || newPassword.length < 8" @click="doReset">ثبت رمز جدید</button>
          <button type="button" class="btn gh" style="flex: 1" @click="resetTarget = null">انصراف</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.st-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.kpi-c { padding: 14px; }
.kpi-c b { display: block; font-size: 22px; font-weight: 900; }
.tbl-card { display: flex; flex-direction: column; gap: 12px; padding: 14px; }
.ctrl-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.inp { height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.search-in { max-width: 260px; flex: 1; }
.tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 34px; padding: 0 13px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { text-align: right; font-size: 11.5px; font-weight: 800; color: #6a776f; padding: 10px 12px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
td { padding: 12px; border-bottom: 1px solid rgb(13 42 33 / 0.06); vertical-align: middle; }
tr.off td { opacity: 0.55; }
tr.off td:last-child { opacity: 1; }
.u-cell { display: flex; align-items: center; gap: 10px; }
.av { width: 40px; height: 40px; border-radius: 10px; display: grid; place-items: center; font-weight: 900; font-size: 15px; color: #ffffff; flex: 0 0 auto; position: relative; }
.on-dot { position: absolute; bottom: -2px; left: -2px; width: 11px; height: 11px; border-radius: 50%; border: 2px solid #ffffff; }
.u-txt { display: flex; flex-direction: column; gap: 2px; }
.u-txt b { font-size: 13px; }
.pill { display: inline-flex; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; white-space: nowrap; }
.perm { display: inline-flex; font-size: 10.5px; font-weight: 800; padding: 3px 7px; border-radius: 5px; background: rgb(13 42 33 / 0.06); color: #34433c; margin: 1px; }
.toggle { display: inline-flex; align-items: center; cursor: pointer; border: 0; background: none; padding: 0; }
.toggle:disabled { opacity: 0.4; cursor: default; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.sm { min-height: 32px; padding: 0 10px; font-size: 11.5px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.modal-bg { position: fixed; inset: 0; z-index: 40; background: rgb(8 30 23 / 0.35); backdrop-filter: blur(4px); display: grid; place-items: center; padding: 20px; }
.modal-box { width: 400px; max-width: 100%; background: #ffffff; display: flex; flex-direction: column; gap: 12px; }
.modal-acts { display: flex; gap: 8px; }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .ctrl-row { flex-direction: column; align-items: stretch; }
  .tabs { width: 100%; overflow-x: auto; flex-wrap: nowrap; }
  .tabs button { flex: 0 0 auto; min-height: 40px; }
  .inp { width: 100%; font-size: 16px; height: 44px; }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  table { min-width: 720px; }
  .btn { min-height: 44px; }
  .modal-box { width: 100%; }
  .modal-box .inp { font-size: 16px; }
}
</style>
