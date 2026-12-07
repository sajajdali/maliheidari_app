/**
 * Real phone notifications (Web Push).
 * One shared reactive state for Home + Profile cards; the service worker (/sw-leaf7.js) shows them.
 */
import { computed, reactive } from 'vue'
import type { Router } from 'vue-router'
import { clientApi, getClientToken } from '../api'
import { isStandaloneDisplay } from './navigation'

export type PushPrefs = { reminders: boolean; messages: boolean; chat: boolean }
export type PushPlatform = 'android' | 'ios' | 'desktop' | 'other'
export type PushStatus =
  | 'loading'
  | 'unsupported' // browser can't do push at all
  | 'ios-install' // iPhone in Safari: must add to Home Screen first
  | 'ios-old' // iOS < 16.4
  | 'server-off' // clinic turned notifications off / keys missing
  | 'default' // can ask
  | 'denied' // user blocked it
  | 'on' // subscribed on this device

const HOME_DISMISS_KEY = 'heidari.push.homeDismissedAt'

const state = reactive({
  ready: false,
  busy: false,
  permission: 'default' as NotificationPermission,
  subscribed: false,
  serverEnabled: true,
  publicKey: '' as string,
  prefs: { reminders: true, messages: true, chat: true } as PushPrefs,
  devices: 0,
  error: '' as string,
})

export function detectPlatform(): PushPlatform {
  if (typeof navigator === 'undefined') return 'other'
  const ua = navigator.userAgent || ''
  if (/iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'ios'
  if (/Android/i.test(ua)) return 'android'
  if (/Windows|Macintosh|Linux|CrOS/i.test(ua)) return 'desktop'
  return 'other'
}

function iosVersion(): number | null {
  const m = (navigator.userAgent || '').match(/OS (\d+)_(\d+)/)
  return m ? Number(m[1]) + Number(m[2]) / 100 : null
}

export function pushSupported(): boolean {
  return typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

const platform = detectPlatform()

const status = computed<PushStatus>(() => {
  if (!state.ready) return 'loading'
  if (platform === 'ios' && !isStandaloneDisplay()) {
    const v = iosVersion()
    return v !== null && v < 16.04 ? 'ios-old' : 'ios-install'
  }
  if (!pushSupported()) return 'unsupported'
  if (!state.serverEnabled || !state.publicKey) return 'server-off'
  if (state.permission === 'denied') return 'denied'
  if (state.permission === 'granted' && state.subscribed) return 'on'
  return 'default'
})

function urlBase64ToUint8Array(base64: string): Uint8Array<ArrayBuffer> {
  const padding = '='.repeat((4 - (base64.length % 4)) % 4)
  const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'))
  const out = new Uint8Array(new ArrayBuffer(raw.length))
  for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i)
  return out
}

function sameKey(sub: PushSubscription, publicKey: string): boolean {
  const current = sub.options?.applicationServerKey
  if (!current) return true
  const a = new Uint8Array(current)
  const b = urlBase64ToUint8Array(publicKey)
  return a.length === b.length && a.every((v, i) => v === b[i])
}

async function registration(timeoutMs = 6000): Promise<ServiceWorkerRegistration | null> {
  if (!('serviceWorker' in navigator)) return null
  const existing = await navigator.serviceWorker.getRegistration('/').catch(() => undefined)
  if (existing?.active) return existing
  return Promise.race([
    navigator.serviceWorker.ready.catch(() => null),
    new Promise<null>((r) => setTimeout(() => r(null), timeoutMs)),
  ])
}

async function currentSubscription(): Promise<PushSubscription | null> {
  const reg = await registration(2500)
  return reg ? reg.pushManager.getSubscription().catch(() => null) : null
}

async function sendToServer(sub: PushSubscription): Promise<void> {
  const json = sub.toJSON()
  const { data } = await clientApi.post('/push/subscribe', {
    endpoint: json.endpoint,
    keys: json.keys,
    content_encoding: (PushManager as unknown as { supportedContentEncodings?: string[] }).supportedContentEncodings?.includes('aes128gcm') === false ? 'aesgcm' : 'aes128gcm',
    platform,
    standalone: isStandaloneDisplay(),
  })
  state.devices = Number(data?.devices || 0)
}

async function loadServerConfig(): Promise<void> {
  if (!getClientToken()) return
  try {
    const { data } = await clientApi.get('/push/config')
    state.serverEnabled = Boolean(data.enabled)
    state.publicKey = String(data.public_key || '')
    state.prefs = { ...state.prefs, ...(data.prefs || {}) }
    state.devices = Number(data.devices || 0)
  } catch {
    // keep defaults; UI shows the generic state
  }
}

/** Read browser + server state. Safe to call often. */
export async function refreshPush(): Promise<void> {
  state.permission = 'Notification' in window ? Notification.permission : 'denied'
  await loadServerConfig()
  const sub = pushSupported() ? await currentSubscription() : null
  state.subscribed = Boolean(sub)
  state.ready = true
}

/**
 * Called once the user is logged in: if permission is already granted make sure this device is
 * registered with the server (new login, rotated keys, reinstalled app…). Never shows a prompt.
 */
export async function syncPushSubscription(): Promise<void> {
  await refreshPush()
  if (!pushSupported() || state.permission !== 'granted' || !state.publicKey || !state.serverEnabled) return
  try {
    const reg = await registration()
    if (!reg) return
    let sub = await reg.pushManager.getSubscription()
    if (sub && !sameKey(sub, state.publicKey)) {
      await sub.unsubscribe().catch(() => undefined)
      sub = null
    }
    if (!sub) {
      sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(state.publicKey) })
    }
    await sendToServer(sub)
    state.subscribed = true
  } catch {
    // silent: the Profile card lets the user retry
  }
}

/** Must be called from a tap (iOS requires a user gesture for the permission prompt). */
export async function enablePush(): Promise<PushStatus> {
  state.error = ''
  if (!pushSupported()) return status.value
  state.busy = true
  try {
    if (!state.publicKey) await loadServerConfig()
    const permission = await Notification.requestPermission()
    state.permission = permission
    if (permission !== 'granted') return status.value

    const reg = await registration()
    if (!reg) throw new Error('sw')
    let sub = await reg.pushManager.getSubscription()
    if (sub && !sameKey(sub, state.publicKey)) {
      await sub.unsubscribe().catch(() => undefined)
      sub = null
    }
    sub = sub || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(state.publicKey) }))
    await sendToServer(sub)
    state.subscribed = true
    try {
      localStorage.removeItem(HOME_DISMISS_KEY)
    } catch {
      /* ignore */
    }
  } catch (e) {
    state.error =
      (e as Error)?.message === 'sw'
        ? 'اپ هنوز کامل بارگذاری نشده؛ چند ثانیه بعد دوباره امتحان کن.'
        : 'فعال‌سازی اعلان انجام نشد. اینترنت را بررسی کن و دوباره امتحان کن.'
  } finally {
    state.busy = false
  }
  return status.value
}

/** Turn notifications off on THIS phone only. */
export async function disablePush(): Promise<void> {
  state.busy = true
  try {
    const sub = await currentSubscription()
    if (sub) {
      await clientApi.post('/push/unsubscribe', { endpoint: sub.endpoint }).catch(() => undefined)
      await sub.unsubscribe().catch(() => undefined)
    }
    state.subscribed = false
    state.devices = Math.max(0, state.devices - 1)
  } finally {
    state.busy = false
  }
}

/** Before logout: this phone must stop receiving the previous account's notifications. */
export async function detachPushOnLogout(): Promise<void> {
  try {
    const sub = await currentSubscription()
    if (sub) await clientApi.post('/push/unsubscribe', { endpoint: sub.endpoint })
  } catch {
    // ignore — server also reassigns the device on the next login
  }
  state.subscribed = false
}

export async function savePushPrefs(patch: Partial<PushPrefs>): Promise<void> {
  const before = { ...state.prefs }
  state.prefs = { ...state.prefs, ...patch }
  try {
    const { data } = await clientApi.patch('/push/prefs', patch)
    state.prefs = { ...state.prefs, ...(data.prefs || {}) }
  } catch {
    state.prefs = before
    throw new Error('prefs')
  }
}

/**
 * Sends a test notification, then waits up to ~20 s for the phone's delivery receipt.
 * The server always gets "accepted" from Google; only the receipt proves it reached THIS device.
 */
export async function sendTestPush(): Promise<{ ok: boolean; message: string; delivered?: boolean }> {
  let nids: string[] = []
  try {
    const { data } = await clientApi.post('/push/test')
    if (!data.ok) return { ok: false, message: (data.errors && data.errors[0]) || 'ارسال انجام نشد.' }
    nids = data.nids || []
  } catch (e) {
    const msg = (e as { response?: { data?: { message?: string } } })?.response?.data?.message
    return { ok: false, message: msg || 'ارسال انجام نشد.' }
  }
  if (!nids.length) return { ok: true, message: 'اعلان آزمایشی فرستاده شد؛ چند ثانیه صبر کن.' }

  for (let i = 0; i < 10; i++) {
    await new Promise((r) => setTimeout(r, 2000))
    try {
      const { data } = await clientApi.post('/push/test-status', { nids })
      if (data.delivered > 0) {
        return { ok: true, delivered: true, message: 'اعلان آزمایشی به گوشی‌ات رسید ✅ اگر روی صفحه نیامد، اعلان‌های Chrome یا اپ را در تنظیمات گوشی روشن کن.' }
      }
    } catch {
      /* keep waiting */
    }
  }
  return {
    ok: false,
    delivered: false,
    message:
      'سرور اعلان را فرستاد ولی به گوشی‌ات نرسید. معمولاً یعنی اینترنت گوشی به سرویس اعلان گوگل وصل نمی‌شود (روی بعضی اینترنت‌ها مسدود است). با اینترنت دیگر یا وای‌فای دوباره امتحان کن؛ پیام‌ها همیشه در بخش پیام‌های اپ هم هستند.',
  }
}

export function homeCardDismissed(): boolean {
  try {
    const at = Number(localStorage.getItem(HOME_DISMISS_KEY) || 0)
    return at > 0 && Date.now() - at < 4 * 86400 * 1000
  } catch {
    return false
  }
}

export function dismissHomeCard(): void {
  try {
    localStorage.setItem(HOME_DISMISS_KEY, String(Date.now()))
  } catch {
    /* ignore */
  }
}

/** Listen to the service worker: tap on a notification → navigate inside the open app. */
export function installPushBridge(router: Router): void {
  if (typeof window === 'undefined' || !('serviceWorker' in navigator)) return
  navigator.serviceWorker.addEventListener('message', (event: MessageEvent) => {
    const msg = event.data as { type?: string; url?: string; kind?: string } | null
    if (!msg || typeof msg !== 'object') return
    if (msg.type === 'hd-navigate' && typeof msg.url === 'string' && msg.url.startsWith('/')) {
      router.push(msg.url).catch(() => undefined)
    }
    if (msg.type === 'hd-push') {
      window.dispatchEvent(new CustomEvent('hd-push', { detail: msg }))
    }
  })
  const clearBadge = () => {
    const nav = navigator as Navigator & { clearAppBadge?: () => Promise<void> }
    if (document.visibilityState === 'visible') nav.clearAppBadge?.().catch(() => undefined)
  }
  document.addEventListener('visibilitychange', clearBadge)
  clearBadge()
}

export function usePush() {
  return { state, status, platform, enablePush, disablePush, refreshPush, savePushPrefs, sendTestPush }
}
