import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { ClientUser, ClinicInfo } from '@heidari/api'
import { clientApi, getClientToken, setClientToken } from '../api'
import { detachPushOnLogout } from '../utils/push'

const ME_CACHE_KEY = 'hc_client_me'
function saveCachedMe(c: ClientUser, cl: ClinicInfo | null) {
  try {
    localStorage.setItem(ME_CACHE_KEY, JSON.stringify({ client: c, clinic: cl }))
  } catch {
    /* storage full / private mode */
  }
}
function loadCachedMe(): { client: ClientUser; clinic: ClinicInfo | null } | null {
  try {
    const raw = localStorage.getItem(ME_CACHE_KEY)
    return raw ? JSON.parse(raw) : null
  } catch {
    return null
  }
}

export const useClientAuthStore = defineStore('clientAuth', () => {
  const token = ref<string | null>(getClientToken())
  const client = ref<ClientUser | null>(null)
  const clinic = ref<ClinicInfo | null>(null)
  const initialized = ref(false)
  const pendingMobile = ref<string>('')
  const pendingDevCode = ref<string | null>(null)

  const isAuthenticated = computed(() => Boolean(token.value && client.value))
  const hasActiveProgram = computed(() => Boolean(client.value?.has_active_program))

  /**
   * Stay logged in: the token is only dropped when the server says it is invalid (401).
   * A weak connection, timeout or a server restart during deploy must never log the user out;
   * then we retry and, if still offline, continue with the last known profile.
   */
  async function fetchMe(): Promise<ClientUser | null> {
    if (!token.value) {
      initialized.value = true
      return null
    }
    for (let attempt = 0; attempt < 3; attempt++) {
      try {
        const { data } = await clientApi.get('/me')
        client.value = data.client
        clinic.value = data.clinic
        saveCachedMe(data.client, data.clinic)
        initialized.value = true
        return data.client
      } catch (err: any) {
        if (err?.response?.status === 401) {
          clearAuth()
          initialized.value = true
          return null
        }
        if (attempt < 2) await new Promise((r) => setTimeout(r, 800 * (attempt + 1)))
      }
    }
    // network / server trouble: keep the session with the cached profile
    const cached = loadCachedMe()
    if (cached) {
      client.value = cached.client
      clinic.value = cached.clinic ?? clinic.value
    }
    initialized.value = true
    return client.value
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
    saveCachedMe(newClient, clinic.value)
    initialized.value = true
  }

  function clearAuth() {
    token.value = null
    client.value = null
    setClientToken(null)
    try {
      localStorage.removeItem(ME_CACHE_KEY)
    } catch {
      /* ignore */
    }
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
