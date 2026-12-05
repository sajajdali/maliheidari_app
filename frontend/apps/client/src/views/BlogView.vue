<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import { goAppBack } from '../utils/navigation'

const router = useRouter()
const toast = useClientToastStore()

const loading = ref(true)
const articles = ref<any[]>([])
const categories = ref<any[]>([])
const selectedType = ref<'all' | 'article' | 'video'>('all')
const selectedCat = ref<number | null>(null)
const showSearch = ref(false)
const query = ref('')

const PALETTE = [
  { bg: 'rgb(27 110 82 / 0.10)', fg: '#14553f', icon: 'M12 3c3.6 0 6.5 5.2 6.5 10.2a6.5 6.5 0 0 1-13 0C5.5 8.2 8.4 3 12 3z' },
  { bg: 'rgb(201 162 90 / 0.16)', fg: '#7a5a22', icon: 'M4 10h16v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4zM2 10h20M9 6c0-1 1-2 3-2s3 1 3 2' },
  { bg: 'rgb(196 109 85 / 0.12)', fg: '#8f3f2a', icon: 'M4 20V8l8-4 8 4v12M9 20v-5h6v5M12 8v4M10 10h4' },
  { bg: 'rgb(217 166 43 / 0.16)', fg: '#7a5410', icon: 'M13 4.5a1.5 1.5 0 1 0 0-.01M10 21l2-6 3 3v3M8 12l3-4 3 2 3 1M12 8l-1 5' },
  { bg: 'rgb(90 110 170 / 0.12)', fg: '#3d4f86', icon: 'M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z' },
  { bg: 'rgb(140 100 160 / 0.12)', fg: '#5e3f73', icon: 'M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z' },
]

async function load() {
  loading.value = true
  try {
    const { data } = await clientApi.get('/articles')
    articles.value = data.articles || []
    categories.value = data.categories || []
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

onMounted(load)

const filteredByTypeAndSearch = computed(() => {
  const q = query.value.trim().toLowerCase()
  return articles.value.filter((a) => {
    const isVideo = a.kind === 'video' || a.type === 'video' || Boolean(a.video_url)
    if (selectedType.value === 'video' && !isVideo) return false
    if (selectedType.value === 'article' && isVideo) return false
    if (q && !String(a.title || '').toLowerCase().includes(q) && !String(a.summary || '').toLowerCase().includes(q)) return false
    return true
  })
})

const featured = computed(() => {
  if (selectedCat.value || query.value.trim() || selectedType.value === 'video') return null
  return articles.value.find((a) => a.featured_today) || articles.value[0] || null
})

const catTiles = computed(() => {
  return categories.value.map((c, idx) => {
    const style = PALETTE[idx % PALETTE.length]
    const count = filteredByTypeAndSearch.value.filter((a) => a.category?.id === c.id || a.category_id === c.id).length
    return { ...c, ...style, count }
  })
})

const groups = computed(() => {
  const cats = selectedCat.value ? catTiles.value.filter((c) => c.id === selectedCat.value) : catTiles.value
  const res = cats
    .map((c) => {
      const posts = filteredByTypeAndSearch.value.filter((a) => a.category?.id === c.id || a.category_id === c.id)
      return { ...c, posts }
    })
    .filter((g) => g.posts.length > 0)

  const uncat = filteredByTypeAndSearch.value.filter((a) => !a.category && !a.category_id)
  if (!selectedCat.value && uncat.length) {
    res.push({ id: 0, name: 'سایر مطالب', name_fa: 'سایر مطالب', fg: '#14553f', bg: 'rgb(27 110 82 / 0.1)', icon: PALETTE[0].icon, count: uncat.length, posts: uncat })
  }
  return res
})
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <div class="scroll-wrap">
        <header class="hdr">
          <button type="button" class="icon-btn" aria-label="بازگشت به خانه" @click="goAppBack(router, '/home')">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M9 6l6 6-6 6" />
            </svg>
          </button>
          <h1>مقاله‌ها و ویدئوها</h1>
          <button type="button" class="icon-btn" aria-label="جست‌وجو" @click="showSearch = !showSearch">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
              <circle cx="11" cy="11" r="7" />
              <path d="m20 20-3.5-3.5" />
            </svg>
          </button>
        </header>

        <input v-if="showSearch" v-model="query" class="search-in" placeholder="جست‌وجو در عنوان مقاله‌ها…" />

        <!-- type tabs -->
        <div class="seg" role="group" aria-label="نوع محتوا">
          <button type="button" :class="{ on: selectedType === 'all' }" @click="selectedType = 'all'">همه</button>
          <button type="button" :class="{ on: selectedType === 'article' }" @click="selectedType = 'article'">مقاله</button>
          <button type="button" :class="{ on: selectedType === 'video' }" @click="selectedType = 'video'">ویدئو</button>
        </div>

        <!-- featured -->
        <router-link v-if="featured" :to="`/blog/${featured.slug}`" class="featured-card">
          <img :src="featured.cover_url || '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg'" alt="" class="feat-img" />
          <span aria-hidden="true" class="feat-grad" />
          <span class="feat-badge">امروز حتماً بخون</span>
          <span class="feat-txt">
            <span class="feat-t">{{ featured.title }}</span>
            <span class="feat-m">
              {{ featured.category?.name || featured.category?.name_fa || 'تغذیه' }} · {{ (featured.kind || featured.type) === 'video' ? 'ویدئو' : 'مقاله' }} · {{ toFaDigits(featured.read_minutes || 4) }} دقیقه
            </span>
          </span>
        </router-link>

        <!-- category tiles -->
        <section v-if="catTiles.length" aria-labelledby="cat-title" class="cat-sec">
          <div class="cat-hdr">
            <h2 id="cat-title">دسته‌بندی‌ها</h2>
            <button v-if="selectedCat" type="button" class="clear-btn" @click="selectedCat = null">نمایش همه</button>
          </div>
          <div class="tiles">
            <button
              v-for="c in catTiles"
              :key="c.id"
              type="button"
              class="tile"
              :class="{ on: selectedCat === c.id }"
              :style="{ background: c.bg }"
              @click="selectedCat = selectedCat === c.id ? null : c.id"
            >
              <i :style="{ color: c.fg }" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <path :d="c.icon" />
                </svg>
              </i>
              <b>{{ c.name || c.name_fa }}</b>
              <small>{{ toFaDigits(c.count) }} مطلب</small>
            </button>
          </div>
        </section>

        <!-- grouped list -->
        <div v-if="loading" class="empty-dash">در حال بارگذاری مطالب…</div>
        <template v-else-if="groups.length">
          <section v-for="g in groups" :key="g.id" class="grp-sec">
            <h3 class="grp"><i :style="{ background: g.fg }" aria-hidden="true" />{{ g.name || g.name_fa }} <small>{{ toFaDigits(g.posts.length) }} مطلب</small></h3>
            <router-link v-for="p in g.posts" :key="p.id" :to="`/blog/${p.slug}`" class="item">
              <span class="thumb" :style="{ background: g.bg, color: g.fg }">
                <img v-if="p.cover_url" :src="p.cover_url" alt="" class="thumb-img" />
                <svg v-else aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                  <path :d="g.icon" />
                </svg>
                <span v-if="p.kind === 'video' || p.type === 'video' || p.video_url" class="play" aria-hidden="true">
                  <span>
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" style="transform: scaleX(-1)"><path d="M7 4l13 8-13 8z" /></svg>
                  </span>
                </span>
              </span>
              <span class="item-txt">
                <span class="i-title">{{ p.title }}</span>
                <span class="i-meta">{{ (p.kind || p.type) === 'video' ? 'ویدئو' : 'مقاله' }} · {{ toFaDigits(p.read_minutes || 4) }} دقیقه</span>
              </span>
            </router-link>
          </section>
        </template>
        <div v-else class="empty-dash">در این دسته هنوز چیزی نیست.</div>
      </div>

      <!-- floating chat button -->
      <router-link to="/chat" class="chat-fab" aria-label="چت آنلاین با کلینیک">
        <span class="fab-ico">
          <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" />
            <path d="M8.5 12h.01M12 12h.01M15.5 12h.01" />
          </svg>
        </span>
        <span class="lbl">سؤالی داری؟</span>
      </router-link>
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen {
  position: relative;
  width: 100%;
  max-width: 420px;
  min-height: 100dvh;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
}
.scroll-wrap { padding: 20px 16px 110px; display: flex; flex-direction: column; gap: 14px; }
.hdr { display: flex; align-items: center; justify-content: space-between; }
.hdr h1 { margin: 0; font-size: 17px; font-weight: 900; }
.icon-btn { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; cursor: pointer; color: #0d2a21; border: 1px solid rgb(13 42 33 / 0.08); background: rgb(255 255 255 / 0.7); text-decoration: none; }
.search-in { width: 100%; height: 46px; border-radius: 14px; border: 1px solid rgb(13 42 33 / 0.12); background: #ffffff; padding: 0 14px; font: 600 13.5px/1 Vazirmatn, sans-serif; outline: none; }
.seg { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4px; padding: 4px; border-radius: 16px; background: rgb(13 42 33 / 0.06); }
.seg button { height: 38px; border: 0; border-radius: 12px; cursor: pointer; font: 800 13px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.seg button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 4px 12px -6px rgb(13 42 33 / 0.4); }
.featured-card { position: relative; display: block; height: 196px; border-radius: 26px; overflow: hidden; box-shadow: 0 24px 50px -24px rgb(13 42 33 / 0.55); text-decoration: none; }
.feat-img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: 50% 28%; }
.feat-grad { position: absolute; inset: 0; background: linear-gradient(180deg, rgb(6 26 20 / 0.1) 20%, rgb(6 26 20 / 0.85) 100%); }
.feat-badge { position: absolute; top: 12px; right: 12px; font-size: 11px; font-weight: 800; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); padding: 5px 11px; border-radius: 999px; }
.feat-txt { position: absolute; left: 16px; right: 16px; bottom: 12px; display: flex; flex-direction: column; gap: 4px; color: #ffffff; }
.feat-t { font-size: 17px; font-weight: 900; line-height: 1.55; }
.feat-m { font-size: 11px; font-weight: 600; color: rgb(255 255 255 / 0.8); }
.cat-sec { display: flex; flex-direction: column; gap: 10px; }
.cat-hdr { display: flex; align-items: baseline; justify-content: space-between; padding: 0 4px; }
.cat-hdr h2 { margin: 0; font-size: 15px; font-weight: 900; }
.clear-btn { border: 0; background: none; cursor: pointer; font: 800 12px/1 Vazirmatn, sans-serif; color: #14553f; min-height: 32px; }
.tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.tile { min-height: 86px; border-radius: 18px; border: 0; cursor: pointer; padding: 10px 6px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; font-family: Vazirmatn, sans-serif; box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05); }
.tile.on { box-shadow: 0 0 0 2px #0d2a21, 0 12px 24px -14px rgb(13 42 33 / 0.6); }
.tile b { font-size: 12.5px; font-weight: 900; color: #0d2a21; }
.tile small { font-size: 10px; font-weight: 700; color: #5d6a63; }
.tile i { width: 34px; height: 34px; border-radius: 11px; display: grid; place-items: center; background: rgb(255 255 255 / 0.75); }
.grp-sec { display: flex; flex-direction: column; gap: 8px; }
.grp { display: flex; align-items: center; gap: 8px; margin: 6px 4px 0; font-size: 14px; font-weight: 900; }
.grp i { width: 8px; height: 8px; border-radius: 3px; }
.grp small { font-size: 11px; font-weight: 700; color: #6a776f; }
.item { display: flex; gap: 12px; align-items: center; padding: 10px; border-radius: 20px; background: linear-gradient(155deg, rgb(255 255 255 / 0.85), rgb(255 255 255 / 0.6)); box-shadow: 0 1px 0 #ffffff inset, 0 14px 30px -24px rgb(40 34 20 / 0.4), 0 0 0 1px rgb(13 42 33 / 0.05); text-decoration: none; color: inherit; }
.thumb { position: relative; width: 68px; height: 68px; border-radius: 16px; flex: 0 0 auto; overflow: hidden; display: grid; place-items: center; }
.thumb-img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.play { position: absolute; inset: 0; display: grid; place-items: center; background: rgb(0 0 0 / 0.2); }
.play span { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; background: rgb(255 255 255 / 0.92); color: #0d2a21; }
.item-txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.i-title { font-size: 13.5px; font-weight: 800; line-height: 1.6; color: #0d2a21; }
.i-meta { font-size: 10.5px; font-weight: 600; color: #5d6a63; }
.empty-dash { border-radius: 20px; border: 1.5px dashed rgb(13 42 33 / 0.14); padding: 28px; text-align: center; font-size: 13px; font-weight: 600; color: #5d6a63; }
.chat-fab {
  position: fixed;
  left: max(18px, calc(50% - 192px));
  bottom: 24px;
  z-index: 4;
  height: 58px;
  min-width: 58px;
  padding: 0 6px;
  border-radius: 20px;
  display: flex;
  align-items: center;
  gap: 8px;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 18px 34px -12px rgb(15 74 55 / 0.75), 0 0 0 4px rgb(255 255 255 / 0.6);
  text-decoration: none;
}
.fab-ico { width: 46px; height: 46px; display: grid; place-items: center; flex: 0 0 auto; }
.chat-fab .lbl { font-size: 13px; font-weight: 800; padding-left: 10px; }
</style>
