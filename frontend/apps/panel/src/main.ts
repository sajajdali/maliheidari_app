import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'
import '@heidari/ui/fonts.css'
import '@heidari/ui/tokens.css'
import '@heidari/ui/panel.css'
import App from './App.vue'
import { router } from './router'

const app = createApp(App)
app.use(createPinia())
app.use(router)
app.use(VueQueryPlugin)
app.mount('#app')

// keep this device's chat-notification subscription fresh (only when logged in and already allowed)
import('./api').then(({ getPanelToken }) => {
  if (getPanelToken()) import('./utils/staffPush').then((m) => m.syncStaffPush())
})
