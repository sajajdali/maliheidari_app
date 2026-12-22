/* Heidari panel service worker: only shows chat notifications for staff. */
self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()))

self.addEventListener('push', (event) => {
  let d = {}
  try {
    d = event.data ? event.data.json() : {}
  } catch {
    d = { title: 'پیام جدید', body: event.data ? event.data.text() : '' }
  }
  const title = d.title || 'پیام جدید در چت'
  event.waitUntil(
    self.registration.showNotification(title, {
      body: d.body || '',
      icon: d.icon || '/icons/apple-touch-icon.png',
      badge: '/icons/favicon-32.png',
      tag: d.tag || 'chat',
      renotify: true,
      dir: 'rtl',
      lang: 'fa',
      data: { url: d.url || '/chat' },
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const url = (event.notification.data && event.notification.data.url) || '/chat'
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
      for (const w of wins) {
        if ('focus' in w) {
          w.navigate ? w.navigate(url).catch(() => {}) : null
          return w.focus()
        }
      }
      return self.clients.openWindow(url)
    }),
  )
})
