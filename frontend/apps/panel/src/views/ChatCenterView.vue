<script setup lang="ts">
import { disableStaffPush, enableStaffPush, staffPushState, type StaffPushState } from '../utils/staffPush'
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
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
import { formatNumber, formatTimeFa, imagePrepareErrorMessage, LatestOtpCard, PhotoLightbox, prepareUploadImage, toFaDigits } from '@heidari/ui'
import { ClientAvatar } from '@heidari/ui'
import { getPanelToken, panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const route = useRoute()
const toast = usePanelToastStore()

const stats = ref({ open_count: 0, unread_messages_count: 0, avg_reply_minutes: 12 })
const conversations = ref<any[]>([])
const activeConvId = ref<number | null>(null)
const detail = ref<any>(null)
const messages = ref<any[]>([])
const q = ref('')
const filter = ref<'all' | 'unread' | 'open' | 'closed'>('all')
const draft = ref('')
const sending = ref(false)
const uploadProgress = ref(0)
const fileInput = ref<HTMLInputElement | null>(null)
const msgScroll = ref<HTMLElement | null>(null)
const pendingFile = ref<File | null>(null)
const pendingPreview = ref<string | null>(null)
const compressing = ref(false)
const dragOver = ref(false)
const lightboxSrc = ref<string | null>(null)
const mobileThreadOpen = ref(false)
const liveConnected = ref(false)

const POLL_MS_LIVE = 30_000
const POLL_MS_FALLBACK = 6_000

let pollTimer: number | null = null
let echo: HeidariEcho | null = null
let unbindConnection: (() => void) | null = null
let subscribedConversationId: number | null = null

const QUICK_REPLIES = [
  'از تقویم برای همون روز ثبت کن',
  'مقدار رو دقیق‌تر بنویس تا درست حساب بشه',
  'عالیه، همین‌طور ادامه بده',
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
    pollTimer = null
  }
}

function startPoll(ms: number) {
  clearPoll()
  pollTimer = window.setInterval(() => {
    void loadList()
    if (activeConvId.value) void loadDetail(false)
  }, ms)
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
    if (payload.conversation_id !== activeConvId.value) {
      void loadList()
      return
    }
    upsertMessage(payload)
    await nextTick()
    if (msgScroll.value) msgScroll.value.scrollTop = msgScroll.value.scrollHeight
    void loadList()
  })
}

function setupEcho() {
  echo = createEchoClient({
    apiBaseURL: import.meta.env.VITE_PANEL_API_BASE || '/panel/v1',
    getToken: getPanelToken,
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
  subscribeConversation(activeConvId.value)
}

async function loadList() {
  try {
    const { data } = await panelApi.get('/chat/conversations', {
      params: { q: q.value.trim() || undefined, filter: filter.value },
    })
    stats.value = data.stats || stats.value
    conversations.value = data.conversations || []
    if (!activeConvId.value && conversations.value.length) {
      const targetClient = Number(route.query.client || 0)
      const matched = targetClient ? conversations.value.find((c) => c.client_id === targetClient) : null
      activeConvId.value = matched?.id || conversations.value[0].id
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function loadDetail(scrollToBottom = false) {
  if (!activeConvId.value) return
  try {
    const { data } = await panelApi.get(`/chat/conversations/${activeConvId.value}`)
    detail.value = data.conversation
    messages.value = data.conversation?.messages || data.messages || []
    if (scrollToBottom) {
      await nextTick()
      if (msgScroll.value) msgScroll.value.scrollTop = msgScroll.value.scrollHeight
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

onMounted(async () => {
  setupEcho()
  await loadList()
  await loadDetail(true)
  subscribeConversation(activeConvId.value)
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

watch(filter, loadList)
watch(activeConvId, () => {
  clearPending()
  subscribeConversation(activeConvId.value)
  loadDetail(true)
})

function openConversation(id: number) {
  activeConvId.value = id
  mobileThreadOpen.value = true
}

function backToList() {
  mobileThreadOpen.value = false
}

const isClosed = computed(() => detail.value && (!detail.value.chat_enabled || detail.value.status === 'closed'))
const latestOtp = computed(() => detail.value?.latest_otp || null)

async function toggleClose() {
  if (!detail.value) return
  try {
    const nextEnabled = isClosed.value
    await panelApi.post(`/clients/${detail.value.client_id}/chat-toggle`, { chat_enabled: nextEnabled })
    await loadList()
    await loadDetail(false)
    toast.ok(nextEnabled ? 'چت مراجع باز شد.' : 'چت مراجع بسته شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

async function sendText() {
  if (!activeConvId.value || !draft.value.trim() || sending.value) return
  sending.value = true
  try {
    await panelApi.post(`/chat/conversations/${activeConvId.value}/messages`, {
      body: draft.value.trim(),
    })
    draft.value = ''
    await loadDetail(true)
    await loadList()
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
  if (fileInput.value) fileInput.value.value = ''
}

async function stageFile(file: File | undefined | null) {
  if (!file) return
  compressing.value = true
  try {
    const compressed = await prepareUploadImage(file, { preset: 'chat' })
    if (pendingPreview.value) URL.revokeObjectURL(pendingPreview.value)
    pendingFile.value = compressed
    pendingPreview.value = URL.createObjectURL(compressed)
  } catch (err) {
    toast.error(imagePrepareErrorMessage(err))
  } finally {
    compressing.value = false
  }
}

async function onFilePicked(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  await stageFile(f)
}

function onDrop(ev: DragEvent) {
  dragOver.value = false
  const f = ev.dataTransfer?.files?.[0]
  void stageFile(f)
}

async function sendPendingPhoto() {
  if (!pendingFile.value || !activeConvId.value || sending.value) return
  sending.value = true
  uploadProgress.value = 8
  try {
    const fd = new FormData()
    fd.append('photo', pendingFile.value)
    if (draft.value.trim()) fd.append('body', draft.value.trim())
    await panelApi.post(`/chat/conversations/${activeConvId.value}/messages`, fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress: (ev) => {
        if (!ev.total) return
        uploadProgress.value = Math.max(8, Math.min(99, Math.round((ev.loaded / ev.total) * 100)))
      },
    })
    uploadProgress.value = 100
    draft.value = ''
    clearPending()
    await loadDetail(true)
    await loadList()
    toast.ok('عکس ارسال شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sending.value = false
    uploadProgress.value = 0
  }
}

// ---------- edit / delete a message (applies to both sides) ----------
const editingId = ref<number | null>(null)
const editDraft = ref('')
function startEdit(m: any) {
  editingId.value = m.id
  editDraft.value = String(m.body || '')
}
async function saveEdit(m: any) {
  const body = editDraft.value.trim()
  if (!body) return
  try {
    const { data } = await panelApi.patch(`/chat/messages/${m.id}`, { body })
    Object.assign(m, data.message)
    editingId.value = null
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}
async function deleteMsg(m: any) {
  if (!window.confirm('این پیام برای هر دو طرف حذف شود؟')) return
  try {
    await panelApi.delete(`/chat/messages/${m.id}`)
    messages.value = messages.value.filter((x: any) => x.id !== m.id)
    toast.ok('پیام حذف شد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

// ---------- notifications on this device for new client messages ----------
const pushState = ref<StaffPushState>('off')
const pushBusy = ref(false)
const pushLabel = computed(() =>
  pushState.value === 'on' ? 'اعلان پیام‌ها روشن است' : pushState.value === 'denied' ? 'اعلان در مرورگر بسته است' : pushState.value === 'unsupported' ? 'این مرورگر اعلان ندارد' : 'روشن کردن اعلان پیام‌ها',
)
const pushHint = computed(() =>
  pushState.value === 'denied'
    ? 'از تنظیمات مرورگر (آیکون قفل کنار آدرس) اجازهٔ Notifications را برای این سایت روشن کنید.'
    : pushState.value === 'on'
      ? 'وقتی مراجعی پیام بدهد، روی همین دستگاه اعلان می‌آید. برای خاموش کردن کلیک کنید.'
      : 'با روشن کردن، هر پیام جدید مراجع روی این دستگاه اعلان می‌شود؛ حتی وقتی پنل بسته است.',
)
async function togglePush() {
  pushBusy.value = true
  try {
    if (pushState.value === 'on') {
      if (!window.confirm('اعلان پیام‌های چت روی این دستگاه خاموش شود؟')) return
      pushState.value = await disableStaffPush()
    } else {
      pushState.value = await enableStaffPush()
      if (pushState.value === 'on') toast.ok('اعلان روشن شد؛ پیام‌های جدید مراجعان روی این دستگاه نشان داده می‌شود.')
      else if (pushState.value === 'denied') toast.error('مرورگر اجازهٔ اعلان نداد. از تنظیمات سایت آن را روشن کنید.')
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    pushBusy.value = false
  }
}
onMounted(async () => {
  pushState.value = await staffPushState()
})
</script>

<template>
  <div class="chat-wrap">
    <input ref="fileInput" type="file" accept="image/*,.heic,.heif" class="sr" data-testid="panel-chat-photo-input" @change="onFilePicked" />
    <PhotoLightbox :src="lightboxSrc" alt="تصویر چت" @close="lightboxSrc = null" />

    <div class="hdr-bar">
      <div>
        <span class="crumb">ارتباط</span>
        <h1>چت آنلاین</h1>
      </div>
      <button
        type="button"
        class="push-btn"
        :class="pushState"
        data-testid="staff-push-toggle"
        :disabled="pushBusy || pushState === 'unsupported'"
        :title="pushHint"
        @click="togglePush"
      >
        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9" /><path d="M13.7 21a2 2 0 0 1-3.4 0" /></svg>
        {{ pushLabel }}
      </button>
      <span class="sub">
        {{ toFaDigits(stats.open_count) }} گفتگوی باز · {{ toFaDigits(stats.unread_messages_count) }} پیام خوانده‌نشده · میانگین پاسخ {{ toFaDigits(stats.avg_reply_minutes) }} دقیقه
      </span>
    </div>

    <div class="chat-grid" :class="{ 'show-thread': mobileThreadOpen && !!detail }">
      <section class="card list-col" aria-label="گفتگوها">
        <input v-model="q" class="inp" placeholder="جستجوی نام یا شماره…" @input="loadList" />
        <div class="tabs" role="tablist">
          <button type="button" :class="{ on: filter === 'all' }" @click="filter = 'all'">همه</button>
          <button type="button" :class="{ on: filter === 'unread' }" @click="filter = 'unread'">خوانده‌نشده</button>
          <button type="button" :class="{ on: filter === 'open' }" @click="filter = 'open'">باز</button>
          <button type="button" :class="{ on: filter === 'closed' }" @click="filter = 'closed'">بسته</button>
        </div>
        <div class="conv-scroll">
          <button
            v-for="(c, idx) in conversations"
            :key="c.id"
            type="button"
            class="conv"
            :class="{ on: activeConvId === c.id }"
            @click="openConversation(c.id)"
          >
            <ClientAvatar class="av" :name="c.client?.full_name" :src="c.client?.avatar_url" :size="40" :shape="10" />
            <span class="conv-txt">
              <span class="conv-top">
                <b>{{ c.client?.full_name }}</b>
                <span class="sub" style="font-size: 10.5px">{{ c.last_message_at ? formatTimeFa(c.last_message_at) : '' }}</span>
              </span>
              <span class="conv-bot">
                <span class="sub conv-last">{{ c.last_message || 'بدون پیام' }}</span>
                <span v-if="c.unread_staff > 0 && activeConvId !== c.id" class="badge">{{ toFaDigits(c.unread_staff) }}</span>
                <span v-else-if="c.status === 'closed' || !c.client?.chat_enabled" class="closed-tag">بسته</span>
              </span>
            </span>
          </button>
          <span v-if="!conversations.length" class="sub" style="padding: 20px; text-align: center">گفتگویی پیدا نشد</span>
        </div>
      </section>

      <section
        class="card thread-col"
        aria-label="گفتگو"
        :class="{ dragging: dragOver }"
        @dragenter.prevent="dragOver = true"
        @dragover.prevent="dragOver = true"
        @dragleave.prevent="dragOver = false"
        @drop.prevent="onDrop"
      >
        <template v-if="detail">
          <header class="th-hdr">
            <div class="th-l">
              <button type="button" class="back-btn" aria-label="بازگشت به لیست گفتگوها" @click="backToList">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m9 18 6-6-6-6" />
                </svg>
              </button>
              <ClientAvatar class="av" :name="detail.client?.full_name" :src="detail.client?.avatar_url" :size="40" :shape="10" />
              <div>
                <b style="font-size: 14.5px">{{ detail.client?.full_name }}</b>
                <div class="sub" style="font-size: 11px" dir="ltr">{{ detail.client?.mobile }}</div>
              </div>
            </div>
            <button type="button" class="toggle" data-testid="panel-chat-toggle" @click="toggleClose">
              <span class="sw" :class="{ on: isClosed }" />
              <span class="toggle-txt">{{ isClosed ? 'چت بسته است' : 'بستن چت' }}</span>
            </button>
          </header>

          <div ref="msgScroll" class="th-body">
            <div v-for="m in messages" :key="m.id" class="b" :class="m.sender_type === 'client' ? 'them' : 'us'">
              <button
                v-if="messagePhoto(m)"
                type="button"
                class="msg-img-btn"
                @click="lightboxSrc = messagePhoto(m)"
              >
                <img :src="messagePhoto(m)!" alt="عکس ارسالی" class="msg-img" />
              </button>
              <template v-if="editingId === m.id">
                <textarea v-model="editDraft" class="edit-in" rows="2" data-testid="chat-edit-input" @keydown.enter.exact.prevent="saveEdit(m)" @keydown.esc="editingId = null" />
                <span class="edit-acts">
                  <button type="button" class="ea save" :disabled="!editDraft.trim()" data-testid="chat-edit-save" @click="saveEdit(m)">ذخیره</button>
                  <button type="button" class="ea" @click="editingId = null">انصراف</button>
                </span>
              </template>
              <span v-else-if="m.body">{{ m.body }}</span>
              <small>
                {{ m.sender_type === 'staff' ? 'کارشناس · ' : '' }}{{ formatTimeFa(m.created_at) }}<template v-if="m.edited_at"> · ویرایش شد</template>
              </small>
              <span v-if="editingId !== m.id" class="msg-acts">
                <button v-if="m.sender_type === 'staff' && m.body" type="button" class="ma" title="ویرایش برای هر دو طرف" data-testid="chat-msg-edit" @click="startEdit(m)">ویرایش</button>
                <button type="button" class="ma del" title="حذف برای هر دو طرف" data-testid="chat-msg-delete" @click="deleteMsg(m)">حذف</button>
              </span>
            </div>
            <span v-if="isClosed" class="closed-note">چت توسط مدیر بسته شد · مراجع نمی‌تواند پیام جدید بفرستد</span>
          </div>

          <footer class="th-foot">
            <div v-if="compressing" class="preview-card" role="status" data-testid="panel-chat-compressing">
              <div class="preview-meta">
                <b>در حال فشرده‌سازی عکس…</b>
                <span class="sub">لطفاً چند لحظه صبر کنید</span>
              </div>
            </div>
            <div v-else-if="pendingPreview" class="preview-card" data-testid="panel-chat-photo-preview">
              <img :src="pendingPreview" alt="پیش‌نمایش" class="preview-img" />
              <div class="preview-meta">
                <b>آمادهٔ ارسال</b>
                <span class="sub">پس از تأیید، در حباب چت نمایش داده می‌شود</span>
                <div v-if="sending && uploadProgress" class="prog">
                  <span class="prog-bar" :style="{ width: `${uploadProgress}%` }" />
                </div>
                <div class="preview-actions">
                  <button type="button" class="btn gh" :disabled="sending" @click="clearPending">انصراف</button>
                  <button type="button" class="btn pri" :disabled="sending" data-testid="panel-chat-photo-send" @click="sendPendingPhoto">
                    {{ sending ? `ارسال ${toFaDigits(uploadProgress)}٪` : 'ارسال عکس' }}
                  </button>
                </div>
              </div>
            </div>

            <div v-else class="drop-hint" :class="{ on: dragOver }" @click="fileInput?.click()">
              <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
                <circle cx="12" cy="13" r="3.5" />
              </svg>
              <span>عکس را بکشید و رها کنید یا برای انتخاب کلیک کنید</span>
            </div>

            <div class="qrs">
              <button v-for="r in QUICK_REPLIES" :key="r" type="button" class="qr" @click="draft = r">{{ r }}</button>
            </div>
            <div class="foot-row">
              <input v-model="draft" class="inp" placeholder="پاسخ بنویس…" data-testid="panel-chat-input" @keydown.enter.prevent="sendText" />
              <button type="button" class="btn gh ico" aria-label="پیوست عکس" data-testid="panel-chat-attach" :disabled="compressing || sending" @click="fileInput?.click()">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
                  <circle cx="12" cy="13" r="3.5" />
                </svg>
              </button>
              <button type="button" class="btn pri" :disabled="sending || !draft.trim()" data-testid="panel-chat-send" @click="sendText">ارسال</button>
            </div>
          </footer>
        </template>
        <div v-else class="empty-thread">یک گفتگو را از سمت راست انتخاب کنید.</div>
      </section>

      <aside v-if="detail" class="card ctx-col" aria-label="اطلاعات مراجع">
        <b style="font-size: 14px">خلاصهٔ مراجع</b>
        <LatestOtpCard :otp="latestOtp" compact />
        <div class="row"><span class="sub">برنامه</span><b>{{ detail.client?.package_name || '—' }}</b></div>
        <div class="row"><span class="sub">روز مانده</span><b>{{ toFaDigits(detail.client?.days_remaining ?? 0) }}</b></div>
        <div class="row"><span class="sub">امروز</span><b>{{ formatNumber(detail.client?.today_kcal || 0) }} از {{ formatNumber(detail.client?.daily_kcal || 0) }}</b></div>
        <div class="row"><span class="sub">تغییر وزن</span><b style="color: #14553f" dir="ltr">{{ detail.client?.weight_change_kg != null ? `${detail.client.weight_change_kg} kg` : '—' }}</b></div>
        <div class="row"><span class="sub">پایبندی</span><b>{{ detail.client?.compliance_pct ? `${toFaDigits(detail.client.compliance_pct)}٪` : '—' }}</b></div>
        <router-link :to="`/clients/${detail.client_id}`" class="btn gh" style="margin-top: 4px">پروندهٔ کامل</router-link>
        <div v-if="detail.client?.latest_note" class="note-box">
          <b>یادداشت مدیر</b>
          {{ detail.client.latest_note }}
        </div>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.chat-wrap { display: flex; flex-direction: column; gap: 14px; height: calc(100vh - 56px); min-height: 580px; }
.sr { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
.hdr-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px; }
.hdr-bar h1 { margin: 2px 0 0; font-size: 24px; font-weight: 900; }
.crumb { font-size: 12px; font-weight: 600; color: #6a776f; }
.sub { font-size: 12px; font-weight: 600; color: #5d6a63; }
.chat-grid { flex: 1; min-height: 0; display: flex; gap: 14px; }
.card { border-radius: 14px; background: linear-gradient(160deg, rgb(255 255 255 / 0.74), rgb(255 255 255 / 0.5)); backdrop-filter: blur(22px); border: 1px solid rgb(255 255 255 / 0.75); box-shadow: 0 1px 0 rgb(255 255 255 / 0.9) inset, 0 18px 40px -26px rgb(13 42 33 / 0.35); min-width: 0; }
.list-col { flex: 0 0 320px; display: flex; flex-direction: column; gap: 10px; padding: 14px; min-height: 0; }
.inp { width: 100%; height: 40px; border-radius: 9px; border: 1px solid rgb(13 42 33 / 0.12); background: rgb(255 255 255 / 0.85); padding: 0 12px; font: 600 13px/1 Vazirmatn, sans-serif; color: #0d2a21; outline: none; }
.tabs { display: flex; gap: 4px; padding: 4px; border-radius: 10px; background: rgb(13 42 33 / 0.06); }
.tabs button { flex: 1; min-height: 32px; padding: 0 6px; border: 0; border-radius: 7px; cursor: pointer; font: 800 11.5px/1 Vazirmatn, sans-serif; color: #4f5d56; background: transparent; }
.tabs button.on { background: #ffffff; color: #0d2a21; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }
.conv-scroll { flex: 1; min-height: 0; overflow: auto; display: flex; flex-direction: column; gap: 2px; }
.conv { width: 100%; border: 0; background: transparent; cursor: pointer; text-align: right; font-family: Vazirmatn, sans-serif; color: #0d2a21; display: flex; gap: 10px; align-items: center; padding: 10px; border-radius: 10px; }
.conv:hover { background: rgb(255 255 255 / 0.6); }
.conv.on { background: #ffffff; box-shadow: 0 0 0 1.5px rgb(27 110 82 / 0.5); }
.av { flex: 0 0 auto; }
.conv-txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.conv-top, .conv-bot { display: flex; justify-content: space-between; gap: 6px; align-items: center; }
.conv-top b { font-size: 13px; }
.conv-last { font-size: 11.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.badge { min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; display: inline-grid; place-items: center; font-size: 11px; font-weight: 900; color: #ffffff; background: #1b6e52; }
.closed-tag { font-size: 10.5px; font-weight: 800; color: #a4321f; }
.thread-col { flex: 1; display: flex; flex-direction: column; min-height: 0; position: relative; }
.thread-col.dragging::after {
  content: 'رها کنید تا پیوست شود';
  position: absolute; inset: 10px; border-radius: 12px; border: 2px dashed rgb(27 110 82 / 0.55);
  background: rgb(27 110 82 / 0.08); color: #14553f; font: 800 14px/1 Vazirmatn, sans-serif;
  display: grid; place-items: center; z-index: 4; pointer-events: none;
}
.th-hdr { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; border-bottom: 1px solid rgb(13 42 33 / 0.07); }
.th-l { display: flex; align-items: center; gap: 10px; }
.toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font: 800 12.5px/1 Vazirmatn, sans-serif; color: #34433c; border: 0; background: none; padding: 0; }
.sw { width: 38px; height: 22px; border-radius: 999px; background: rgb(13 42 33 / 0.18); position: relative; }
.sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 16px; height: 16px; border-radius: 50%; background: #ffffff; transition: right 0.2s; }
.sw.on { background: #c8412f; }
.sw.on::after { right: 19px; }
.th-body { flex: 1; min-height: 0; overflow: auto; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.b { max-width: 70%; padding: 10px 13px; border-radius: 12px; font-size: 13px; line-height: 1.9; display: flex; flex-direction: column; gap: 4px; }
.b.them { align-self: flex-start; background: #ffffff; border: 1px solid rgb(13 42 33 / 0.07); border-top-right-radius: 4px; }
.b.us { align-self: flex-end; color: #ffffff; background: linear-gradient(170deg, #1b6e52, #0f4a37); border-top-left-radius: 4px; }
.b small { font-size: 10.5px; font-weight: 600; opacity: 0.65; }
.b { position: relative; }
.msg-acts { display: flex; gap: 4px; opacity: 0; max-height: 0; overflow: hidden; transition: opacity 0.15s; }
.b:hover .msg-acts, .b:focus-within .msg-acts { opacity: 1; max-height: 40px; }
@media (hover: none) { .msg-acts { opacity: 1; max-height: 40px; } }
.ma { border: 0; border-radius: 7px; padding: 2px 8px; font: inherit; font-size: 10.5px; font-weight: 800; cursor: pointer; background: rgb(13 42 33 / 0.07); color: inherit; }
.b.us .ma { background: rgb(255 255 255 / 0.16); }
.ma.del { color: #a4321f; }
.b.us .ma.del { color: #ffd9cf; }
.edit-in { width: 100%; min-width: 220px; border: 0; border-radius: 9px; padding: 7px 9px; font: inherit; font-size: 13px; line-height: 1.8; color: #0d2a21; resize: vertical; }
.edit-acts { display: flex; gap: 6px; }
.ea { border: 0; border-radius: 8px; padding: 4px 10px; font: inherit; font-size: 11.5px; font-weight: 800; cursor: pointer; background: rgb(255 255 255 / 0.2); color: inherit; }
.ea.save { background: #fff; color: #0f4a37; }
.msg-img-btn { border: 0; padding: 0; background: transparent; cursor: zoom-in; border-radius: 9px; overflow: hidden; align-self: stretch; }
.msg-img { display: block; max-width: 220px; width: 100%; border-radius: 9px; }
.closed-note { align-self: center; font-size: 12px; font-weight: 800; color: #a4321f; padding: 6px 12px; border-radius: 8px; background: rgb(200 65 47 / 0.08); }
.th-foot { padding: 12px 16px; border-top: 1px solid rgb(13 42 33 / 0.07); display: flex; flex-direction: column; gap: 8px; }
.drop-hint {
  display: flex; align-items: center; justify-content: center; gap: 8px;
  min-height: 44px; border-radius: 10px; border: 1px dashed rgb(27 110 82 / 0.28);
  background: rgb(27 110 82 / 0.04); color: #14553f; font: 700 12px/1 Vazirmatn, sans-serif; cursor: pointer;
}
.drop-hint.on { background: rgb(27 110 82 / 0.1); border-color: rgb(27 110 82 / 0.5); }
.preview-card {
  display: flex; gap: 12px; align-items: stretch; padding: 10px; border-radius: 12px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.95), rgb(246 250 247 / 0.9));
  border: 1px solid rgb(27 110 82 / 0.14);
}
.preview-img { width: 88px; height: 88px; object-fit: cover; border-radius: 10px; flex: 0 0 auto; }
.preview-meta { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; }
.preview-meta b { font-size: 13px; }
.preview-actions { display: flex; gap: 8px; margin-top: auto; }
.prog { height: 6px; border-radius: 999px; background: rgb(13 42 33 / 0.08); overflow: hidden; }
.prog-bar { display: block; height: 100%; background: linear-gradient(90deg, #1b6e52, #c9a25a); transition: width 0.15s ease; }
.qrs { display: flex; flex-wrap: wrap; gap: 6px; }
.qr { border: 1px solid rgb(13 42 33 / 0.1); background: rgb(255 255 255 / 0.7); border-radius: 999px; padding: 6px 11px; font: 700 11.5px/1 Vazirmatn, sans-serif; color: #34433c; cursor: pointer; }
.foot-row { display: flex; gap: 8px; }
.btn { min-height: 38px; padding: 0 14px; border-radius: 9px; border: 0; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font: 800 12.5px/1 Vazirmatn, sans-serif; text-decoration: none; }
.btn.pri { color: #ffffff; background: linear-gradient(180deg, #1b6e52, #0f4a37); }
.btn.gh { color: #0d2a21; background: rgb(255 255 255 / 0.75); border: 1px solid rgb(13 42 33 / 0.1); }
.btn.ico { width: 40px; padding: 0; color: #1b6e52; }
.btn:disabled { opacity: 0.5; cursor: not-allowed; }
.empty-thread { flex: 1; display: grid; place-items: center; color: #6a776f; font-size: 13px; }
.ctx-col { flex: 0 0 290px; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.row { display: flex; justify-content: space-between; font-size: 12.5px; gap: 8px; }
.note-box { margin-top: auto; padding: 10px; border-radius: 10px; background: rgb(201 162 90 / 0.1); border: 1px solid rgb(201 162 90 / 0.25); font-size: 12px; line-height: 1.9; }
.note-box b { display: block; font-size: 11.5px; color: #7a5a22; }
.back-btn {
  display: none;
  width: 40px;
  height: 40px;
  border-radius: 10px;
  border: 1px solid rgb(13 42 33 / 0.1);
  background: rgb(255 255 255 / 0.85);
  color: #0d2a21;
  place-items: center;
  cursor: pointer;
  flex: 0 0 auto;
}
@media (max-width: 1100px) {
  .ctx-col { display: none; }
}
@media (max-width: 900px) {
  .chat-wrap {
    height: calc(100dvh - 72px);
    min-height: 0;
    gap: 10px;
  }
  .hdr-bar h1 { font-size: 20px; }
  .chat-grid {
    flex-direction: column;
    gap: 0;
    min-height: 0;
  }
  .list-col,
  .thread-col {
    flex: 1 1 auto;
    width: 100%;
    min-height: 0;
  }
  .chat-grid:not(.show-thread) .thread-col { display: none; }
  .chat-grid.show-thread .list-col { display: none; }
  .chat-grid.show-thread .ctx-col {
    display: flex;
    flex: 0 0 auto;
    width: 100%;
    margin-top: 10px;
  }
  .back-btn { display: grid; }
  .th-hdr { flex-wrap: wrap; gap: 8px; padding: 10px 12px; }
  .toggle-txt { display: none; }
  .b { max-width: 88%; }
  .drop-hint span { font-size: 11.5px; }
  .foot-row { flex-wrap: wrap; }
  .foot-row .inp { flex: 1 1 160px; font-size: 16px; }
  .preview-card { flex-wrap: wrap; }
  .preview-img { width: 72px; height: 72px; }
  .inp { font-size: 16px; height: 44px; }
  .tabs button { min-height: 40px; }
  .qr { min-height: 36px; padding: 8px 12px; }
}
.push-btn { display: inline-flex; align-items: center; gap: 7px; min-height: 36px; padding: 0 13px; border-radius: 12px; border: 1px solid rgb(13 42 33 / 0.14); background: #fff; font: inherit; font-size: 12.5px; font-weight: 800; color: #0f4a37; cursor: pointer; }
.push-btn.off { background: #c9a25a; border-color: #c9a25a; color: #fff; box-shadow: 0 8px 18px -10px rgb(150 110 40 / 0.8); }
.push-btn.on { background: rgb(27 110 82 / 0.1); border-color: rgb(27 110 82 / 0.25); }
.push-btn.denied, .push-btn.unsupported { color: #8a5a12; background: #fff4e5; border-color: rgb(138 90 18 / 0.2); }
.push-btn:disabled { opacity: 0.7; cursor: default; }
</style>
