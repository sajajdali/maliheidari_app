<script setup lang="ts">
import { AppUpdateBanner, ToastHost } from '@heidari/ui'
import { APP_BUILD } from './version'
import { useToastStore } from './stores/toast'
import AppLoader from './components/AppLoader.vue'

const toast = useToastStore()
</script>

<template>
  <div class="hc-client-bg" dir="rtl">
    <div class="hc-phone-shell">
      <RouterView />
    </div>
    <ToastHost :items="toast.items" @dismiss="toast.dismiss" />
    <AppLoader />
    <AppUpdateBanner :build="APP_BUILD" :bottom="104" />
  </div>
</template>
