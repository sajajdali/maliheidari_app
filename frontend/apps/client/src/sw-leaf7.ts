/// <reference lib="webworker" />
/* Heidari Diet service worker (built to /sw-leaf7.js).
 * - Precaches the app shell (same behaviour as the previous generateSW build).
 * - Shows real OS notifications (lock screen, app icon) for Web Push messages.
 * - Opens / focuses the app on the right page when a notification is tapped. */
import { cleanupOutdatedCaches, createHandlerBoundToURL, precacheAndRoute } from 'workbox-precaching'
import { NavigationRoute, registerRoute } from 'workbox-routing'
import { clientsClaim } from 'workbox-core'

declare const self: ServiceWorkerGlobalScope & { __WB_MANIFEST: Array<{ url: string; revision: string | null }> }

self.skipWaiting()
clientsClaim()
cleanupOutdatedCaches()
precacheAndRoute(self.__WB_MANIFEST)
registerRoute(
  new NavigationRoute(createHandlerBoundToURL('/index.html'), {
    denylist: [/^\/client\/v1/, /^\/media\//, /^\/panel\//],
  }),
)

type PushPayload = {
  title?: string
  body?: string
  url?: string
  tag?: string
  kind?: string
  icon?: string
  badge?: string
  image?: string
  badge_count?: number
  ts?: number
  nid?: string
}

const API_BASE: string = (import.meta.env.VITE_API_BASE as string | undefined) || '/client/v1'
const DEFAULT_ICON = '/icons/pwa-192.png?v=7'
const DEFAULT_BADGE = '/icons/badge-96.png?v=1'

self.addEventListener('push', (event: PushEvent) => {
  let data: PushPayload = {}
  try {
    data = event.data ? (event.data.json() as PushPayload) : {}
  } catch {
    data = { body: event.data?.text() || '' }
  }

  const title = data.title || 'کلینیک حیدری'
  const options: NotificationOptions & { image?: string; renotify?: boolean; vibrate?: number[]; timestamp?: number } = {
    body: data.body || '',
    icon: data.icon || DEFAULT_ICON,
    badge: data.badge || DEFAULT_BADGE,
    tag: data.tag || undefined,
    // a new chat message with the same tag should still buzz the phone
    renotify: Boolean(data.tag),
    dir: 'rtl',
    lang: 'fa',
    vibrate: [120, 60, 120],
    timestamp: data.ts || Date.now(),
    data: { url: data.url || '/home', kind: data.kind || 'message' },
  }
  if (data.image) options.image = data.image

  const tasks: Promise<unknown>[] = [self.registration.showNotification(title, options)]

  // App-icon badge (installed app on Android / iOS 16.4+)
  const nav = self.navigator as Navigator & { setAppBadge?: (n?: number) => Promise<void> }
  if (typeof data.badge_count === 'number' && nav.setAppBadge) {
    tasks.push(nav.setAppBadge(data.badge_count).catch(() => undefined))
  }

  // Let an open app refresh its data (unread counts, chat) without a reload.
  tasks.push(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      list.forEach((c) => c.postMessage({ type: 'hd-push', kind: data.kind, url: data.url }))
    }),
  )

  // delivery receipt → the clinic can see which pushes really reached the phone
  if (data.nid) {
    tasks.push(
      fetch(`${API_BASE}/push/ack`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ nid: data.nid }),
      }).catch(() => undefined),
    )
  }

  event.waitUntil(Promise.all(tasks))
})

self.addEventListener('notificationclick', (event: NotificationEvent) => {
  event.notification.close()
  const path: string = (event.notification.data && event.notification.data.url) || '/home'
  const target = new URL(path.startsWith('/') ? path : '/home', self.location.origin).href

  event.waitUntil(
    (async () => {
      const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      for (const client of windows) {
        if (new URL(client.url).origin !== self.location.origin) continue
        await client.focus().catch(() => undefined)
        // SPA navigation inside the already-open app (keeps state, no reload)
        client.postMessage({ type: 'hd-navigate', url: path })
        return
      }
      await self.clients.openWindow(target)
    })(),
  )
})

// The browser rotated our push subscription: re-subscribe and tell the server (no auth token here).
self.addEventListener('pushsubscriptionchange', (event: Event) => {
  const e = event as Event & { oldSubscription?: PushSubscription | null; newSubscription?: PushSubscription | null; waitUntil: (p: Promise<unknown>) => void }
  e.waitUntil(
    (async () => {
      const oldSub = e.oldSubscription
      if (!oldSub) return
      const newSub =
        e.newSubscription ||
        (await self.registration.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: oldSub.options.applicationServerKey,
        }))
      const json = newSub.toJSON()
      await fetch(`${API_BASE}/push/resubscribe`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ old_endpoint: oldSub.endpoint, endpoint: json.endpoint, keys: json.keys }),
      }).catch(() => undefined)
    })(),
  )
})
