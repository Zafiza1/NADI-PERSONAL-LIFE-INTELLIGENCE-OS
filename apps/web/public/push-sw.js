// Loaded into the generated service worker. Shows reminders and opens the matching screen.
self.addEventListener('push', (event) => {
  let m = {}
  try { m = event.data.json() } catch { /* an unreadable message still has to show something */ }
  event.waitUntil(self.registration.showNotification(m.title || 'NADI', { body: m.body || 'Ada pengingat baru.', tag: m.tag, icon: '/icon-192.png', data: { url: m.url || '/' } }))
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const target = new URL(event.notification.data?.url || '/', self.location.origin)
  if (target.origin !== self.location.origin) return
  event.waitUntil((async () => {
    const [open] = await self.clients.matchAll({ type: 'window' })
    if (!open) return self.clients.openWindow(target.href)
    // The app navigates itself, so an unsaved form is not thrown away by a reload.
    open.postMessage({ type: 'open', path: target.pathname + target.search + target.hash })
    return open.focus()
  })())
})
