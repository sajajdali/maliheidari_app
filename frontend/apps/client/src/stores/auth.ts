import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { ClientUser, ClinicInfo } from '@heidari/api'
import { clientApi, getClientToken, setClientToken } from '../api'
import { detachPushOnLogout } from '../utils/push'

export const useClientAuthStore = defineStore('clientAuth', () => {
  const token = ref<string | null>(getClientToken())
  const client = ref<ClientUser | null>(null)
  const clinic = ref<ClinicInfo | null>(null)
  const initialized = ref(false)
  const pendingMobile = ref<string>('')
  const pendingDevCode = ref<string | null>(null)

  const isAuthenticated = computed(() => Boolean(token.value && client.value))
  const hasActiveProgram = computed(() => Boolean(client.value?.has_active_program))

  async function fetchMe(): Promise<ClientUser | null> {
    if (!token.value) {
      initialized.value = true
      return null
    }
    try {
      const { data } = await clientApi.get('/me')
      client.value = data.client
      clinic.value = data.clinic
      initialized.value = true
      return data.client
    } catch {
      clearAuth()
      initialized.value = true
      return null
    }
  }

  async function fetchClinicInfo(): Promise<ClinicInfo | null> {
    if (clinic.value) return clinic.value
    try {
      const { data } = await clientApi.get('/clinic/info')
      clinic.value = data
      return data
    } catch {
      return null
    }
  }

  function setSession(newToken: string, newClient: ClientUser) {
    token.value = newToken
    client.value = newClient
    setClientToken(newToken)
    initialized.value = true
  }

  function clearAuth() {
    token.value = null
    client.value = null
    setClientToken(null)
  }

  async function logout() {
    // this phone must stop getting the previous account's notifications
    await detachPushOnLogout()
    try {
      await clientApi.post('/auth/logout')
    } catch {
      // ignore network error on logout
    }
    clearAuth()
  }

  return {
    token,
    client,
    clinic,
    initialized,
    pendingMobile,
    pendingDevCode,
    isAuthenticated,
    hasActiveProgram,
    fetchMe,
    fetchClinicInfo,
    setSession,
    clearAuth,
    logout,
  }
})
