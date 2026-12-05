<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, sanitizeHtml, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientToastStore } from '../stores/toast'
import { goAppBack } from '../utils/navigation'

const route = useRoute()
const router = useRouter()
const toast = useClientToastStore()

const loading = ref(true)
const article = ref<any>(null)
const related = ref<any[]>([])
const saved = ref(false)

const safeHtml = computed(() => sanitizeHtml(article.value?.body || article.value?.body_html || ''))

async function load() {
  loading.value = true
  try {
    const slug = String(route.params.slug || '')
    const { data } = await clientApi.get(`/articles/${slug}`)
    article.value = data.article || data
    saved.value = Boolean(article.value?.bookmarked)
    related.value = data.related || []
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

async function toggleBookmark() {
  if (!article.value) return
  try {
    const { data } = await clientApi.post(`/articles/${article.value.id}/bookmark`)
    saved.value = Boolean(data.bookmarked)
    toast.ok(saved.value ? 'مقاله ذخیره شد.' : 'از ذخیره‌شده‌ها برداشته شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(load)
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <div v-if="loading" class="loading-box">در حال بارگذاری مقاله…</div>

      <article v-else-if="article" class="art-scroll">
        <!-- full-width cover -->
        <div class="cover-wrap">
          <img :src="article.cover_url || '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg'" :alt="article.title" class="cover-img" />
          <span aria-hidden="true" class="cover-grad" />
          <div class="cover-bar">
            <button type="button" class="glass-btn" aria-label="بازگشت به مقاله‌ها" @click="goAppBack(router, '/blog')">
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 6l6 6-6 6" />
              </svg>
            </button>
            <button type="button" class="glass-btn" :aria-pressed="saved" aria-label="ذخیرهٔ مقاله" @click="toggleBookmark">
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" :fill="saved ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 3h12v18l-6-4-6 4z" />
              </svg>
            </button>
          </div>
        </div>

        <!-- body sheet -->
        <div class="body-sheet">
          <div class="tags-row">
            <span v-if="article.featured_today" class="tag-gold">امروز حتماً بخون</span>
            <span v-if="article.category?.name || article.category?.name_fa" class="tag-green">{{ article.category.name || article.category.name_fa }}</span>
          </div>

          <h1>{{ article.title }}</h1>

          <div class="author-row">
            <img src="/assets/ec0b5230fa33aa3af0511a1ea5aabcb8.jpg" alt="" class="author-av" />
            <div class="author-txt">
              <span class="author-n">{{ article.author_name || 'مدیر Heidari Diet' }}</span>
              <span class="author-m">
                {{ article.published_at ? formatJalaliShort(article.published_at) : '' }} · {{ toFaDigits(article.read_minutes || 4) }} دقیقه مطالعه
              </span>
            </div>
          </div>

          <div v-if="article.video_url" class="video-wrap">
            <video controls :src="article.video_url" class="video-el" />
          </div>

          <div class="prose" v-html="safeHtml" />

          <router-link to="/log" class="log-cta">
            <span class="log-cta-txt">
              <span class="lc-t">وعدهٔ امروز را ثبت کن</span>
              <span class="lc-s">همراه برنامهٔ تغذیه‌ای کلینیک بمان</span>
            </span>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M15 6l-6 6 6 6" />
            </svg>
          </router-link>

          <template v-if="related.length">
            <h2 class="rel-h">مطالب مرتبط</h2>
            <router-link v-for="r in related" :key="r.id" :to="`/blog/${r.slug}`" class="rel">
              <span aria-hidden="true" class="rel-ico">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M12 3c3.6 0 6.5 5.2 6.5 10.2a6.5 6.5 0 0 1-13 0C5.5 8.2 8.4 3 12 3z" />
                </svg>
              </span>
              <span class="rel-txt">
                <span class="rel-t">{{ r.title }}</span>
                <span class="rel-m">{{ toFaDigits(r.read_minutes || 3) }} دقیقه مطالعه</span>
              </span>
            </router-link>
          </template>
        </div>
      </article>

      <router-link to="/chat" class="chat-fab" aria-label="چت آنلاین با کلینیک">
        <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" />
          <path d="M8.5 12h.01M12 12h.01M15.5 12h.01" />
        </svg>
      </router-link>
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen { position: relative; width: 100%; max-width: 420px; min-height: 100dvh; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; background: #f6f4ef; }
.loading-box { padding: 48px 20px; text-align: center; font-size: 14px; color: #5d6a63; }
.cover-wrap { position: relative; height: 280px; }
.cover-img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: 50% 25%; }
.cover-grad { position: absolute; inset: 0; background: linear-gradient(180deg, rgb(6 26 20 / 0.45) 0%, rgb(6 26 20 / 0) 35%, rgb(6 26 20 / 0) 60%, rgb(6 26 20 / 0.5) 100%); }
.cover-bar { position: absolute; top: 20px; left: 16px; right: 16px; display: flex; justify-content: space-between; }
.glass-btn { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; cursor: pointer; color: #ffffff; border: 1px solid rgb(255 255 255 / 0.3); background: rgb(13 42 33 / 0.35); backdrop-filter: blur(14px); text-decoration: none; }
.body-sheet { position: relative; margin-top: -28px; border-radius: 28px 28px 0 0; background: #f6f4ef; padding: 22px 20px 110px; display: flex; flex-direction: column; gap: 16px; }
.tags-row { display: flex; flex-wrap: wrap; gap: 6px; }
.tag-gold { font-size: 11px; font-weight: 800; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); padding: 4px 10px; border-radius: 999px; }
.tag-green { font-size: 11px; font-weight: 800; color: #14553f; background: rgb(27 110 82 / 0.12); padding: 4px 10px; border-radius: 999px; }
.body-sheet h1 { margin: 0; font-size: 24px; line-height: 1.6; font-weight: 900; }
.author-row { display: flex; align-items: center; gap: 10px; }
.author-av { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; object-position: 55% 18%; }
.author-txt { display: flex; flex-direction: column; gap: 1px; }
.author-n { font-size: 12.5px; font-weight: 800; }
.author-m { font-size: 11px; font-weight: 600; color: #5d6a63; }
.video-wrap { border-radius: 20px; overflow: hidden; background: #0b1a15; }
.video-el { width: 100%; display: block; max-height: 240px; }
.prose :deep(p) { margin: 0 0 12px; font-size: 14.5px; line-height: 2.1; color: #24332c; }
.prose :deep(h2) { margin: 14px 0 6px; font-size: 18px; font-weight: 900; color: #0d2a21; }
.prose :deep(h3) { margin: 12px 0 4px; font-size: 16px; font-weight: 800; color: #0d2a21; }
.prose :deep(ul) { margin: 0 0 12px; padding: 0 20px 0 0; display: flex; flex-direction: column; gap: 6px; }
.prose :deep(li) { font-size: 14px; line-height: 1.95; color: #24332c; }
.prose :deep(blockquote) { margin: 12px 0; padding: 14px 16px; border-radius: 18px; background: rgb(27 110 82 / 0.07); font-size: 15px; line-height: 1.9; font-weight: 800; color: #14553f; }
.log-cta { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px; border-radius: 22px; color: #ffffff; background: linear-gradient(160deg, #1b6e52, #0f4a37); box-shadow: 0 18px 34px -16px rgb(15 74 55 / 0.7); text-decoration: none; }
.log-cta-txt { display: flex; flex-direction: column; gap: 3px; }
.lc-t { font-size: 15px; font-weight: 900; }
.lc-s { font-size: 12px; color: rgb(255 255 255 / 0.8); }
.rel-h { margin: 8px 0 0; font-size: 16px; font-weight: 900; }
.rel { display: flex; gap: 10px; align-items: center; padding: 10px; border-radius: 18px; background: rgb(255 255 255 / 0.7); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.05); text-decoration: none; color: #0d2a21; }
.rel-ico { width: 48px; height: 48px; border-radius: 14px; display: grid; place-items: center; color: #14553f; background: rgb(27 110 82 / 0.12); flex: 0 0 auto; }
.rel-txt { display: flex; flex-direction: column; gap: 2px; }
.rel-t { font-size: 13px; font-weight: 800; }
.rel-m { font-size: 10.5px; font-weight: 600; color: #5d6a63; }
.chat-fab { position: fixed; left: max(18px, calc(50% - 192px)); bottom: 24px; z-index: 4; width: 58px; height: 58px; border-radius: 20px; display: grid; place-items: center; color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 18px 34px -12px rgb(15 74 55 / 0.75), 0 0 0 4px rgb(255 255 255 / 0.6); }
</style>
