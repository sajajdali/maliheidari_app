<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { ClientAvatar, formatJalaliShort, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const loading = ref(true)
const rows = ref<any[]>([])
const counts = ref({ new: 0, seen: 0, done: 0 })
const status = ref<'all' | 'new' | 'seen' | 'done'>('new')
const type = ref<'all' | 'support' | 'appointment'>('all')

async function load() {
  loading.value = true
  try {
    const params: Record<string, string> = {}
    if (status.value !== 'all') params.status = status.value
    if (type.value !== 'all') params.type = type.value
    const { data } = await panelApi.get('/contact-requests', { params })
    rows.value = data.requests || []
    counts.value = data.counts || counts.value
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(load)

const titleHint = computed(() => {
  const n = counts.value.new || 0
  return n > 0 ? `${toFaDigits(n)} درخواست جدید` : 'درخواست‌های تماس و نوبت'
})

async function setStatus(row: any, next: 'seen' | 'done' | 'new') {
  try {
    const { data } = await panelApi.patch(`/contact-requests/${row.id}`, { status: next })
    const updated = data.request
    const idx = rows.value.findIndex((r) => r.id === row.id)
    if (idx >= 0) {
      if (status.value !== 'all' && updated.status !== status.value) rows.value.splice(idx, 1)
      else rows.value[idx] = updated
    }
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

function typeLabel(t: string) {
  return t === 'appointment' ? 'رزرو نوبت' : 'پشتیبانی'
}

function sourceLabel(s: string | null) {
  if (s === 'new_user') return 'کاربر جدید'
  if (s === 'main') return 'صفحهٔ ورود'
  if (s === 'profile') return 'پروفایل'
  return s || '—'
}
</script>

<template>
  <div class="wrap">
    <header class="top up">
      <div>
        <span class="crumb">مراجعان</span>
        <h1>درخواست‌های تماس</h1>
      </div>
      <span class="sub">{{ titleHint }}</span>
    </header>

    <section class="card up">
      <div class="filters">
        <div class="tabs" role="tablist" aria-label="وضعیت">
          <button type="button" :class="{ on: status === 'all' }" @click="status = 'all'; load()">همه</button>
          <button type="button" :class="{ on: status === 'new' }" @click="status = 'new'; load()">
            جدید <em v-if="counts.new">{{ toFaDigits(counts.new) }}</em>
          </button>
          <button type="button" :class="{ on: status === 'seen' }" @click="status = 'seen'; load()">دیده‌شده</button>
          <button type="button" :class="{ on: status === 'done' }" @click="status = 'done'; load()">انجام‌شده</button>
        </div>
        <div class="tabs soft" role="tablist" aria-label="نوع">
          <button type="button" :class="{ on: type === 'all' }" @click="type = 'all'; load()">همه انواع</button>
          <button type="button" :class="{ on: type === 'support' }" @click="type = 'support'; load()">پشتیبانی</button>
          <button type="button" :class="{ on: type === 'appointment' }" @click="type = 'appointment'; load()">نوبت</button>
        </div>
      </div>

      <div v-if="loading" class="empty">در حال بارگذاری…</div>
      <div v-else-if="!rows.length" class="empty">درخواستی در این فیلتر نیست.</div>

      <ul v-else class="list">
        <li v-for="r in rows" :key="r.id" class="row" :class="{ fresh: r.status === 'new' }">
          <ClientAvatar
            :name="r.client?.full_name || r.mobile || 'مهمان'"
            :src="r.client?.avatar_url"
            :size="44"
          />
          <div class="body">
            <div class="line1">
              <b>{{ r.client?.full_name || 'مهمان اپ' }}</b>
              <span class="pill" :class="r.type">{{ typeLabel(r.type) }}</span>
              <span v-if="r.status === 'new'" class="dot">جدید</span>
            </div>
            <div class="line2">
              <span dir="ltr">{{ toFaDigits(r.mobile || r.client?.mobile || '—') }}</span>
              <span class="sep">·</span>
              <span>{{ sourceLabel(r.source) }}</span>
              <template v-if="r.phone_tapped">
                <span class="sep">·</span>
                <span>شمارهٔ زده‌شده: <b dir="ltr">{{ toFaDigits(r.phone_tapped) }}</b>
                  <template v-if="r.phone_label"> ({{ r.phone_label }})</template>
                </span>
              </template>
            </div>
            <div class="line3">{{ formatJalaliShort(r.created_at) }}</div>
          </div>
          <div class="acts">
            <button v-if="r.status === 'new'" type="button" class="btn gh" @click="setStatus(r, 'seen')">مشاهده شد</button>
            <button v-if="r.status !== 'done'" type="button" class="btn pri" @click="setStatus(r, 'done')">انجام شد</button>
            <button v-else type="button" class="btn gh" @click="setStatus(r, 'new')">بازگشت به جدید</button>
            <a v-if="r.mobile || r.client?.mobile" class="btn gh" :href="`tel:${r.mobile || r.client?.mobile}`">تماس</a>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.wrap { display: flex; flex-direction: column; gap: 16px; }
.top { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; padding-bottom: 12px; border-bottom: 1px solid rgb(13 42 33 / 0.08); }
.top h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.sub { font-size: 12.5px; font-weight: 700; color: #5d6a63; }
.card { border-radius: 14px; padding: 16px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.filters { display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px; }
.tabs { display: flex; flex-wrap: wrap; gap: 6px; }
.tabs button { min-height: 36px; padding: 0 12px; border: 0; border-radius: 9px; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: rgb(13 42 33 / 0.06); }
.tabs button.on { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.tabs.soft button.on { color: #0d2a21; background: rgb(201 162 90 / 0.28); }
.tabs em { font-style: normal; margin-right: 4px; padding: 2px 7px; border-radius: 999px; background: rgb(255 255 255 / 0.22); }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.row { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; padding: 12px; border-radius: 14px; background: rgb(255 255 255 / 0.7); border: 1px solid rgb(13 42 33 / 0.06); }
.row.fresh { box-shadow: 0 0 0 2px rgb(201 162 90 / 0.35); }
.body { flex: 1 1 220px; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.line1 { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.line1 b { font-size: 14.5px; font-weight: 900; color: #0d2a21; }
.pill { font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 7px; background: rgb(27 110 82 / 0.1); color: #0f4a37; }
.pill.appointment { background: rgb(201 162 90 / 0.2); color: #7a5a22; }
.dot { font-size: 11px; font-weight: 900; color: #8a6a32; }
.line2, .line3 { font-size: 12px; font-weight: 600; color: #5d6a63; }
.sep { opacity: 0.5; margin: 0 4px; }
.acts { display: flex; flex-wrap: wrap; gap: 6px; }
.btn { min-height: 36px; padding: 0 12px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.85); border: 1px solid rgb(13 42 33 / 0.1); }
.empty { padding: 28px 12px; text-align: center; font-size: 13px; font-weight: 700; color: #6a776f; }
.up { animation: up 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes up { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
@media (max-width: 700px) {
  .acts { width: 100%; }
  .acts .btn { flex: 1; }
}
</style>
