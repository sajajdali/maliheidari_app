import { describe, it, expect, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useClientAuthStore } from '../src/stores/auth'

describe('client auth store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
  })

  it('tracks session and active program state', () => {
    const store = useClientAuthStore()
    expect(store.isAuthenticated).toBe(false)
    expect(store.hasActiveProgram).toBe(false)

    store.setSession('tok-1', {
      id: 1,
      code: 'HC-1001',
      first_name: 'سارا',
      last_name: 'محمدی',
      full_name: 'سارا محمدی',
      mobile: '09121112233',
      gender: 'female',
      status: 'active',
      has_active_program: true,
      height_cm: 165,
      chat_enabled: true,
      program: null,
    })

    expect(store.isAuthenticated).toBe(true)
    expect(store.hasActiveProgram).toBe(true)
    expect(localStorage.getItem('hc_client_token')).toBe('tok-1')

    store.clearAuth()
    expect(store.isAuthenticated).toBe(false)
    expect(localStorage.getItem('hc_client_token')).toBeNull()
  })
})
