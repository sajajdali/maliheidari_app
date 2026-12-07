<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { imagePrepareErrorMessage, prepareUploadImage, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const route = useRoute()
const router = useRouter()
const toast = usePanelToastStore()

const articleId = computed(() => (route.params.id && route.params.id !== 'new' ? Number(route.params.id) : null))

const categories = ref<any[]>([])
const kind = ref<'text' | 'video'>('text')
const title = ref('')
const summary = ref('')
const body = ref('')
const videoUrl = ref('')
const categoryId = ref<number | null>(null)
const publishWhen = ref<'now' | 'sched' | 'draft'>('now')
const schedDate = ref('')
const featureToday = ref(false)
const notifyClients = ref(false)
const coverFile = ref<File | null>(null)
const coverPreviewUrl = ref('')
const coverInput = ref<HTMLInputElement | null>(null)
const coverCompressing = ref(false)
const editorEl = ref<HTMLElement | null>(null)
const saving = ref(false)
/** Mobile wizard: 0 content, 1 publish, 2 preview */
const mobileStep = ref(0)
const MOBILE_STEPS = ['محتوا', 'انتشار', 'پیش‌نمایش'] as const
let syncingEditor = false

onMounted(async () => {
  try {
    if (articleId.value) {
      const { data } = await panelApi.get(`/articles/${articleId.value}`)
      categories.value = data.categories || []
      const a = data.article
      if (a) {
        kind.value = a.kind === 'video' ? 'video' : 'text'
        title.value = a.title || ''
        summary.value = a.summary || ''
        body.value = a.body || ''
        videoUrl.value = a.video_url || ''
        categoryId.value = a.category_id
        publishWhen.value = a.status === 'scheduled' ? 'sched' : a.status === 'draft' ? 'draft' : 'now'
        featureToday.value = !!(a.is_featured_today ?? a.featured_today)
        coverPreviewUrl.value = a.cover_url || ''
      }
    } else {
      const { data } = await panelApi.get('/articles')
      categories.value = data.categories || []
      if (categories.value.length) categoryId.value = categories.value[0].id
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
})

const wordCount = computed(() => body.value.trim().split(/\s+/).filter(Boolean).length)
const readMins = computed(() => Math.max(1, Math.round(wordCount.value / 180)))
const selectedCategoryName = computed(() => categories.value.find((c) => c.id === categoryId.value)?.name || 'مجله')

watch(body, async (html) => {
  await nextTick()
  if (!editorEl.value || syncingEditor) return
  if (editorEl.value.innerHTML !== html) {
    editorEl.value.innerHTML = html || ''
  }
})

function onEditorInput() {
  if (!editorEl.value) return
  syncingEditor = true
  body.value = editorEl.value.innerHTML
  syncingEditor = false
}

function focusEditor() {
  editorEl.value?.focus()
}

function exec(cmd: string, value?: string) {
  focusEditor()
  document.execCommand(cmd, false, value)
  onEditorInput()
}

function insertMarkup(snippet: string) {
  focusEditor()
  document.execCommand('insertHTML', false, snippet)
  onEditorInput()
}

async function onCoverPick(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  ;(ev.target as HTMLInputElement).value = ''
  if (!f) return
  coverCompressing.value = true
  try {
    const prepared = await prepareUploadImage(f, { preset: 'cover' })
    if (coverPreviewUrl.value && coverPreviewUrl.value.startsWith('blob:')) {
      URL.revokeObjectURL(coverPreviewUrl.value)
    }
    coverFile.value = prepared
    coverPreviewUrl.value = URL.createObjectURL(prepared)
  } catch (err) {
    toast.error(imagePrepareErrorMessage(err))
  } finally {
    coverCompressing.value = false
  }
}

async function submit(forcedStatus?: 'draft' | 'published' | 'scheduled') {
  if (!title.value.trim()) {
    toast.error('عنوان مطلب الزامی است.')
    return
  }
  if (!categoryId.value) {
    toast.error('لطفاً دسته‌بندی را انتخاب کنید.')
    return
  }
  saving.value = true
  try {
    const status = forcedStatus || (publishWhen.value === 'sched' ? 'scheduled' : publishWhen.value === 'draft' ? 'draft' : 'published')
    const fd = new FormData()
    fd.append('category_id', String(categoryId.value))
    fd.append('kind', kind.value)
    fd.append('title', title.value.trim())
    if (summary.value.trim()) fd.append('summary', summary.value.trim())
    fd.append('body', body.value.trim() || summary.value.trim() || title.value.trim())
    if (videoUrl.value.trim()) fd.append('video_url', videoUrl.value.trim())
    fd.append('read_minutes', String(readMins.value))
    fd.append('status', status)
    if (status === 'scheduled' && schedDate.value) fd.append('published_at', schedDate.value)
    fd.append('feature_today', featureToday.value ? '1' : '0')
    fd.append('notify_clients', notifyClients.value ? '1' : '0')
    if (coverFile.value) fd.append('cover_file', coverFile.value)

    if (articleId.value) {
      fd.append('_method', 'PATCH')
      await panelApi.post(`/articles/${articleId.value}`, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    } else {
      await panelApi.post('/articles', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    }
    toast.ok(status === 'draft' ? 'پیش‌نویس ذخیره شد.' : 'مطلب با موفقیت ذخیره و منتشر شد.')
    router.push('/articles')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="ae-wrap">
    <input ref="coverInput" type="file" accept="image/*,.heic,.heif" style="display: none" @change="onCoverPick" />

    <div class="hdr-bar">
      <div>
        <router-link to="/articles" class="crumb">مقاله‌ها و ویدئوها ›</router-link>
        <h1 class="h1">{{ articleId ? 'ویرایش مطلب' : 'مطلب جدید' }}</h1>
      </div>
      <div class="hdr-r">
        <button type="button" class="btn gh" :disabled="saving || !categoryId" @click="submit('draft')">ذخیرهٔ پیش‌نویس</button>
        <button type="button" class="btn pri" :disabled="saving || !categoryId" data-testid="publish-article-btn" @click="submit()">
          {{ publishWhen === 'sched' ? 'زمان‌بندی انتشار' : 'انتشار' }}
        </button>
      </div>
    </div>

    <nav class="m-wiz" aria-label="مراحل ویرایش مطلب">
      <button
        v-for="(label, i) in MOBILE_STEPS"
        :key="label"
        type="button"
        class="m-wiz-i"
        :class="{ on: mobileStep === i, done: mobileStep > i }"
        @click="mobileStep = i"
      >
        <span class="m-wiz-n">{{ mobileStep > i ? '✓' : toFaDigits(i + 1) }}</span>
        <span class="m-wiz-t">{{ label }}</span>
      </button>
    </nav>

    <div class="layout">
      <div class="col-main" :class="{ 'm-step-hide': mobileStep !== 0 }">
        <section class="card form-sec">
          <div class="seg" role="radiogroup">
            <button type="button" class="segb" :class="{ on: kind === 'text' }" @click="kind = 'text'">
              <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 5h11a3 3 0 0 1 3 3v11H7a3 3 0 0 1-3-3zM8 9h6M8 13h6" /></svg>
              مقالهٔ متنی
            </button>
            <button type="button" class="segb" :class="{ on: kind === 'video' }" @click="kind = 'video'">
              <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="3" /><path d="M10 9v6l5-3z" /></svg>
              ویدئو
            </button>
          </div>

          <label class="fld">عنوان<input v-model="title" class="inp title-in" data-testid="article-title-input" /></label>
          <label class="fld">خلاصه (در کارت اپ نمایش داده می‌شود)<input v-model="summary" class="inp" /></label>

          <template v-if="kind === 'video'">
            <div class="drop">
              <svg aria-hidden="true" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1b6e52" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="3" /><path d="M10 9v6l5-3z" /></svg>
              <b style="font-size: 13.5px">لینک ویدئو را وارد کن</b>
              <span class="sub" style="font-size: 11.5px">MP4 مستقیم یا لینک آپارات / یوتیوب</span>
              <input v-model="videoUrl" class="inp" placeholder="https://…" dir="ltr" style="max-width: 380px" />
            </div>
            <label class="fld">توضیح زیر ویدئو<textarea v-model="body" placeholder="چند خط توضیح…" /></label>
          </template>

          <template v-else>
            <div class="fld">
              <span>متن مقاله</span>
              <div>
                <div class="tb" role="toolbar">
                  <button type="button" @click="exec('formatBlock', 'h2')">H2</button>
                  <button type="button" @click="exec('formatBlock', 'h3')">H3</button>
                  <button type="button" style="font-weight: 900" @click="exec('bold')">B</button>
                  <button type="button" @click="exec('insertUnorderedList')">• فهرست</button>
                  <button type="button" @click="insertMarkup('<blockquote>نقل قول</blockquote>')">❝</button>
                  <button type="button" style="color: #8a6a32" @click="insertMarkup('<blockquote>نکتهٔ کلینیک: </blockquote>')">کادر نکته</button>
                </div>
                <div
                  ref="editorEl"
                  class="ed rich-ed"
                  contenteditable="true"
                  role="textbox"
                  aria-multiline="true"
                  data-testid="article-body-input"
                  @input="onEditorInput"
                />
                <textarea v-model="body" class="sr-only-body" tabindex="-1" aria-hidden="true" />
              </div>
              <span class="sub" style="font-size: 11px">{{ toFaDigits(wordCount) }} کلمه · حدود {{ toFaDigits(readMins) }} دقیقه مطالعه</span>
            </div>
          </template>
          <div class="m-step-nav">
            <span />
            <button type="button" class="btn pri" @click="mobileStep = 1">بعدی · انتشار</button>
          </div>
        </section>
      </div>

      <div class="col-side">
        <section class="card form-sec" :class="{ 'm-step-hide': mobileStep !== 1 }">
          <h2 class="h2">انتشار</h2>
          <div class="fld">
            <span>دسته‌بندی</span>
            <div class="chips">
              <button v-for="c in categories" :key="c.id" type="button" class="chip" :class="{ on: categoryId === c.id }" @click="categoryId = c.id">
                {{ c.name }}
              </button>
            </div>
          </div>
          <div class="fld">
            <span>زمان انتشار</span>
            <div class="chips">
              <button type="button" class="chip" :class="{ on: publishWhen === 'now' }" @click="publishWhen = 'now'">همین الان</button>
              <button type="button" class="chip" :class="{ on: publishWhen === 'sched' }" @click="publishWhen = 'sched'">زمان‌بندی</button>
              <button type="button" class="chip" :class="{ on: publishWhen === 'draft' }" @click="publishWhen = 'draft'">فقط پیش‌نویس</button>
            </div>
          </div>
          <input v-if="publishWhen === 'sched'" v-model="schedDate" type="datetime-local" class="inp" dir="ltr" />
          <button type="button" class="toggle" @click="featureToday = !featureToday">
            <span class="sw" :class="{ on: featureToday }" />«خواندنی امروز» در خانهٔ اپ
          </button>
          <button type="button" class="toggle" @click="notifyClients = !notifyClients">
            <span class="sw" :class="{ on: notifyClients }" />پیغام داخل اپ و اعلان گوشی به همهٔ مراجعان فعال
          </button>
          <button type="button" class="drop cover-btn" :disabled="coverCompressing || saving" @click="coverInput?.click()">
            <b style="font-size: 12.5px">{{
              coverCompressing ? 'در حال فشرده‌سازی کاور…' : coverFile ? coverFile.name : 'تصویر کاور (کلیک برای انتخاب)'
            }}</b>
            <span class="sub" style="font-size: 11px">WebP · حداکثر ضلع بلند ≈ ۱۶۰۰</span>
          </button>
          <div class="m-step-nav">
            <button type="button" class="btn gh" @click="mobileStep = 0">قبلی</button>
            <button type="button" class="btn pri" @click="mobileStep = 2">بعدی · پیش‌نمایش</button>
          </div>
        </section>

        <section class="card prev-card" :class="{ 'm-step-hide': mobileStep !== 2 }" aria-label="پیش‌نمایش در اپ">
          <span class="sub" style="align-self: flex-start">پیش‌نمایش در اپ مراجع</span>
          <div class="phone">
            <div class="screen">
              <div
                class="ph-cover"
                :style="{
                  background: coverPreviewUrl
                    ? `url(${coverPreviewUrl}) center/cover`
                    : kind === 'video'
                      ? 'linear-gradient(150deg,#3f6f8f,#1d3a4f)'
                      : 'linear-gradient(150deg,#2a6a52,#0f3a2c)',
                }"
              >
                <span v-if="kind === 'video'" class="ph-play"><svg width="18" height="18" viewBox="0 0 24 24" fill="#0f4a37"><path d="M7 4v16l13-8z" /></svg></span>
                <span class="ph-cat">{{ selectedCategoryName }}</span>
              </div>
              <div class="ph-body">
                <b>{{ title || 'عنوان مطلب' }}</b>
                <span class="ph-meta">{{ kind === 'video' ? 'ویدئو' : `مقاله · ${toFaDigits(readMins)} دقیقه مطالعه` }}</span>
                <p>{{ (summary || body).replace(/<[^>]+>/g, '').slice(0, 180) }}</p>
              </div>
            </div>
          </div>
          <div class="m-step-nav">
            <button type="button" class="btn gh" @click="mobileStep = 1">قبلی</button>
            <button type="button" class="btn pri" :disabled="saving || !categoryId" @click="submit()">
              {{ publishWhen === 'sched' ? 'زمان‌بندی انتشار' : publishWhen === 'draft' ? 'ذخیرهٔ پیش‌نویس' : 'انتشار' }}
            </button>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ae-wrap { display: flex; flex-direction: column; gap: 16px; }
.sr { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.hdr-r { display: flex; gap: 8px; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; text-decoration: none; }
.h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.h2 { margin: 0; font-size: 16px; font-weight: 900; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.layout { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-start; }
.col-main { flex: 2 1 560px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.col-side { flex: 1 1 340px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.card { border-radius: 14px; padding: 18px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); }
.form-sec { display: flex; flex-direction: column; gap: 14px; }
.seg { display: flex; gap: 6px; }
.segb { flex: 1; display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 11px; border: 1.5px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.75); cursor: pointer; font: 800 13px/1 Vazirmatn, sans-serif; color: #34433c; }
.segb.on { border-color: #1b6e52; background: #ffffff; color: #0f4a37; box-shadow: 0 10px 22px -16px rgb(15 74 55 / 0.7); }
.fld { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 800; color: #34433c; }
.inp { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.title-in { height: 46px; font-size: 16px; font-weight: 800; }
.tb { display: flex; flex-wrap: wrap; gap: 4px; padding: 6px; border-radius: 9px 9px 0 0; border: 1px solid rgb(13 42 33 / 0.12); border-bottom: 0; background: rgb(13 42 33 / 0.03); }
.tb button { min-width: 32px; height: 30px; border-radius: 6px; border: 0; background: transparent; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #34433c; padding: 0 8px; }
.tb button:hover { background: #ffffff; }
textarea { width: 100%; min-height: 110px; resize: vertical; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 10px 12px; font: 500 13px/1.8 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.ed { border-radius: 0 0 9px 9px; min-height: 300px; font-size: 14px; line-height: 2.1; }
.rich-ed {
  padding: 14px 16px;
  background: #fff;
  border: 1px solid #d8ddd9;
  border-top: 0;
  outline: none;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.rich-ed:focus { box-shadow: inset 0 0 0 2px rgb(27 110 82 / 0.18); }
.rich-ed :deep(h2) { margin: 0.6em 0 0.3em; font-size: 1.25em; }
.rich-ed :deep(h3) { margin: 0.5em 0 0.25em; font-size: 1.1em; }
.rich-ed :deep(blockquote) {
  margin: 0.6em 0;
  padding: 8px 12px;
  border-right: 3px solid #c9a25a;
  background: rgb(201 162 90 / 0.1);
  color: #5a4a28;
}
.sr-only-body {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}
.drop { border: 1.5px dashed rgb(13 42 33 / 0.2); border-radius: 12px; padding: 20px; display: flex; flex-direction: column; align-items: center; gap: 8px; text-align: center; background: rgb(255 255 255 / 0.5); }
.cover-btn { width: 100%; padding: 14px; cursor: pointer; font-family: Vazirmatn, sans-serif; color: #0d2a21; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; }
.chip { min-height: 32px; padding: 0 11px; border-radius: 8px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.8); cursor: pointer; font: 700 12px/1 Vazirmatn, sans-serif; color: #34433c; }
.chip.on { border-color: #1b6e52; background: rgb(27 110 82 / 0.1); color: #0f4a37; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 700 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #1b6e52; }
.sw.on::after { right: 19px; }
.prev-card { display: flex; flex-direction: column; gap: 10px; align-items: center; }
.phone { width: 300px; border-radius: 30px; padding: 10px; background: #0d2a21; box-shadow: 0 30px 60px -30px rgb(0 0 0 / 0.6); }
.screen { border-radius: 22px; overflow: hidden; background: #f3f5f1; min-height: 460px; display: flex; flex-direction: column; }
.ph-cover { height: 150px; display: grid; place-items: center; position: relative; }
.ph-play { width: 46px; height: 46px; border-radius: 50%; background: rgb(255 255 255 / 0.92); display: grid; place-items: center; }
.ph-cat { position: absolute; top: 10px; right: 10px; font-size: 10.5px; font-weight: 800; color: #2a1f0c; background: #e3c88a; padding: 3px 8px; border-radius: 6px; }
.ph-body { padding: 14px; display: flex; flex-direction: column; gap: 8px; }
.ph-body b { font-size: 15px; line-height: 1.7; }
.ph-meta { font-size: 11px; color: #6a776f; }
.ph-body p { margin: 0; font-size: 12.5px; line-height: 2; color: #34433c; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font: 800 12.5px/1 Vazirmatn, sans-serif; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.m-wiz, .m-step-nav { display: none; }
@media (max-width: 900px) {
  .h1 { font-size: 20px; }
  .m-wiz {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }
  .m-wiz-i {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 10px 4px;
    border-radius: 12px;
    border: 1px solid rgb(13 42 33 / 0.08);
    background: rgb(255 255 255 / 0.7);
    cursor: pointer;
    font-family: Vazirmatn, sans-serif;
    color: #4f5d56;
  }
  .m-wiz-i.on {
    border-color: #1b6e52;
    background: rgb(27 110 82 / 0.1);
    color: #0d2a21;
  }
  .m-wiz-i.done .m-wiz-n { background: #1b6e52; color: #fff; }
  .m-wiz-n {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 12px;
    font-weight: 900;
    background: rgb(13 42 33 / 0.08);
  }
  .m-wiz-i.on .m-wiz-n { background: #0f4a37; color: #fff; }
  .m-wiz-t { font-size: 11px; font-weight: 800; text-align: center; }
  .m-step-hide { display: none !important; }
  .m-step-nav {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    padding-top: 8px;
    border-top: 1px solid rgb(13 42 33 / 0.07);
  }
  .m-step-nav .btn { flex: 1; min-height: 44px; }
  .layout { flex-direction: column; }
  .col-main, .col-side { flex: 1 1 auto; width: 100%; }
  .inp, textarea, .rich-ed { font-size: 16px; }
  .title-in { height: 48px; }
  .hdr-r { width: 100%; }
  .hdr-r .btn { flex: 1; min-height: 44px; }
  .phone { width: min(300px, 100%); }
  .btn { min-height: 44px; }
  .chip { min-height: 40px; }
  .tb { overflow-x: auto; flex-wrap: nowrap; -webkit-overflow-scrolling: touch; }
  .tb button { min-width: 40px; min-height: 40px; }
}
</style>
