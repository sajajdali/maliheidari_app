import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { StaffUser } from '@heidari/api'
import { getPanelToken, panelApi, setPanelToken } from '../api'

export const usePanelAuthStore = defineStore('panelAuth', () => {
  const token = ref<string | null>(getPanelToken())
  const staff = ref<StaffUser | null>(null)
  const initialized = ref(false)

  const isAuthenticated = computed(() => Boolean(token.value && staff.value))

  function can(permission: string | string[]): boolean {
    if (!staff.value) return false
    if (staff.value.is_owner) return true
    const perms = staff.value.permissions || []
    if (Array.isArray(permission)) {
      return permission.some((p) => perms.includes(p))
    }
    return perms.includes(permission)
  }

  async function fetchMe(): Promise<StaffUser | null> {
    if (!token.value) {
      initialized.value = true
      return null
    }
    try {
      const { data } = await panelApi.get('/auth/me')
      staff.value = data.staff
      initialized.value = true
      return data.staff
    } catch {
      clearAuth()
      initialized.value = true
      return null
    }
  }

  function setSession(newToken: string, newStaff: StaffUser) {
    token.value = newToken
    staff.value = newStaff
    setPanelToken(newToken)
    initialized.value = true
  }

  function clearAuth() {
    token.value = null
    staff.value = null
    setPanelToken(null)
  }

  async function logout() {
    try {
      await panelApi.post('/auth/logout')
    } catch {
      // ignore
    }
    clearAuth()
  }

  return {
    token,
    staff,
    initialized,
    isAuthenticated,
    can,
    fetchMe,
    setSession,
    clearAuth,
    logout,
  }
})
