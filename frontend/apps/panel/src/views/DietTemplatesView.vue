<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatNumber, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()

interface MealSlot {
  meal_type_id: number
  kcal_share_pct: number
}

interface DietForm {
  id: number | null
  name: string
  description: string
  is_active: boolean
  active_clients_count: number
  meals: MealSlot[]
}

const templates = ref<any[]>([])
const mealTypes = ref<any[]>([])
const selIdx = ref(0)
const form = ref<DietForm>({
  id: null,
  name: '',
  description: '',
  is_active: true,
  active_clients_count: 0,
  meals: [],
})
const saving = ref(false)
const confirmDel = ref(false)

const COLS = ['#1b6e52', '#2f8f6a', '#c9a25a', '#7aa98f', '#0f4a37', '#a88443', '#5e8a77']

function mealTypeById(id: number) {
  return mealTypes.value.find((m) => m.id === id)
}

function windowText(mt: any) {
  if (!mt) return 'آزاد'
  const a = mt.window_start ? String(mt.window_start).slice(0, 5) : ''
  const b = mt.window_end ? String(mt.window_end).slice(0, 5) : ''
  return a && b ? `${toFaDigits(a)}–${toFaDigits(b)}` : 'آزاد'
}

function selectTemplate(idx: number) {
  selIdx.value = idx
  const t = templates.value[idx]
  if (!t) return
  form.value = {
    id: t.id,
    name: t.name || '',
    description: t.description || '',
    is_active: t.is_active !== false,
    active_clients_count: Number(t.active_clients_count || 0),
    meals: (t.meals || []).map((m: any) => ({
      meal_type_id: m.meal_type_id || m.meal_type?.id,
      kcal_share_pct: Number(m.kcal_share_pct || 0),
    })),
  }
}

async function load(keepId?: number | null) {
  try {
    const { data } = await panelApi.get('/diet-templates')
    templates.value = data.templates || []
    mealTypes.value = data.meal_types || []
    if (templates.value.length) {
      const idx = keepId ? Math.max(0, templates.value.findIndex((t) => t.id === keepId)) : Math.min(selIdx.value, templates.value.length - 1)
      selectTemplate(idx)
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(() => load())

function startNew() {
  selIdx.value = -1
  const def = mealTypes.value.slice(0, 3)
  form.value = {
    id: null,
    name: 'الگوی جدید',
    description: '',
    is_active: true,
    active_clients_count: 0,
    meals: def.length >= 3
      ? [
          { meal_type_id: def[0].id, kcal_share_pct: 30 },
          { meal_type_id: def[1].id, kcal_share_pct: 40 },
          { meal_type_id: def[2].id, kcal_share_pct: 30 },
        ]
      : def.map((m) => ({ meal_type_id: m.id, kcal_share_pct: Math.round(100 / Math.max(1, def.length)) })),
  }
}

const pctSum = computed(() => form.value.meals.reduce((a, m) => a + (Number(m.kcal_share_pct) || 0), 0))
const unusedLibrary = computed(() => {
  const used = new Set(form.value.meals.map((m) => m.meal_type_id))
  return mealTypes.value.filter((mt) => !used.has(mt.id))
})

function moveMeal(idx: number, dir: -1 | 1) {
  const target = idx + dir
  if (target < 0 || target >= form.value.meals.length) return
  const arr = [...form.value.meals]
  ;[arr[idx], arr[target]] = [arr[target], arr[idx]]
  form.value.meals = arr
}

function removeMeal(idx: number) {
  form.value.meals.splice(idx, 1)
}

function addFromLib(mt: any) {
  form.value.meals.push({ meal_type_id: mt.id, kcal_share_pct: 0 })
}

async function save() {
  if (!form.value.name.trim()) {
    toast.error('نام الگو الزامی است.')
    return
  }
  if (pctSum.value !== 100) {
    toast.error('اول جمع سهم کالری وعده‌ها را ۱۰۰٪ کنید.')
    return
  }
  saving.value = true
  try {
    const payload = {
      name: form.value.name.trim(),
      description: form.value.description.trim() || null,
      is_active: form.value.is_active,
      meals: form.value.meals.map((m) => ({
        meal_type_id: m.meal_type_id,
        kcal_share_pct: Number(m.kcal_share_pct),
      })),
    }
    let savedId = form.value.id
    if (form.value.id) {
      await panelApi.patch(`/diet-templates/${form.value.id}`, payload)
    } else {
      const res = await panelApi.post('/diet-templates', payload)
      savedId = res.data.template?.id
    }
    toast.ok('الگو ذخیره شد.')
    await load(savedId)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

async function doDelete() {
  if (!form.value.id || form.value.active_clients_count > 0) return
  try {
    await panelApi.delete(`/diet-templates/${form.value.id}`)
    confirmDel.value = false
    toast.ok('الگو حذف شد.')
    selIdx.value = 0
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="dt-wrap">
    <div class="hdr-bar">
      <div>
        <span class="crumb">تنظیم برنامه</span>
        <h1 class="h1">الگوهای رژیم</h1>
        <span class="sub">هر الگو مشخص می‌کند مراجع چه وعده‌هایی و به چه ترتیبی در اپ ببیند. وعده‌ها از «تنظیمات › وعده‌ها» می‌آیند.</span>
      </div>
      <button type="button" class="btn pri" data-testid="new-diet-btn" @click="startNew">+ الگوی جدید</button>
    </div>

    <div class="layout">
      <section class="card list-col" aria-label="فهرست الگوها">
        <button
          v-for="(d, i) in templates"
          :key="d.id"
          type="button"
          class="dl"
          :class="{ on: selIdx === i }"
          @click="selectTemplate(i)"
        >
          <span class="dl-top">
            <b>{{ d.name }}</b>
            <span class="pill" :class="d.is_active ? 'green' : 'muted'">{{ d.is_active ? 'فعال' : 'غیرفعال' }}</span>
          </span>
          <span class="mc-row">
            <span v-for="(m, j) in d.meals || []" :key="j" class="mc">
              <i>{{ toFaDigits(j + 1) }}</i>{{ m.meal_type?.name || 'وعده' }}
            </span>
          </span>
          <span class="sub" style="font-size: 11px">
            {{ d.active_clients_count ? `${toFaDigits(d.active_clients_count)} مراجع فعال با این الگو` : 'هنوز به کسی داده نشده' }}
          </span>
        </button>
      </section>

      <section class="card edit-col" aria-labelledby="ed">
        <div class="ed-hdr">
          <h2 id="ed" class="h2">{{ form.id ? 'ویرایش الگو' : 'الگوی جدید' }}</h2>
          <div class="ed-r">
            <button type="button" class="toggle" @click="form.is_active = !form.is_active">
              <span class="sw" :class="{ on: form.is_active }" />
              {{ form.is_active ? 'فعال' : 'غیرفعال' }}
            </button>
            <button v-if="form.id" type="button" class="btn red sm" @click="confirmDel = true">حذف</button>
          </div>
        </div>

        <div class="g2">
          <label class="fld">نام الگو<input v-model="form.name" class="inp" data-testid="diet-name-input" /></label>
          <label class="fld">توضیح کوتاه برای کارشناس<input v-model="form.description" class="inp" /></label>
        </div>

        <div class="fld">
          <span class="row-between">
            <span>وعده‌ها به ترتیب نمایش در اپ</span>
            <span class="sub" style="font-size: 11px">سهم از کالری روزانه</span>
          </span>
          <div class="meals-col">
            <div v-for="(m, j) in form.meals" :key="`${m.meal_type_id}-${j}`" class="mrow">
              <span class="num">{{ toFaDigits(j + 1) }}</span>
              <span class="m-info">
                <b>{{ mealTypeById(m.meal_type_id)?.name || 'وعده' }}</b>
                <span class="sub" style="font-size: 11px">بازهٔ ثبت {{ windowText(mealTypeById(m.meal_type_id)) }}</span>
              </span>
              <span class="pct-wrap">
                <input v-model.number="m.kcal_share_pct" class="pct" type="number" min="0" max="100" />
                <span class="sub">٪</span>
              </span>
              <span class="sub" style="font-size: 11.5px; text-align: center">
                ≈ {{ formatNumber(Math.round((1400 * (Number(m.kcal_share_pct) || 0)) / 100)) }} کالری
              </span>
              <span class="m-acts">
                <button type="button" class="ib" :disabled="j === 0" aria-label="بالاتر" @click="moveMeal(j, -1)">↑</button>
                <button type="button" class="ib" :disabled="j === form.meals.length - 1" aria-label="پایین‌تر" @click="moveMeal(j, 1)">↓</button>
                <button type="button" class="ib x" aria-label="حذف" @click="removeMeal(j)">×</button>
              </span>
            </div>
          </div>

          <div class="split-wrap">
            <div class="split" aria-hidden="true">
              <span
                v-for="(m, j) in form.meals"
                :key="j"
                :style="{ flex: Math.max(1, Number(m.kcal_share_pct) || 0), background: COLS[j % COLS.length] }"
              />
            </div>
            <span class="sum-lbl" :style="{ color: pctSum === 100 ? '#14553f' : '#a4321f' }">
              {{ pctSum === 100 ? 'جمع سهم‌ها ۱۰۰٪ · مثال برای سقف ۱۴۰۰ کالری' : `جمع سهم‌ها ${toFaDigits(pctSum)}٪ است؛ باید ۱۰۰٪ شود` }}
            </span>
          </div>
        </div>

        <div class="fld">
          <span>افزودن وعده از کتابخانه</span>
          <div class="lib-row">
            <button v-for="mt in unusedLibrary" :key="mt.id" type="button" class="lib" @click="addFromLib(mt)">
              + {{ mt.name }} <span class="sub" style="font-size: 10.5px">{{ windowText(mt) }}</span>
            </button>
            <router-link to="/settings" class="lib solid">مدیریت وعده‌ها در تنظیمات ←</router-link>
          </div>
        </div>

        <div class="ed-foot">
          <span class="sub" style="font-size: 11.5px">تغییر الگو روی برنامه‌های فعال فقط از فردا اعمال می‌شود؛ ثبت‌های گذشته دست نمی‌خورند.</span>
          <button type="button" class="btn pri" :disabled="saving" data-testid="save-diet-btn" @click="save">
            {{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ الگو' }}
          </button>
        </div>
      </section>
    </div>

    <div v-if="confirmDel" class="modal-bg" @click.self="confirmDel = false">
      <div class="card modal-box">
        <b>الگوی «{{ form.name }}» حذف شود؟</b>
        <span class="sub" style="line-height: 1.9">
          {{
            form.active_clients_count > 0
              ? `${toFaDigits(form.active_clients_count)} مراجع الان با این الگو برنامه دارند. اول آن را غیرفعال کن تا به مراجع جدید داده نشود.`
              : 'این الگو به هیچ مراجعی داده نشده و حذفش برگشت‌پذیر نیست.'
          }}
        </span>
        <div class="modal-acts">
          <button type="button" class="btn red" style="flex: 1" :disabled="form.active_clients_count > 0" @click="doDelete">بله، حذف کن</button>
          <button type="button" class="btn gh" style="flex: 1" @click="confirmDel = false">انصراف</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.dt-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.list-col { flex: 1 1 340px; display: flex; flex-direction: column; gap: 8px; }
.edit-col { flex: 2 1 560px; display: flex; flex-direction: column; gap: 16px; }
.dl { width: 100%; text-align: right; border: 1px solid rgb(13 42 33 / 0.07); background: rgb(255 255 255 / 0.62); border-radius: 12px; padding: 14px; cursor: pointer; font-family: Vazirmatn, sans-serif; color: #0d2a21; display: flex; flex-direction: column; gap: 8px; }
.dl:hover { background: rgb(255 255 255 / 0.85); }
.dl.on { background: #ffffff; box-shadow: 0 0 0 1.5px #1b6e52; }
.dl-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.dl-top b { font-size: 14px; }
.mc-row { display: flex; flex-wrap: wrap; gap: 4px; }
.mc { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 800; padding: 4px 8px; border-radius: 6px; background: rgb(27 110 82 / 0.08); color: #14553f; }
.mc i { font-style: normal; width: 16px; height: 16px; border-radius: 4px; display: grid; place-items: center; background: #1b6e52; color: #ffffff; font-size: 10px; }
.pill { display: inline-flex; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; }
.pill.green { background: rgb(27 110 82 / 0.1); color: #14553f; }
.pill.muted { background: rgb(13 42 33 / 0.07); color: #5d6a63; }
.ed-hdr { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.ed-r { display: flex; gap: 10px; align-items: center; }
.g2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.fld { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.row-between { display: flex; justify-content: space-between; align-items: baseline; }
.inp { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.meals-col { display: flex; flex-direction: column; gap: 6px; }
.mrow { display: grid; grid-template-columns: 28px minmax(0, 1fr) 110px 90px auto; gap: 10px; align-items: center; padding: 10px 12px; border-radius: 10px; background: #ffffff; border: 1px solid rgb(13 42 33 / 0.08); }
.num { width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; font-weight: 900; font-size: 12.5px; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.m-info { display: flex; flex-direction: column; gap: 2px; }
.m-info b { font-size: 13.5px; }
.pct-wrap { display: flex; align-items: center; gap: 4px; }
.pct { height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); padding: 0 8px; font: 700 13px/1 Vazirmatn, sans-serif; width: 100%; text-align: center; outline: none; }
.m-acts { display: flex; gap: 4px; }
.ib { width: 30px; height: 30px; border-radius: 7px; border: 1px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.8); cursor: pointer; display: inline-grid; place-items: center; color: #34433c; font: 800 13px/1 Vazirmatn, sans-serif; }
.ib:disabled { opacity: 0.3; cursor: default; }
.ib.x { color: #a4321f; }
.split-wrap { display: flex; flex-direction: column; gap: 6px; margin-top: 4px; }
.split { display: flex; height: 12px; border-radius: 4px; overflow: hidden; gap: 2px; }
.sum-lbl { font-size: 12px; font-weight: 800; }
.lib-row { display: flex; flex-wrap: wrap; gap: 6px; }
.lib { display: inline-flex; align-items: center; gap: 6px; min-height: 34px; padding: 0 12px; border-radius: 9px; border: 1px dashed rgb(13 42 33 / 0.25); background: transparent; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #34433c; text-decoration: none; }
.lib.solid { border-style: solid; }
.lib:hover { border-color: #1b6e52; color: #0f4a37; background: rgb(27 110 82 / 0.06); }
.ed-foot { display: flex; gap: 8px; align-items: center; justify-content: space-between; flex-wrap: wrap; border-top: 1px solid rgb(13 42 33 / 0.08); padding-top: 14px; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 700 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; }
.btn.sm { min-height: 32px; padding: 0 10px; font-size: 11.5px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.red { color: #a4321f; background: rgb(200 65 47 / 0.08); border: 1px solid rgb(200 65 47 / 0.25); }
.modal-bg { position: fixed; inset: 0; z-index: 40; background: rgb(8 30 23 / 0.35); backdrop-filter: blur(4px); display: grid; place-items: center; padding: 20px; }
.modal-box { width: 400px; max-width: 100%; background: #ffffff; display: flex; flex-direction: column; gap: 12px; }
.modal-acts { display: flex; gap: 8px; }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .layout { flex-direction: column; }
  .list-col, .edit-col { flex: 1 1 auto; width: 100%; }
  .g2 { grid-template-columns: 1fr; }
  .mrow {
    grid-template-columns: 28px minmax(0, 1fr) auto;
    grid-template-areas:
      "num info acts"
      "num pct acts";
  }
  .mrow > :nth-child(1) { grid-area: num; }
  .mrow > :nth-child(2) { grid-area: info; }
  .mrow > :nth-child(3) { grid-area: pct; }
  .mrow > :nth-child(4),
  .mrow > :nth-child(5) { grid-area: acts; align-self: center; }
  .inp, .pct { font-size: 16px; height: 44px; }
  .ed-foot { flex-direction: column; align-items: stretch; }
  .ed-foot .btn { width: 100%; min-height: 44px; }
  .btn { min-height: 44px; }
  .modal-box { width: 100%; }
  .ib { width: 40px; height: 40px; }
}
</style>
