<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatNumber, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const packages = ref<any[]>([])
const selIdx = ref(0)
const confirmDel = ref(false)
const saving = ref(false)

const form = reactive({
  id: null as number | null,
  name: '',
  duration_value: 1,
  duration_unit: 'month' as 'month' | 'day',
  price_toman: '',
  discount_price_toman: '',
  note: '',
  is_active: true,
  is_popular: false,
  show_in_renew: true,
})

function selectPkg(i: number) {
  selIdx.value = i
  const p = packages.value[i]
  if (!p) return
  form.id = p.id
  form.name = p.name || ''
  form.duration_value = Number(p.duration_value || 1)
  form.duration_unit = p.duration_unit === 'day' ? 'day' : 'month'
  form.price_toman = String(p.price_toman ?? '')
  form.discount_price_toman = p.discount_price_toman ? String(p.discount_price_toman) : ''
  form.note = p.note || ''
  form.is_active = p.is_active !== false
  form.is_popular = !!p.is_popular
  form.show_in_renew = p.show_in_renew !== false
}

async function load(keepId?: number | null) {
  try {
    const { data } = await panelApi.get('/packages')
    packages.value = data.packages || []
    if (packages.value.length) {
      const idx = keepId ? Math.max(0, packages.value.findIndex((p) => p.id === keepId)) : Math.min(selIdx.value, packages.value.length - 1)
      selectPkg(idx)
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(() => load())

function startNew() {
  selIdx.value = -1
  form.id = null
  form.name = ''
  form.duration_value = 1
  form.duration_unit = 'month'
  form.price_toman = ''
  form.discount_price_toman = ''
  form.note = ''
  form.is_active = true
  form.is_popular = false
  form.show_in_renew = true
}

const activeCards = computed(() => packages.value.filter((p) => p.is_active !== false))

function durLabel(p: any) {
  const n = p.duration_value || Math.max(1, Math.round((p.duration_days || 30) / 30))
  const unit = p.duration_unit === 'day' ? 'روز' : 'ماه'
  return `${toFaDigits(n)} ${unit} · ${toFaDigits(p.duration_days || (unit === 'ماه' ? n * 30 : n))} روز دسترسی`
}

async function toggleActive(p: any, i: number) {
  try {
    const next = !p.is_active
    await panelApi.patch(`/packages/${p.id}`, { is_active: next })
    p.is_active = next
    if (selIdx.value === i) form.is_active = next
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function save() {
  if (!form.name.trim() || !form.price_toman) {
    toast.error('نام و قیمت بسته لازم است.')
    return
  }
  saving.value = true
  try {
    const payload = {
      name: form.name.trim(),
      duration_value: Number(form.duration_value) || 1,
      duration_unit: form.duration_unit,
      price_toman: Number(String(form.price_toman).replace(/\D/g, '')),
      discount_price_toman: form.discount_price_toman ? Number(String(form.discount_price_toman).replace(/\D/g, '')) : null,
      note: form.note.trim() || null,
      is_active: form.is_active,
      is_popular: form.is_popular,
      show_in_renew: form.show_in_renew,
    }
    let id = form.id
    if (form.id) {
      await panelApi.patch(`/packages/${form.id}`, payload)
    } else {
      const res = await panelApi.post('/packages', payload)
      id = res.data.package?.id
    }
    toast.ok('بسته ذخیره شد.')
    await load(id)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

async function doDelete() {
  if (!form.id) return
  try {
    await panelApi.delete(`/packages/${form.id}`)
    confirmDel.value = false
    toast.ok('بسته حذف شد.')
    selIdx.value = 0
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="pk-wrap">
    <div class="hdr-bar">
      <div>
        <span class="crumb">تنظیم برنامه</span>
        <h1 class="h1">بسته‌ها</h1>
        <span class="sub">بسته‌های فعال در صفحهٔ «فعال‌سازی برنامه» و صفحهٔ تمدید اپ نمایش داده می‌شوند.</span>
      </div>
      <button type="button" class="btn pri" data-testid="new-package-btn" @click="startNew">+ بستهٔ جدید</button>
    </div>

    <div class="cards-grid up">
      <div v-for="p in activeCards" :key="p.id" class="pk" :class="{ hl: p.is_popular }">
        <div class="pk-top">
          <b>{{ p.name }}</b>
          <span v-if="p.is_popular" class="pill gold-tag">پرفروش</span>
        </div>
        <span class="sub">{{ durLabel(p) }}</span>
        <div>
          <s v-if="p.discount_price_toman" class="sub" style="font-size: 12px; margin-left: 6px">{{ formatNumber(p.price_toman) }}</s>
          <span class="price">{{ formatNumber(p.discount_price_toman || p.price_toman) }}</span>
          <span class="cur"> تومان</span>
        </div>
        <span class="sub" style="font-size: 11.5px">{{ toFaDigits(p.sales_30d || 0) }} فروش در ۳۰ روز گذشته</span>
      </div>
    </div>

    <div class="layout">
      <section class="card tbl-col">
        <h2 class="h2" style="padding: 12px 12px 4px">همهٔ بسته‌ها</h2>
        <div class="tbl-scroll">
          <table>
            <thead>
              <tr>
                <th>نام</th>
                <th>مدت</th>
                <th>قیمت</th>
                <th>قیمت با تخفیف</th>
                <th>فروش ۳۰ روز</th>
                <th>وضعیت</th>
                <th />
              </tr>
            </thead>
            <tbody>
              <tr v-for="(p, i) in packages" :key="p.id" :style="{ background: i === selIdx ? 'rgb(27 110 82 / 0.06)' : 'transparent' }">
                <td><b>{{ p.name }}</b></td>
                <td>{{ durLabel(p).split(' · ')[0] }}</td>
                <td>{{ formatNumber(p.price_toman) }}</td>
                <td>{{ p.discount_price_toman ? formatNumber(p.discount_price_toman) : '—' }}</td>
                <td>{{ toFaDigits(p.sales_30d || 0) }}</td>
                <td>
                  <button type="button" class="toggle" @click="toggleActive(p, i)">
                    <span class="sw" :class="{ on: p.is_active !== false }" />
                    {{ p.is_active !== false ? 'فعال' : 'غیرفعال' }}
                  </button>
                </td>
                <td><button type="button" class="btn gh sm" @click="selectPkg(i)">ویرایش</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="card form-col">
        <div class="form-hdr">
          <h2 class="h2">{{ form.id ? 'ویرایش بسته' : 'بستهٔ جدید' }}</h2>
          <button v-if="form.id" type="button" class="btn red sm" @click="confirmDel = true">حذف</button>
        </div>
        <label class="fld">نام بسته<input v-model="form.name" class="inp" data-testid="pkg-name-input" /></label>
        <div class="g2">
          <label class="fld">مدت<input v-model.number="form.duration_value" type="number" min="1" class="inp" /></label>
          <label class="fld">
            واحد
            <select v-model="form.duration_unit" class="sel">
              <option value="month">ماه</option>
              <option value="day">روز</option>
            </select>
          </label>
        </div>
        <label class="fld">قیمت (تومان)<input v-model="form.price_toman" class="inp" inputmode="numeric" dir="ltr" style="text-align: right" data-testid="pkg-price-input" /></label>
        <label class="fld">قیمت با تخفیف (اختیاری)<input v-model="form.discount_price_toman" class="inp" inputmode="numeric" dir="ltr" style="text-align: right" placeholder="خالی = بدون تخفیف" /></label>
        <label class="fld">توضیح در صفحهٔ تمدید<input v-model="form.note" class="inp" /></label>
        <div class="sw-box">
          <button type="button" class="toggle" @click="form.is_active = !form.is_active"><span class="sw" :class="{ on: form.is_active }" />فعال و قابل انتخاب</button>
          <button type="button" class="toggle" @click="form.is_popular = !form.is_popular"><span class="sw" :class="{ on: form.is_popular }" />برچسب «پرفروش» در اپ</button>
          <button type="button" class="toggle" @click="form.show_in_renew = !form.show_in_renew"><span class="sw" :class="{ on: form.show_in_renew }" />در صفحهٔ تمدید اپ نمایش داده شود</button>
        </div>
        <button type="button" class="btn pri" :disabled="saving" data-testid="save-pkg-btn" @click="save">
          {{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ بسته' }}
        </button>
        <span class="sub" style="font-size: 11px; line-height: 1.8">تغییر قیمت روی برنامه‌های فعال اثری ندارد؛ فقط خریدهای بعدی با قیمت جدید ثبت می‌شوند.</span>
      </section>
    </div>

    <div v-if="confirmDel" class="modal-bg" @click.self="confirmDel = false">
      <div class="card modal-box">
        <b>بستهٔ «{{ form.name }}» حذف شود؟</b>
        <span class="sub" style="line-height: 1.9">سوابق خرید قبلی حفظ می‌شود ولی این بسته دیگر قابل انتخاب نیست.</span>
        <div class="modal-acts">
          <button type="button" class="btn red" style="flex: 1" @click="doDelete">بله، حذف کن</button>
          <button type="button" class="btn gh" style="flex: 1" @click="confirmDel = false">انصراف</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pk-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.cards-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
.pk { display: flex; flex-direction: column; gap: 10px; padding: 18px; border-radius: 14px; background: linear-gradient(160deg, rgb(255 255 255 / 0.8), rgb(255 255 255 / 0.55)); border: 1px solid rgb(255 255 255 / 0.8); box-shadow: 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.pk.hl { background: linear-gradient(160deg, #134b39, #0b3a2b); color: #ffffff; border-color: rgb(227 200 138 / 0.35); }
.pk.hl .sub { color: rgb(255 255 255 / 0.7); }
.pk-top { display: flex; justify-content: space-between; align-items: center; }
.pk-top b { font-size: 15px; }
.pill.gold-tag { font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; background: #e3c88a; color: #2a1f0c; }
.price { font-size: 24px; font-weight: 900; }
.cur { font-size: 12px; font-weight: 700; opacity: 0.7; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.tbl-col { flex: 2 1 600px; padding: 6px 6px 10px; }
.form-col { flex: 1 1 340px; display: flex; flex-direction: column; gap: 12px; }
.form-hdr { display: flex; justify-content: space-between; align-items: center; }
.tbl-scroll { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { text-align: right; font-size: 11.5px; font-weight: 800; color: #6a776f; padding: 10px 12px; border-bottom: 1px solid rgb(13 42 33 / 0.1); white-space: nowrap; }
td { padding: 12px; border-bottom: 1px solid rgb(13 42 33 / 0.06); vertical-align: middle; }
.g2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.fld { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.inp, .sel { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.sw-box { display: flex; flex-direction: column; gap: 10px; padding: 12px; border-radius: 10px; background: rgb(13 42 33 / 0.04); }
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
  .cards-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .layout { flex-direction: column; }
  .tbl-col, .form-col { flex: 1 1 auto; width: 100%; }
  .tbl-scroll { -webkit-overflow-scrolling: touch; }
  table { min-width: 640px; }
  .g2 { grid-template-columns: 1fr; }
  .inp, .sel { font-size: 16px; height: 44px; }
  .btn { min-height: 44px; }
  .modal-box { width: 100%; }
}
</style>
