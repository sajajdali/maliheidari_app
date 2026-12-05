/* Self-destroying SW: clears legacy precaches (green-leaf era) then unregisters.
 * Kept at /sw.js so browsers still registered to the old filename pick this up
 * once Arvan/nginx revalidate the URL. Real PWA SW is sw-leaf7.js. */
self.addEventListener('install', (event) => {
  self.skipWaiting()
  event.waitUntil(Promise.resolve())
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      try {
        const keys = await caches.keys()
        await Promise.all(keys.map((k) => caches.delete(k)))
      } catch (_) {}
      try {
        await self.registration.unregister()
      } catch (_) {}
      try {
        const clients = await self.clients.matchAll({ type: 'window' })
        for (const client of clients) {
          if ('navigate' in client) client.navigate(client.url)
        }
      } catch (_) {}
    })(),
  )
})
