import { describe, it, expect, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { usePanelAuthStore } from '../src/stores/auth'

describe('panel auth store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
  })

  it('checks owner bypass and granular staff permissions', () => {
    const store = usePanelAuthStore()
    expect(store.can('clients.create')).toBe(false)

    store.setSession('tok-owner', {
      id: 1,
      name: 'ملیحه حیدری',
      username: 'm.heidari',
      mobile: '09120000001',
      is_owner: true,
      is_active: true,
      must_change_password: false,
      roles: ['owner'],
      permissions: [],
    })
    expect(store.can('settings.manage')).toBe(true)

    store.setSession('tok-exp', {
      id: 3,
      name: 'کارشناس ۱',
      username: 'expert.1',
      mobile: '09120000003',
      is_owner: false,
      is_active: true,
      must_change_password: false,
      roles: ['expert'],
      permissions: ['clients.view.own', 'chat.own'],
    })
    expect(store.can('clients.view.own')).toBe(true)
    expect(store.can(['clients.view.all', 'clients.view.own'])).toBe(true)
    expect(store.can('settings.manage')).toBe(false)
  })
})
