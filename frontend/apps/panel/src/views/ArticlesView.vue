<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, formatNumber, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const toast = usePanelToastStore()
const articles = ref<any[]>([])
const categories = ref<any[]>([])
const featuredToday = ref<any>(null)
const featuredTomorrow = ref<any>(null)

const catFilter = ref<number | 'all'>('all')
const kindFilter = ref<'all' | 'text' | 'video'>('all')
const statusFilter = ref<'all' | 'published' | 'scheduled' | 'draft'>('all')
const q = ref('')
const newCatName = ref('')
const delTarget = ref<any>(null)

const GR = [
  'linear-gradient(150deg,#2a6a52,#0f3a2c)',
  'linear-gradient(150deg,#b48a45,#6d4f1f)',
  'linear-gradient(150deg,#3f6f8f,#1d3a4f)',
  'linear-gradient(150deg,#8a5a9a,#45264f)',
  'linear-gradient(150deg,#6d7b3a,#373f1a)',
  'linear-gradient(150deg,#a14a64,#4f1f2f)',
]

const todayShort = formatJalaliShort(new Date().toISOString().slice(0, 10))

async function load() {
  try {
    const { data } = await panelApi.get('/articles')
    articles.value = data.articles || []
    categories.value = data.categories || []
    featuredToday.value = data.featured_today || null
    featuredTomorrow.value = data.featured_tomorrow || null
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)

const filtered = computed(() => {
  return articles.value.filter((a) => {
    if (catFilter.value !== 'all' && a.category_id !== catFilter.value) return false
    if (kindFilter.value !== 'all' && (a.kind || 'text') !== kindFilter.value) return false
    if (statusFilter.value !== 'all' && a.status !== statusFilter.value) return false
    if (q.value.trim() && !String(a.title || '').includes(q.value.trim())) return false
    return true
  })
})

const mustArticle = computed(() => {
  return articles.value.find((a) => a.featured_today || a.id === featuredToday.value?.article_id) || articles.value[0] || null
})

function statusMeta(st: string) {
  if (st === 'published') return { t: 'منتشرشده', bg: 'rgb(27 110 82 / 0.1)', fg: '#14553f' }
  if (st === 'scheduled') return { t: 'زمان‌بندی‌شده', bg: 'rgb(201 162 90 / 0.2)', fg: '#7a5a22' }
  return { t: 'پیش‌نویس', bg: 'rgb(13 42 33 / 0.07)', fg: '#5d6a63' }
}

async function addCategory() {
  if (!newCatName.value.trim()) return
  try {
    await panelApi.post('/article-categories', { name: newCatName.value.trim() })
    newCatName.value = ''
    toast.ok('دسته‌بندی اضافه شد.')
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function toggleFeature(a: any) {
  if (a.status !== 'published') {
    toast.error('فقط مطلب منتشرشده می‌تواند خواندنی امروز باشد.')
    return
  }
  try {
    await panelApi.post(`/articles/${a.id}/feature`)
    toast.ok(`«${a.title}» خواندنی امروز شد.`)
    await load()
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function doDelete() {
  if (!delTarget.value) return
  try {
    await panelApi.delete(`/articles/${delTarget.value.id}`)
    articles.value = articles.value.filter((x) => x.id !== delTarget.value.id)
    delTarget.value = null
    toast.ok('مطلب حذف شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="art-wrap">
    <div class="hdr-bar">
      <div>
        <span class="crumb">محتوا</span>
        <h1 class="h1">مقاله‌ها و ویدئوها</h1>
        <span class="sub">محتوایی که مراجع در بخش «مجله» اپ می‌بیند. یکی را «خواندنی امروز» کن تا در خانهٔ اپ بیاید.</span>
      </div>
      <router-link to="/articles/new" class="btn pri" data-testid="new-article-btn">+ مطلب جدید</router-link>
    </div>

    <div v-if="mustArticle" class="must up" role="region" aria-label="خواندنی امروز">
      <span class="must-star" aria-hidden="true">★</span>
      <div class="must-mid">
        <span class="must-lbl">خواندنی امروز · {{ todayShort }}</span>
        <b>{{ mustArticle.title }}</b>
        <span class="must-sub">{{ mustArticle.category?.name || 'مجله' }} · {{ formatNumber(mustArticle.views_count || 0) }} بازدید · {{ mustArticle.kind === 'video' ? 'ویدئو' : 'مقاله' }}</span>
      </div>
      <span class="must-tom">برای فردا: <b>{{ featuredTomorrow?.article?.title || 'انتخاب نشده' }}</b></span>
    </div>

    <div class="layout">
      <aside class="card cat-col" aria-label="دسته‌بندی‌ها">
        <b class="cat-title">دسته‌بندی‌ها</b>
        <button type="button" class="cat" :class="{ on: catFilter === 'all' }" @click="catFilter = 'all'">
          <span>همه</span><span class="n">{{ toFaDigits(articles.length) }}</span>
        </button>
        <button v-for="c in categories" :key="c.id" type="button" class="cat" :class="{ on: catFilter === c.id }" @click="catFilter = c.id">
          <span>{{ c.name }}</span><span class="n">{{ toFaDigits(c.articles_count ?? 0) }}</span>
        </button>
        <div class="add-cat">
          <input v-model="newCatName" class="inp sm-in" placeholder="دستهٔ جدید" />
          <button type="button" class="btn gh sm" @click="addCategory">افزودن</button>
        </div>
      </aside>

      <section class="card list-col" aria-label="فهرست مطالب">
        <div class="ctrl-row">
          <div class="tabs">
            <button type="button" :class="{ on: kindFilter === 'all' }" @click="kindFilter = 'all'">همه</button>
            <button type="button" :class="{ on: kindFilter === 'text' }" @click="kindFilter = 'text'">مقاله</button>
            <button type="button" :class="{ on: kindFilter === 'video' }" @click="kindFilter = 'video'">ویدئو</button>
          </div>
          <div class="tabs">
            <button type="button" :class="{ on: statusFilter === 'all' }" @click="statusFilter = 'all'">همه</button>
            <button type="button" :class="{ on: statusFilter === 'published' }" @click="statusFilter = 'published'">منتشرشده</button>
            <button type="button" :class="{ on: statusFilter === 'scheduled' }" @click="statusFilter = 'scheduled'">زمان‌بندی</button>
            <button type="button" :class="{ on: statusFilter === 'draft' }" @click="statusFilter = 'draft'">پیش‌نویس</button>
          </div>
          <input v-model="q" class="inp search-in" placeholder="جستجو در عنوان…" />
        </div>

        <div v-for="(a, idx) in filtered" :key="a.id" class="ar">
          <span class="cov" :style="{ background: a.cover_url ? `url(${a.cover_url}) center/cover` : GR[idx % GR.length] }">
            <template v-if="a.kind === 'video'">
              <span class="play"><svg width="12" height="12" viewBox="0 0 24 24" fill="#0f4a37"><path d="M7 4v16l13-8z" /></svg></span>
            </template>
            <template v-else-if="!a.cover_url">
              <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="rgb(255 255 255 / 0.85)" stroke-width="1.8" stroke-linecap="round"><path d="M4 5h11a3 3 0 0 1 3 3v11H7a3 3 0 0 1-3-3zM8 9h6M8 13h6" /></svg>
            </template>
          </span>
          <div class="ar-mid">
            <router-link :to="`/articles/${a.id}`" class="ar-title">{{ a.title }}</router-link>
            <span class="ar-meta">
              <span class="pill muted">{{ a.category?.name || 'عمومی' }}</span>
              <span class="pill" :style="{ background: statusMeta(a.status).bg, color: statusMeta(a.status).fg }">{{ statusMeta(a.status).t }}</span>
              <span class="sub" style="font-size: 11px">
                {{ a.kind === 'video' ? 'ویدئو' : 'مقاله' }}
                <template v-if="a.published_at"> · {{ formatJalaliShort(a.published_at) }}</template>
                <template v-if="a.views_count"> · {{ formatNumber(a.views_count) }} بازدید</template>
              </span>
            </span>
          </div>
          <button type="button" class="star" :class="{ on: a.featured_today }" title="خواندنی امروز" @click="toggleFeature(a)">★</button>
          <router-link :to="`/articles/${a.id}`" class="btn gh sm">ویرایش</router-link>
          <button type="button" class="btn red sm" @click="delTarget = a">حذف</button>
        </div>

        <span v-if="!filtered.length" class="sub" style="text-align: center; padding: 24px">مطلبی با این فیلتر نیست</span>
      </section>
    </div>

    <div v-if="delTarget" class="modal-bg" @click.self="delTarget = null">
      <div class="card modal-box">
        <b>«{{ delTarget.title }}» حذف شود؟</b>
        <span class="sub" style="line-height: 1.9">از مجلهٔ اپ برداشته می‌شود و قابل برگشت نیست.</span>
        <div class="modal-acts">
          <button type="button" class="btn red" style="flex: 1" @click="doDelete">بله، حذف کن</button>
          <button type="button" class="btn gh" style="flex: 1" @click="delTarget = null">انصراف</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.art-wrap { display: flex; flex-direction: column; gap: 16px; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.must { display: flex; gap: 14px; align-items: center; padding: 14px 16px; border-radius: 14px; color: #ffffff; background: linear-gradient(160deg, #134b39, #0b3a2b); border: 1px solid rgb(227 200 138 / 0.3); }
.must-star { font-size: 26px; color: #e3c88a; }
.must-mid { flex: 1; display: flex; flex-direction: column; gap: 3px; }
.must-lbl { font-size: 11.5px; font-weight: 800; color: #e3c88a; }
.must-mid b { font-size: 15px; }
.must-sub { font-size: 11.5px; color: rgb(255 255 255 / 0.7); }
.must-tom { font-size: 12px; font-weight: 700; color: rgb(255 255 255 / 0.75); }
.must-tom b { color: #ffffff; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.cat-col { flex: 0 0 250px; display: flex; flex-direction: column; gap: 4px; padding: 12px; }
.cat-title { font-size: 13px; padding: 4px 8px 8px; }
.cat { display: flex; align-items: center; justify-content: space-between; gap: 8px; width: 100%; min-height: 38px; padding: 0 10px; border-radius: 9px; border: 0; background: transparent; cursor: pointer; font: 700 13px/1 Vazirmatn, sans-serif; color: #34433c; text-align: right; }
.cat:hover { background: rgb(255 255 255 / 0.6); }
.cat.on { background: #ffffff; color: #0d2a21; font-weight: 900; box-shadow: 0 0 0 1.5px rgb(27 110 82 / 0.4); }
.cat .n { font-size: 11px; font-weight: 800; color: #6a776f; background: rgb(13 42 33 / 0.06); border-radius: 5px; padding: 2px 7px; }
.add-cat { display: flex; gap: 6px; margin-top: 8px; padding-top: 10px; border-top: 1px solid rgb(13 42 33 / 0.07); }
.list-col { flex: 1 1 640px; display: flex; flex-direction: column; gap: 12px; }
.ctrl-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; }
.tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { min-height: 34px; padding: 0 13px; border: 0; border-radius: 7px; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.inp { height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.sm-in { height: 36px; width: 100%; }
.search-in { max-width: 220px; }
.ar { display: flex; align-items: center; gap: 14px; padding: 12px; border-radius: 12px; border: 1px solid rgb(13 42 33 / 0.06); background: rgb(255 255 255 / 0.6); }
.ar:hover { background: #ffffff; }
.cov { width: 96px; height: 64px; border-radius: 9px; flex: 0 0 auto; position: relative; overflow: hidden; display: grid; place-items: center; color: #ffffff; }
.play { width: 26px; height: 26px; border-radius: 50%; background: rgb(255 255 255 / 0.9); display: grid; place-items: center; }
.ar-mid { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 5px; }
.ar-title { font-size: 14px; font-weight: 800; color: inherit; text-decoration: none; }
.ar-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.pill { display: inline-flex; font-size: 11.5px; font-weight: 800; padding: 4px 9px; border-radius: 6px; }
.pill.muted { background: rgb(13 42 33 / 0.06); color: #34433c; }
.star { border: 0; background: none; cursor: pointer; font-size: 20px; line-height: 1; color: #c3cbc6; padding: 4px; }
.star.on { color: #c9a25a; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.sm { min-height: 32px; padding: 0 10px; font-size: 11.5px; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.red { color: #a4321f; background: rgb(200 65 47 / 0.08); border: 1px solid rgb(200 65 47 / 0.25); }
.modal-bg { position: fixed; inset: 0; z-index: 40; background: rgb(8 30 23 / 0.35); backdrop-filter: blur(4px); display: grid; place-items: center; padding: 20px; }
.modal-box { width: 400px; max-width: 100%; background: #ffffff; display: flex; flex-direction: column; gap: 12px; }
.modal-acts { display: flex; gap: 8px; }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .must { flex-wrap: wrap; }
  .must-tom { width: 100%; }
  .layout { flex-direction: column; }
  .cat-col { flex: 1 1 auto; width: 100%; max-height: none; }
  .cat { min-height: 44px; }
  .list-col { flex: 1 1 auto; width: 100%; }
  .ctrl-row { flex-direction: column; align-items: stretch; }
  .tabs { width: 100%; overflow-x: auto; flex-wrap: nowrap; }
  .tabs button { flex: 0 0 auto; min-height: 40px; }
  .search-in { max-width: none; width: 100%; font-size: 16px; }
  .inp { font-size: 16px; width: 100%; }
  .ar { flex-wrap: wrap; gap: 10px; }
  .cov { width: 100%; height: 140px; }
  .ar > .btn, .ar > .star { min-height: 40px; }
  .modal-box { width: 100%; }
}
</style>
