<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { normalizeMobile } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const router = useRouter()
const toast = usePanelToastStore()

const name = ref('')
const mobile = ref('')
const username = ref('')
const password = ref('')
const forceChange = ref(true)
const role = ref<'admin' | 'expert' | 'reception' | 'content'>('expert')
const saving = ref(false)

const ROLES = [
  { id: 'admin' as const, t: 'مدیر', d: 'دسترسی کامل به همهٔ بخش‌ها' },
  { id: 'expert' as const, t: 'کارشناس تغذیه', d: 'مراجعان خودش، چت، پایش و پیام' },
  { id: 'reception' as const, t: 'پذیرش', d: 'تعریف مراجع، InBody، فعال‌سازی و تمدید' },
  { id: 'content' as const, t: 'تولید محتوا', d: 'فقط مقاله‌ها و ویدئوها' },
]

const SECT = [
  { k: 'dash', t: 'داشبورد', scoped: false, vPerm: 'dashboard.view', ePerm: 'dashboard.view', oPerm: null },
  { k: 'new', t: 'مراجع جدید و InBody', scoped: false, vPerm: 'clients.create', ePerm: 'inbody.upload', oPerm: null },
  { k: 'prog', t: 'مراجعان و برنامه‌ها', scoped: true, vPerm: 'clients.view', ePerm: 'programs.manage', oPerm: 'clients.view.own' },
  { k: 'prof', t: 'پروندهٔ مراجع و یادداشت‌ها', scoped: true, vPerm: 'clients.view', ePerm: 'clients.edit', oPerm: 'clients.edit.own' },
  { k: 'chat', t: 'چت آنلاین', scoped: true, vPerm: 'chat.reply', ePerm: 'chat.toggle', oPerm: 'chat.reply.own' },
  { k: 'send', t: 'ارسال پیامک و پیغام', scoped: false, vPerm: 'broadcasts.send', ePerm: 'broadcasts.send', oPerm: null },
  { k: 'auto', t: 'پیام‌های خودکار', scoped: false, vPerm: 'auto_rules.manage', ePerm: 'auto_rules.manage', oPerm: null },
  { k: 'diet', t: 'الگوها و بسته‌ها', scoped: false, vPerm: 'diets.manage', ePerm: 'packages.manage', oPerm: null },
  { k: 'art', t: 'مقاله‌ها و ویدئوها', scoped: false, vPerm: 'articles.manage', ePerm: 'articles.manage', oPerm: null },
  { k: 'set', t: 'تنظیمات و کارکنان', scoped: false, vPerm: 'settings.manage', ePerm: 'staff.manage', oPerm: null },
]

const PRESET: Record<string, Record<string, string>> = {
  admin: { dash: 'e', new: 'e', prog: 'e', prof: 'e', chat: 'e', send: 'e', auto: 'e', diet: 'e', art: 'e', set: 'v' },
  expert: { dash: 'v', prog: 'vo', prof: 'eo', chat: 'eo', send: 'v' },
  reception: { dash: 'v', new: 'e', prog: 'e', prof: 'v' },
  content: { art: 'e' },
}

const matrix = reactive<Record<string, { v: boolean; e: boolean; o: boolean }>>({})

function applyPreset(r: 'admin' | 'expert' | 'reception' | 'content') {
  role.value = r
  const pr = PRESET[r]
  for (const s of SECT) {
    const code = pr[s.k] || ''
    matrix[s.k] = { v: code.length > 0, e: code.startsWith('e'), o: code.includes('o') }
  }
}

applyPreset('expert')

function toggleCell(k: string, f: 'v' | 'e' | 'o') {
  const row = matrix[k]
  row[f] = !row[f]
  if (f === 'v' && !row.v) {
    row.e = false
    row.o = false
  }
  if (f === 'e' && row.e) row.v = true
}

function genPassword() {
  password.value = `Hd-${Math.random().toString(36).slice(2, 8)}!${Math.floor(10 + Math.random() * 89)}`
}

const userOk = computed(() => /^[a-z0-9._]{3,}$/.test(username.value))
const visibleNames = computed(() => SECT.filter((s) => matrix[s.k]?.v).map((s) => s.t))

function collectPermissions(): string[] {
  const out = new Set<string>()
  for (const s of SECT) {
    const row = matrix[s.k]
    if (!row?.v) continue
    if (s.scoped && row.o && s.oPerm) {
      out.add(s.oPerm)
      if (row.e && s.k === 'prog') out.add('programs.manage.own')
    } else {
      out.add(s.vPerm)
      if (row.e) out.add(s.ePerm)
    }
  }
  return Array.from(out)
}

async function save() {
  if (!name.value.trim()) {
    toast.error('نام و نام خانوادگی را بنویسید.')
    return
  }
  if (!userOk.value) {
    toast.error('نام کاربری حداقل ۳ حرف انگلیسی معتبر باشد.')
    return
  }
  if (password.value.length < 8) {
    toast.error('رمز عبور باید حداقل ۸ کاراکتر باشد.')
    return
  }
  saving.value = true
  try {
    await panelApi.post('/staff', {
      name: name.value.trim(),
      username: username.value.trim().toLowerCase(),
      mobile: mobile.value.trim() ? normalizeMobile(mobile.value) : null,
      password: password.value,
      role: role.value,
      permissions: collectPermissions(),
    })
    toast.ok('حساب کارشناس ساخته شد.')
    router.push('/staff')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="sn-wrap">
    <div class="hdr-bar">
      <div>
        <router-link to="/staff" class="crumb">کارشناسان و مدیران ›</router-link>
        <h1 class="h1">افزودن کارشناس</h1>
      </div>
      <div class="hdr-r">
        <router-link to="/staff" class="btn gh">انصراف</router-link>
        <button type="button" class="btn pri" :disabled="saving" data-testid="save-staff-btn" @click="save">
          {{ saving ? 'در حال ذخیره…' : 'ذخیره و ساخت حساب' }}
        </button>
      </div>
    </div>

    <div class="layout">
      <div class="col-main">
        <section class="card sec">
          <h2 class="h2">اطلاعات و ورود</h2>
          <div class="g2">
            <label class="fld">نام و نام خانوادگی<input v-model="name" class="inp" placeholder="مثلاً مریم رستمی" data-testid="staff-name-input" /></label>
            <label class="fld">شماره موبایل<input v-model="mobile" class="inp" dir="ltr" inputmode="numeric" placeholder="0912 000 0000" /></label>
            <label class="fld">
              نام کاربری
              <input v-model="username" class="inp" dir="ltr" placeholder="m.rostami" autocomplete="off" data-testid="staff-username-input" @input="username = username.toLowerCase()" />
              <span class="hint" :style="{ color: !username ? '#6a776f' : userOk ? '#14553f' : '#a4321f' }">
                {{ !username ? 'فقط حروف انگلیسی، عدد، نقطه' : userOk ? '✓ معتبر است' : 'حداقل ۳ حرف انگلیسی' }}
              </span>
            </label>
            <label class="fld">
              رمز عبور اولیه
              <span class="pass-row">
                <input v-model="password" class="inp" dir="ltr" autocomplete="new-password" data-testid="staff-password-input" />
                <button type="button" class="btn gh sm" @click="genPassword">ساخت رمز</button>
              </span>
              <span class="hint" :style="{ color: !password ? '#6a776f' : password.length >= 8 ? '#14553f' : '#a4321f' }">
                {{ !password ? 'حداقل ۸ کاراکتر' : password.length >= 8 ? '✓ رمز مناسب' : 'کوتاه است' }}
              </span>
            </label>
          </div>
          <button type="button" class="toggle" @click="forceChange = !forceChange">
            <span class="sw" :class="{ on: forceChange }" />در اولین ورود رمز را عوض کند
          </button>
        </section>

        <section class="card sec">
          <h2 class="h2">نقش</h2>
          <div class="roles-grid">
            <button v-for="r in ROLES" :key="r.id" type="button" class="role" :class="{ on: role === r.id }" @click="applyPreset(r.id)">
              <b>{{ r.t }}</b>
              <span>{{ r.d }}</span>
            </button>
          </div>
        </section>

        <section class="card sec" style="padding: 14px">
          <div class="row-between">
            <h2 class="h2">دسترسی‌ها</h2>
            <span class="sub" style="font-size: 11px">با انتخاب نقش پر می‌شود؛ قابل تغییر است</span>
          </div>
          <div class="tbl-scroll">
            <table class="mx">
              <thead>
                <tr>
                  <th>بخش</th>
                  <th>دیدن</th>
                  <th>ویرایش</th>
                  <th>فقط مراجعان خودش</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="s in SECT" :key="s.k">
                  <td><b style="font-size: 12.5px">{{ s.t }}</b></td>
                  <td><input type="checkbox" class="cbx" :checked="matrix[s.k]?.v" @change="toggleCell(s.k, 'v')" /></td>
                  <td><input type="checkbox" class="cbx" :checked="matrix[s.k]?.e" :disabled="!matrix[s.k]?.v" @change="toggleCell(s.k, 'e')" /></td>
                  <td>
                    <input v-if="s.scoped && matrix[s.k]?.v" type="checkbox" class="cbx" :checked="matrix[s.k]?.o" @change="toggleCell(s.k, 'o')" />
                    <span v-else class="sub">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <aside class="card side-col">
        <h2 class="h2">مراجعان این کارشناس</h2>
        <span v-if="role !== 'expert'" class="sub" style="line-height: 1.9">این نقش مراجع اختصاصی ندارد.</span>
        <span v-else class="sub" style="line-height: 1.9">تخصیص مراجعان بعد از ساخت حساب از پروندهٔ هر مراجع قابل تنظیم است.</span>
        <div class="sum-box">
          {{ name || 'این کارشناس' }} با نقش «{{ ROLES.find((r) => r.id === role)?.t }}» این بخش‌ها را در منو می‌بیند:
          {{ visibleNames.join('، ') || 'هیچ بخشی' }}
        </div>
        <span class="sub" style="font-size: 11px; line-height: 1.8">همهٔ کارهای او در گزارش فعالیت پنل ثبت می‌شود.</span>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.sn-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.hdr-r { display: flex; gap: 8px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; text-decoration: none; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.col-main { flex: 2 1 600px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.side-col { flex: 1 1 320px; position: sticky; top: 16px; display: flex; flex-direction: column; gap: 12px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.sec { display: flex; flex-direction: column; gap: 14px; }
.g2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.fld { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.inp { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.pass-row { display: flex; gap: 6px; }
.hint { font-size: 11px; font-weight: 700; }
.roles-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 8px; }
.role { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; text-align: right; padding: 14px; border-radius: 12px; border: 1.5px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.75); cursor: pointer; color: #0d2a21; font-family: Vazirmatn, sans-serif; }
.role.on { border-color: #1b6e52; background: #ffffff; box-shadow: 0 12px 24px -18px rgb(15 74 55 / 0.8); }
.role b { font-size: 14px; }
.role span { font-size: 11.5px; font-weight: 600; color: #5d6a63; line-height: 1.7; }
.row-between { display: flex; justify-content: space-between; align-items: center; }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
.mx th, .mx td { text-align: center; padding: 10px 12px; border-bottom: 1px solid rgb(13 42 33 / 0.06); }
.mx th:first-child, .mx td:first-child { text-align: right; }
.mx th { font-size: 11.5px; font-weight: 800; color: #6a776f; border-bottom-color: rgb(13 42 33 / 0.1); }
.cbx { width: 18px; height: 18px; accent-color: #1b6e52; cursor: pointer; }
.sum-box { padding: 12px; border-radius: 10px; background: rgb(13 42 33 / 0.04); font-size: 12.5px; line-height: 2; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 700 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.sm { min-height: 32px; padding: 0 10px; font-size: 11.5px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .layout { flex-direction: column; }
  .g2 { grid-template-columns: 1fr; }
  .roles-grid { grid-template-columns: 1fr; }
  .inp, .sel { font-size: 16px; height: 44px; }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  table { min-width: 560px; }
  .btn { min-height: 44px; width: 100%; }
  .side-col { width: 100%; position: static; }
  .pass-row { flex-wrap: wrap; }
  .pass-row .btn { width: auto; flex: 1; }
}
</style>
