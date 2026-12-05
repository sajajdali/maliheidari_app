<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import { ToastHost } from '@heidari/ui'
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
</template>
