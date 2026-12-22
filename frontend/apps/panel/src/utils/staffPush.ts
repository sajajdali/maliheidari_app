import { panelApi } from '../api'

/** Staff chat notifications: the panel's own service worker + web push subscription. */
export type StaffPushState = 'unsupported' | 'denied' | 'off' | 'on'

export function pushSupported(): boolean {
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

function keyToBytes(base64: string): Uint8Array {
  const pad = '='.repeat((4 - (base64.length % 4)) % 4)
  const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'))
  return Uint8Array.from(raw, (c) => c.charCodeAt(0))
}

async function registration(): Promise<ServiceWorkerRegistration> {
  return (await navigator.serviceWorker.getRegistration('/')) || navigator.serviceWorker.register('/panel-sw.js', { scope: '/' })
}

export async function staffPushState(): Promise<StaffPushState> {
  if (!pushSupported()) return 'unsupported'
  if (Notification.permission === 'denied') return 'denied'
  if (Notification.permission !== 'granted') return 'off'
  const reg = await navigator.serviceWorker.getRegistration('/')
  const sub = await reg?.pushManager.getSubscription()
  return sub ? 'on' : 'off'
}

async function send(sub: PushSubscription) {
  const j = sub.toJSON()
  await panelApi.post('/me/push/subscribe', { endpoint: j.endpoint, keys: j.keys, content_encoding: 'aes128gcm' })
}

/** Ask permission (must run from a click) and register this device. */
export async function enableStaffPush(): Promise<StaffPushState> {
  if (!pushSupported()) return 'unsupported'
  const perm = await Notification.requestPermission()
  if (perm !== 'granted') return perm === 'denied' ? 'denied' : 'off'
  const { data } = await panelApi.get('/me/push')
  if (!data?.public_key) throw new Error('اعلان‌ها روی سرور تنظیم نشده‌اند.')
  const reg = await registration()
  await navigator.serviceWorker.ready
  let sub = await reg.pushManager.getSubscription()
  if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(data.public_key) as BufferSource })
  await send(sub)
  return 'on'
}

export async function disableStaffPush(): Promise<StaffPushState> {
  const reg = await navigator.serviceWorker.getRegistration('/')
  const sub = await reg?.pushManager.getSubscription()
  if (sub) {
    await panelApi.post('/me/push/unsubscribe', { endpoint: sub.endpoint }).catch(() => {})
    await sub.unsubscribe().catch(() => {})
  }
  return 'off'
}

/** On panel start: if already allowed, keep the server copy fresh (endpoints can rotate). */
export async function syncStaffPush(): Promise<void> {
  try {
    if (!pushSupported() || Notification.permission !== 'granted') return
    const reg = await navigator.serviceWorker.getRegistration('/')
    const sub = await reg?.pushManager.getSubscription()
    if (sub) await send(sub)
  } catch {
    /* ignore */
  }
}
