<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import { AppUpdateBanner, ToastHost } from '@heidari/ui'
import { APP_BUILD } from './version'
import PanelShell from './components/PanelShell.vue'
import { usePanelAuthStore } from './stores/auth'
import { usePanelToastStore } from './stores/toast'
import { registerPanelApiHooks } from './api'

const route = useRoute()
const router = useRouter()
const auth = usePanelAuthStore()
const toast = usePanelToastStore()

registerPanelApiHooks({
  onUnauthorized: () => {
    auth.clearAuth()
    if (route.path !== '/login') router.replace('/login')
  },
})
</script>

<template>
  <router-view v-if="route.meta.guest" />
  <PanelShell v-else>
    <router-view />
  </PanelShell>
  <ToastHost :items="toast.items" @dismiss="toast.dismiss" />
  <AppUpdateBanner :build="APP_BUILD" />
</template>
