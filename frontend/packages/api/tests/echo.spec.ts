import { describe, expect, it } from 'vitest'
import { broadcastAuthURL, isEchoConfigured } from '../src/echo'

describe('broadcastAuthURL', () => {
  it('uses absolute override when provided', () => {
    expect(broadcastAuthURL('https://api.example.com/client/v1', 'https://api.example.com/broadcasting/auth'))
      .toBe('https://api.example.com/broadcasting/auth')
  })

  it('derives auth URL from client API base', () => {
    expect(broadcastAuthURL('https://api.maliheidari.ir/client/v1'))
      .toBe('https://api.maliheidari.ir/broadcasting/auth')
  })

  it('derives auth URL from panel API base', () => {
    expect(broadcastAuthURL('https://api.maliheidari.ir/panel/v1/'))
      .toBe('https://api.maliheidari.ir/broadcasting/auth')
  })

  it('uses same-origin path for relative API bases', () => {
    expect(broadcastAuthURL('/client/v1')).toBe('/broadcasting/auth')
  })
})

describe('isEchoConfigured', () => {
  it('requires key and host', () => {
    expect(isEchoConfigured({ key: '', host: 'api.example.com' })).toBe(false)
    expect(isEchoConfigured({ key: 'k', host: '' })).toBe(false)
    expect(isEchoConfigured({ key: 'k', host: 'api.example.com' })).toBe(true)
  })
})

describe('createEchoClient options', () => {
  it('broadcastAuthURL helpers stay absolute for prod API bases', () => {
    expect(broadcastAuthURL('https://api.maliheidari.ir/client/v1')).toContain('/broadcasting/auth')
  })
})
