import { createApp, watch } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'
import '@heidari/ui/fonts.css'
import '@heidari/ui/tokens.css'
import '@heidari/ui/client.css'
import App from './App.vue'
import router from './router'
import { registerClientApiHooks } from './api'
import { useClientAuthStore } from './stores/auth'
import { installPwaHistoryGuard } from './utils/navigation'
import { initPwaInstallCapture } from './utils/pwaInstall'
import { installPushBridge, syncPushSubscription } from './utils/push'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)
app.use(VueQueryPlugin)

// Capture beforeinstallprompt early (Profile shows the one-time offer).
initPwaInstallCapture()

// Keep chrome/PWA Back inside the SPA (standalone-safe; does not affect install prompt).
installPwaHistoryGuard(router)

registerClientApiHooks({
  onUnauthorized: () => {
    const auth = useClientAuthStore(pinia)
    auth.clearAuth()
    if (router.currentRoute.value.name !== 'main') {
      router.replace({ name: 'main' })
    }
  },
  onSubscriptionExpired: () => {
    const auth = useClientAuthStore(pinia)
    if (auth.client) {
      auth.client.has_active_program = false
    }
    if (!['expired', 'renew'].includes(String(router.currentRoute.value.name))) {
      router.replace({ name: 'expired' })
    }
  },
})

// Phone notifications: tap → open the right page; after login make sure this phone is registered.
installPushBridge(router)
{
  const auth = useClientAuthStore(pinia)
  watch(
    () => auth.client?.id,
    (id) => {
      if (id) void syncPushSubscription()
    },
    { immediate: true },
  )
}

app.mount('#app')
