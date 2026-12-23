<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref } from 'vue'
import {
  CHAT_MESSAGE_SENT_EVENT,
  createEchoClient,
  extractErrorMessage,
  isEchoConnected,
  subscribeEchoConnection,
  type ChatMessagePayload,
  type EchoConnectionState,
  type HeidariEcho,
} from '@heidari/api'
import { formatTimeFa, imagePrepareErrorMessage, PhotoLightbox, prepareUploadImage, toFaDigits } from '@heidari/ui'
import { clientApi, getClientToken } from '../api'
import { useClientToastStore } from '../stores/toast'

const toast = useClientToastStore()

const loading = ref(true)
const closed = ref(false)
const conversationId = ref<number | null>(null)
const messages = ref<any[]>([])
const draft = ref('')
const sending = ref(false)
const uploadProgress = ref(0)
const logEl = ref<HTMLElement | null>(null)
const photoInput = ref<HTMLInputElement | null>(null)
const pendingFile = ref<File | null>(null)
const pendingPreview = ref<string | null>(null)
const compressing = ref(false)
const lightboxSrc = ref<string | null>(null)
const liveConnected = ref(false)

const POLL_MS_LIVE = 30_000
const POLL_MS_FALLBACK = 6_000

let pollTimer: number | undefined
let echo: HeidariEcho | null = null
let unbindConnection: (() => void) | null = null
let subscribedConversationId: number | null = null

const quickReplies = [
  'ناهارم رو یادم رفت ثبت کنم',
  'سؤال دربارهٔ جلسهٔ دستگاه',
  'چی برای شام بخورم؟',
]

function messagePhoto(m: any): string | null {
  return m?.photo_url || m?.attachment_url || null
}

function upsertMessage(msg: ChatMessagePayload | any) {
  if (!msg?.id) return
  const idx = messages.value.findIndex((m) => m.id === msg.id)
  if (idx >= 0) {
    messages.value[idx] = { ...messages.value[idx], ...msg }
    return
  }
  messages.value.push(msg)
}

function clearPoll() {
  if (pollTimer) {
    window.clearInterval(pollTimer)
    pollTimer = undefined
  }
}

function startPoll(ms: number) {
  clearPoll()
  pollTimer = window.setInterval(() => load(false), ms)
}

function onConnectionState(state: EchoConnectionState) {
  liveConnected.value = state === 'connected'
  startPoll(state === 'connected' ? POLL_MS_LIVE : POLL_MS_FALLBACK)
}

function leaveChatChannel() {
  if (echo && subscribedConversationId != null) {
    echo.leave(`chat.${subscribedConversationId}`)
    subscribedConversationId = null
  }
}

function subscribeConversation(id: number | null) {
  if (!echo || !id) return
  if (subscribedConversationId === id) return
  leaveChatChannel()
  subscribedConversationId = id
  echo.private(`chat.${id}`).listen(CHAT_MESSAGE_SENT_EVENT, async (payload: ChatMessagePayload) => {
    upsertMessage(payload)
    await nextTick()
    if (logEl.value) logEl.value.scrollTop = logEl.value.scrollHeight
  })
}

function setupEcho() {
  echo = createEchoClient({
    apiBaseURL: import.meta.env.VITE_API_BASE || '/client/v1',
    getToken: getClientToken,
    key: String(import.meta.env.VITE_REVERB_APP_KEY || ''),
    host: String(import.meta.env.VITE_REVERB_HOST || ''),
    port: import.meta.env.VITE_REVERB_PORT,
    scheme: import.meta.env.VITE_REVERB_SCHEME,
    authURL: import.meta.env.VITE_BROADCAST_AUTH_URL,
  })
  if (!echo) {
    liveConnected.value = false
    startPoll(POLL_MS_FALLBACK)
    return
  }
  unbindConnection = subscribeEchoConnection(echo, onConnectionState)
  if (!isEchoConnected(echo)) startPoll(POLL_MS_FALLBACK)
  subscribeConversation(conversationId.value)
}

async function load(scroll = false) {
  try {
    const { data } = await clientApi.get('/chat', scroll ? undefined : { headers: { 'X-Silent': '1' } })
    closed.value = data.chat_enabled === false || Boolean(data.closed)
    conversationId.value = data.conversation_id ?? null
    messages.value = data.messages || []
    subscribeConversation(conversationId.value)
    if (scroll) {
      await nextTick()
      if (logEl.value) logEl.value.scrollTop = logEl.value.scrollHeight
    }
  } catch (err) {
    if (loading.value) toast.error(extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

async function sendText(text?: string) {
  const body = (text ?? draft.value).trim()
  if (!body || sending.value || closed.value) return
  sending.value = true
  try {
    const { data } = await clientApi.post('/chat/messages', { body })
    if (data.message) upsertMessage(data.message)
    if (!text) draft.value = ''
    await nextTick()
    if (logEl.value) logEl.value.scrollTop = logEl.value.scrollHeight
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sending.value = false
  }
}

function clearPending() {
  if (pendingPreview.value) URL.revokeObjectURL(pendingPreview.value)
  pendingPreview.value = null
  pendingFile.value = null
  uploadProgress.value = 0
  if (photoInput.value) photoInput.value.value = ''
}

async function onPhotoSelect(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  if (!f || closed.value) return
  compressing.value = true
  try {
    const compressed = await prepareUploadImage(f, { preset: 'chat' })
    if (pendingPreview.value) URL.revokeObjectURL(pendingPreview.value)
    pendingFile.value = compressed
    pendingPreview.value = URL.createObjectURL(compressed)
  } catch (err) {
    toast.error(imagePrepareErrorMessage(err))
  } finally {
    compressing.value = false
    if (photoInput.value) photoInput.value.value = ''
  }
}

async function sendPendingPhoto() {
  if (!pendingFile.value || closed.value || sending.value) return
  sending.value = true
  uploadProgress.value = 8
  try {
    const fd = new FormData()
    fd.append('photo', pendingFile.value)
    if (draft.value.trim()) fd.append('body', draft.value.trim())
    const { data } = await clientApi.post('/chat/messages', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress: (ev) => {
        if (!ev.total) return
        uploadProgress.value = Math.max(8, Math.min(99, Math.round((ev.loaded / ev.total) * 100)))
      },
    })
    uploadProgress.value = 100
    if (data.message) upsertMessage(data.message)
    draft.value = ''
    clearPending()
    await nextTick()
    if (logEl.value) logEl.value.scrollTop = logEl.value.scrollHeight
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sending.value = false
    uploadProgress.value = 0
  }
}

onMounted(() => {
  setupEcho()
  void load(true)
})

onUnmounted(() => {
  clearPoll()
  leaveChatChannel()
  unbindConnection?.()
  unbindConnection = null
  echo?.disconnect()
  echo = null
  if (pendingPreview.value) URL.revokeObjectURL(pendingPreview.value)
})

// ---------- edit / delete own messages (both sides see the change) ----------
const actionsFor = ref<number | null>(null)
const editingId = ref<number | null>(null)
const editDraft = ref('')
function startEdit(m: any) {
  editingId.value = m.id
  editDraft.value = String(m.body || '')
  actionsFor.value = null
}
async function saveEdit(m: any) {
  const body = editDraft.value.trim()
  if (!body) return
  try {
    const { data } = await clientApi.patch(`/chat/messages/${m.id}`, { body })
    Object.assign(m, data.message)
    editingId.value = null
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
async function deleteMsg(m: any) {
  if (!window.confirm('این پیام برای هر دو طرف حذف شود؟')) return
  try {
    await clientApi.delete(`/chat/messages/${m.id}`)
    messages.value = messages.value.filter((x: any) => x.id !== m.id)
    actionsFor.value = null
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
</script>

<template>
  <div class="phone-bg">
    <div dir="rtl" class="screen">
      <input ref="photoInput" type="file" accept="image/*,.heic,.heif" style="display: none" data-testid="client-chat-photo-input" @change="onPhotoSelect" />
      <PhotoLightbox :src="lightboxSrc" alt="تصویر گفتگو" @close="lightboxSrc = null" />

      <header class="hdr">
        <router-link to="/home" class="icon-btn" aria-label="بازگشت به خانه">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </router-link>
        <div class="av-wrap">
          <img
            src="/assets/ec0b5230fa33aa3af0511a1ea5aabcb8.jpg"
            alt=""
            class="av-img"
            :style="{ filter: closed ? 'grayscale(0.4)' : 'none' }"
          />
          <span
            aria-hidden="true"
            class="av-dot"
            :class="{ online: !closed }"
          />
        </div>
        <div class="hdr-txt">
          <h1>پشتیبانی Heidari Diet</h1>
          <span :style="{ color: closed ? '#8a968f' : '#1b6e52' }">
            {{ closed ? 'گفتگو بسته است' : 'آنلاین · معمولاً در چند دقیقه پاسخ می‌دهد' }}
          </span>
        </div>
        <router-link to="/messages" class="icon-btn" aria-label="پیغام‌های کلینیک">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9z" />
            <path d="M10 20a2 2 0 0 0 4 0" />
          </svg>
        </router-link>
      </header>

      <div ref="logEl" role="log" aria-label="گفتگو" class="chat-log" :style="{ paddingBottom: closed ? '230px' : pendingPreview ? '250px' : '155px' }">
        <span class="day-sep">امروز</span>

        <div v-if="loading" class="empty-note">در حال بارگذاری گفتگو…</div>
        <div v-else-if="!messages.length" class="empty-note">سؤالی دارید؟ همین‌جا برای کارشناس کلینیک بنویسید.</div>

        <template v-for="m in messages" :key="m.id">
          <span v-if="m.sender_type === 'system'" class="sys-pill">
            <svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
              <rect x="5" y="11" width="14" height="9" rx="2" />
              <path d="M8 11V8a4 4 0 0 1 8 0v3" />
            </svg>
            {{ m.body }} · <span dir="ltr">{{ formatTimeFa(m.created_at) }}</span>
          </span>

          <div v-else class="row" :class="m.sender_type === 'client' ? 'out' : 'in'">
            <button
              v-if="messagePhoto(m)"
              type="button"
              class="photo-bub"
              @click="lightboxSrc = messagePhoto(m)"
            >
              <img :src="messagePhoto(m)!" alt="تصویر ارسال‌شده" class="msg-img" />
            </button>
            <div v-if="editingId === m.id" class="bubble edit-bub">
              <textarea v-model="editDraft" class="edit-in" rows="2" data-testid="chat-edit-input" />
              <span class="edit-acts">
                <button type="button" class="ea save" :disabled="!editDraft.trim()" data-testid="chat-edit-save" @click="saveEdit(m)">ذخیره</button>
                <button type="button" class="ea" @click="editingId = null">انصراف</button>
              </span>
            </div>
            <button
              v-else-if="m.body && m.sender_type === 'client'"
              type="button"
              class="bubble bub-btn"
              :aria-expanded="actionsFor === m.id"
              data-testid="chat-own-bubble"
              @click="actionsFor = actionsFor === m.id ? null : m.id"
            >{{ m.body }}</button>
            <div v-else-if="m.body" class="bubble">{{ m.body }}</div>
            <span v-if="m.sender_type === 'client' && actionsFor === m.id && editingId !== m.id" class="own-acts">
              <button v-if="m.body" type="button" class="oa" data-testid="chat-msg-edit" @click="startEdit(m)">ویرایش</button>
              <button type="button" class="oa del" data-testid="chat-msg-delete" @click="deleteMsg(m)">حذف</button>
            </span>
            <button
              v-else-if="m.sender_type === 'client' && !m.body && messagePhoto(m) && actionsFor !== m.id"
              type="button"
              class="oa-more"
              aria-label="گزینه‌های عکس"
              @click="actionsFor = m.id"
            >⋯</button>
            <router-link v-if="m.article" :to="`/blog/${m.article.slug}`" class="art-embed">
              <img :src="m.article.cover_url || '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg'" alt="" class="art-e-img" />
              <span class="art-e-txt">
                <span class="art-e-t">{{ m.article.title }}</span>
                <span class="art-e-m">مقاله · Heidari Diet</span>
              </span>
            </router-link>
            <span class="meta">
              <template v-if="m.sender_type === 'client'">
                <span dir="ltr">{{ formatTimeFa(m.created_at) }}</span> · {{ m.read_at ? 'خوانده شد' : 'ارسال شد' }}<template v-if="m.edited_at"> · ویرایش شد</template>
              </template>
              <template v-else>
                کلینیک · <span dir="ltr">{{ formatTimeFa(m.created_at) }}</span><template v-if="m.edited_at"> · ویرایش شد</template>
              </template>
            </span>
          </div>
        </template>
      </div>

      <div v-if="closed" role="status" class="closed-card" data-testid="chat-closed-card">
        <span aria-hidden="true" class="closed-ico">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <rect x="5" y="11" width="14" height="9" rx="2" />
            <path d="M8 11V8a4 4 0 0 1 8 0v3" />
          </svg>
        </span>
        <span class="closed-t">گفتگو فعلاً بسته است</span>
        <span class="closed-d">مدیر کلینیک این گفتگو را بسته. پیام‌های قبلی را می‌بینی؛ وقتی دوباره باز شود، در «پیغام‌ها» خبرت می‌کنیم.</span>
        <router-link to="/messages" class="closed-cta">رفتن به پیغام‌ها</router-link>
      </div>

      <div v-else class="comp-dock">
        <div v-if="compressing" class="preview-sheet" role="status" data-testid="client-chat-compressing">
          <div class="preview-txt">
            <b>در حال فشرده‌سازی عکس…</b>
            <span>لطفاً چند لحظه صبر کنید</span>
          </div>
        </div>
        <div v-else-if="pendingPreview" class="preview-sheet" data-testid="client-chat-photo-preview">
          <img :src="pendingPreview" alt="پیش‌نمایش" class="preview-img" />
          <div class="preview-txt">
            <b>پیش‌نمایش عکس</b>
            <span v-if="sending && uploadProgress">در حال ارسال {{ toFaDigits(uploadProgress) }}٪</span>
            <span v-else>قبل از ارسال بررسی کنید</span>
            <div v-if="sending" class="prog"><span :style="{ width: `${uploadProgress}%` }" /></div>
          </div>
          <div class="preview-acts">
            <button type="button" class="ghost" :disabled="sending" @click="clearPending">انصراف</button>
            <button type="button" class="send-photo" :disabled="sending" data-testid="client-chat-photo-send" @click="sendPendingPhoto">ارسال</button>
          </div>
        </div>
        <div class="quick-row">
          <button v-for="q in quickReplies" :key="q" type="button" class="chip" @click="sendText(q)">{{ q }}</button>
        </div>
        <form class="composer" @submit.prevent="sendText()">
          <button type="button" class="c-btn cam" aria-label="فرستادن عکس" data-testid="client-chat-attach" :disabled="compressing || sending" @click="photoInput?.click()">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
              <circle cx="12" cy="13" r="3.5" />
            </svg>
          </button>
          <label for="msg" class="sr">پیام</label>
          <input id="msg" v-model="draft" placeholder="پیامت را بنویس…" data-testid="client-chat-input" />
          <button type="submit" class="c-btn send" :disabled="sending || !draft.trim()" aria-label="ارسال" data-testid="client-chat-send">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="transform: scaleX(-1)">
              <path d="M4 12l16-8-6 16-2.5-6.5z" />
            </svg>
          </button>
        </form>
      </div>
    </div>
  </div>
</template>

<style scoped>
.phone-bg { min-height: 100dvh; background: #efece5; display: flex; justify-content: center; }
.screen {
  position: relative;
  width: 100%;
  max-width: 420px;
  height: calc(100dvh - env(safe-area-inset-top, 0px));
  overflow: hidden;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background: radial-gradient(130% 70% at 50% 18%, #fbfaf7 0%, #f3f0e9 55%, #e9e5dc 100%);
  display: flex;
  flex-direction: column;
}
.sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
.hdr {
  position: relative;
  z-index: 2;
  padding: 18px 16px 12px;
  display: flex;
  align-items: center;
  gap: 10px;
  background: linear-gradient(180deg, rgb(251 250 247 / 0.96), rgb(251 250 247 / 0.8));
  backdrop-filter: blur(20px);
  border-bottom: 1px solid rgb(13 42 33 / 0.06);
}
.icon-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  color: #0d2a21;
  border: 1px solid rgb(13 42 33 / 0.08);
  background: rgb(255 255 255 / 0.7);
  text-decoration: none;
  flex: 0 0 auto;
}
.av-wrap { position: relative; flex: 0 0 auto; }
.av-img { width: 42px; height: 42px; border-radius: 50%; object-fit: cover; object-position: 55% 18%; }
.av-dot { position: absolute; bottom: 0; left: 0; width: 11px; height: 11px; border-radius: 50%; background: #b9c2bd; border: 2px solid #ffffff; }
.av-dot.online { background: #2eb880; animation: pulse 1.8s ease-out infinite; }
.hdr-txt { flex: 1; display: flex; flex-direction: column; gap: 1px; }
.hdr-txt h1 { margin: 0; font-size: 15px; font-weight: 900; }
.hdr-txt span { font-size: 11px; font-weight: 600; }
.chat-log {
  flex: 1;
  overflow-y: auto;
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.day-sep { align-self: center; font-size: 10.5px; font-weight: 700; color: #5d6a63; background: rgb(255 255 255 / 0.7); padding: 4px 12px; border-radius: 999px; }
.empty-note { text-align: center; font-size: 12.5px; color: #5d6a63; padding: 24px 12px; }
.sys-pill {
  align-self: center;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 11px;
  font-weight: 700;
  color: #4f5d56;
  background: rgb(13 42 33 / 0.06);
  padding: 6px 12px;
  border-radius: 999px;
}
.row { display: flex; flex-direction: column; gap: 3px; max-width: 78%; animation: msgIn 0.35s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
.row.in { align-self: flex-start; }
.row.out { align-self: flex-end; align-items: flex-end; }
.bubble { padding: 10px 14px; font-size: 13px; line-height: 1.85; font-weight: 500; white-space: pre-wrap; }
.in .bubble { color: #0d2a21; background: rgb(255 255 255 / 0.9); border-radius: 18px 18px 18px 6px; box-shadow: 0 1px 0 #ffffff inset, 0 8px 20px -14px rgb(13 42 33 / 0.4), 0 0 0 1px rgb(13 42 33 / 0.05); }
.out .bubble { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); border-radius: 18px 18px 6px 18px; box-shadow: 0 10px 20px -12px rgb(15 74 55 / 0.7); }
.photo-bub { border: 0; padding: 0; border-radius: 16px; overflow: hidden; max-width: 220px; box-shadow: 0 6px 16px rgb(13 42 33 / 0.16); background: transparent; cursor: zoom-in; }
.msg-img { display: block; width: 100%; max-height: 220px; object-fit: cover; }
.art-embed { display: flex; gap: 10px; align-items: center; padding: 8px; border-radius: 16px; background: rgb(255 255 255 / 0.9); box-shadow: 0 0 0 1px rgb(13 42 33 / 0.06); text-decoration: none; color: inherit; }
.art-e-img { width: 52px; height: 52px; border-radius: 12px; object-fit: cover; }
.art-e-txt { display: flex; flex-direction: column; gap: 2px; }
.art-e-t { font-size: 12.5px; font-weight: 800; }
.art-e-m { font-size: 10.5px; font-weight: 600; color: #5d6a63; }
.meta { font-size: 10px; font-weight: 600; color: #7d8a83; padding: 0 6px; }
.closed-card {
  position: absolute;
  left: 12px;
  right: 12px;
  bottom: 16px;
  border-radius: 26px;
  padding: 16px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  text-align: center;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.97), rgb(255 255 255 / 0.88));
  backdrop-filter: blur(24px);
  box-shadow: 0 20px 40px -20px rgb(13 42 33 / 0.35), 0 0 0 1px rgb(13 42 33 / 0.06);
}
.closed-ico { width: 46px; height: 46px; border-radius: 15px; display: grid; place-items: center; color: #6a776f; background: rgb(13 42 33 / 0.07); }
.closed-t { font-size: 15px; font-weight: 900; }
.closed-d { font-size: 12.5px; line-height: 1.85; font-weight: 500; color: #4f5d56; }
.closed-cta { min-height: 44px; padding: 0 18px; border-radius: 14px; display: inline-flex; align-items: center; font-size: 13px; font-weight: 800; color: #14553f; background: rgb(27 110 82 / 0.1); text-decoration: none; }
.comp-dock { position: absolute; left: 12px; right: 12px; bottom: 16px; display: flex; flex-direction: column; gap: 8px; }
.preview-sheet {
  display: grid;
  grid-template-columns: 64px 1fr;
  grid-template-rows: auto auto;
  gap: 8px 10px;
  padding: 10px;
  border-radius: 18px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.96), rgb(255 255 255 / 0.86));
  box-shadow: 0 16px 32px -20px rgb(13 42 33 / 0.4), 0 0 0 1px rgb(27 110 82 / 0.12);
}
.preview-img { width: 64px; height: 64px; border-radius: 12px; object-fit: cover; grid-row: 1 / span 2; }
.preview-txt { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.preview-txt b { font-size: 12.5px; }
.preview-txt span { font-size: 11px; font-weight: 600; color: #5d6a63; }
.prog { height: 5px; border-radius: 999px; background: rgb(13 42 33 / 0.08); overflow: hidden; margin-top: 4px; }
.prog span { display: block; height: 100%; background: linear-gradient(90deg, #1b6e52, #c9a25a); }
.preview-acts { grid-column: 2; display: flex; gap: 6px; justify-content: flex-end; }
.ghost, .send-photo {
  min-height: 34px; padding: 0 12px; border-radius: 10px; border: 0; cursor: pointer;
  font: 800 12px/1 Vazirmatn, sans-serif;
}
.ghost { color: #34433c; background: rgb(13 42 33 / 0.06); }
.send-photo { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.quick-row { display: flex; gap: 6px; overflow-x: auto; padding: 2px; }
.chip { min-height: 36px; padding: 0 12px; border-radius: 12px; border: 1px solid rgb(27 110 82 / 0.25); background: rgb(255 255 255 / 0.78); cursor: pointer; font: 700 12px/1 Vazirmatn, sans-serif; color: #14553f; white-space: nowrap; }
.composer {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px;
  border-radius: 24px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.95), rgb(255 255 255 / 0.82));
  backdrop-filter: blur(24px);
  box-shadow: 0 20px 40px -20px rgb(13 42 33 / 0.35), 0 0 0 1px rgb(13 42 33 / 0.06);
}
.composer input { flex: 1; min-width: 0; height: 44px; border: 0; outline: none; background: transparent; font: 500 14px/1 Vazirmatn, sans-serif; color: #0d2a21; padding: 0 6px; }
.composer input::placeholder { color: #7d8a83; }
.c-btn { width: 44px; height: 44px; border-radius: 14px; border: 0; cursor: pointer; display: grid; place-items: center; flex: 0 0 auto; }
.c-btn.cam { color: #1b6e52; background: rgb(27 110 82 / 0.08); }
.c-btn.send { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 8px 18px -8px rgb(15 74 55 / 0.7); }
.c-btn.send:disabled { opacity: 0.45; cursor: not-allowed; }
@keyframes msgIn { from { opacity: 0; transform: translateY(10px) scale(0.98); } to { opacity: 1; transform: none; } }
@keyframes pulse { 0% { box-shadow: 0 0 0 0 rgb(46 184 128 / 0.55); } 100% { box-shadow: 0 0 0 8px rgb(46 184 128 / 0); } }
.bub-btn { border: 0; font: inherit; text-align: inherit; cursor: pointer; }
.own-acts { display: flex; gap: 6px; margin-top: 4px; animation: up 0.2s ease both; }
.oa { border: 1px solid rgb(13 42 33 / 0.12); background: #fff; border-radius: 10px; padding: 5px 12px; font: inherit; font-size: 12px; font-weight: 800; color: #1b6e52; cursor: pointer; }
.oa.del { color: #a4321f; border-color: rgb(196 65 47 / 0.25); }
.oa-more { border: 0; background: rgb(13 42 33 / 0.06); border-radius: 9px; padding: 0 10px; font-size: 16px; line-height: 24px; cursor: pointer; color: #4f5d56; margin-top: 3px; }
.edit-bub { display: flex; flex-direction: column; gap: 6px; min-width: 220px; }
.edit-in { width: 100%; border: 0; border-radius: 10px; padding: 8px 10px; font: inherit; font-size: 16px; line-height: 1.7; color: #0d2a21; resize: none; }
.edit-acts { display: flex; gap: 6px; }
.ea { border: 0; border-radius: 9px; padding: 5px 12px; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer; background: rgb(255 255 255 / 0.22); color: inherit; }
.ea.save { background: #fff; color: #0f4a37; }
</style>
