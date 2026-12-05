import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  beginMediaCapture,
  canGoBack,
  endMediaCapture,
  fallbackForRoute,
  goAppBack,
  isMediaCaptureActive,
  isStandaloneDisplay,
  resetMediaCaptureForTests,
} from '../src/utils/navigation'

describe('navigation helpers', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    resetMediaCaptureForTests()
  })

  it('maps article to blog and log photo to /log', () => {
    expect(fallbackForRoute({ name: 'article', path: '/blog/x' })).toBe('/blog')
    expect(fallbackForRoute({ name: 'log-photo', path: '/log/photo' })).toBe('/log')
    expect(fallbackForRoute({ name: 'log-manual', path: '/log/manual' })).toBe('/log')
    expect(fallbackForRoute({ name: 'home', path: '/home' })).toBe('/home')
  })

  it('canGoBack reads vue-router history.state.back', () => {
    vi.spyOn(window.history, 'state', 'get').mockReturnValue({ back: '/home', current: '/blog/a' })
    expect(canGoBack()).toBe(true)
    vi.spyOn(window.history, 'state', 'get').mockReturnValue({ back: null, current: '/home' })
    expect(canGoBack()).toBe(false)
  })

  it('goAppBack uses router.back when stack exists, else replace fallback', () => {
    const back = vi.fn()
    const replace = vi.fn()
    const router = {
      back,
      replace,
      currentRoute: { value: { name: 'article', path: '/blog/a', fullPath: '/blog/a' } },
    } as any

    vi.spyOn(window.history, 'state', 'get').mockReturnValue({ back: '/blog', current: '/blog/a' })
    goAppBack(router, '/blog')
    expect(back).toHaveBeenCalledOnce()
    expect(replace).not.toHaveBeenCalled()

    back.mockClear()
    vi.spyOn(window.history, 'state', 'get').mockReturnValue({ back: null, current: '/blog/a' })
    goAppBack(router, '/blog')
    expect(back).not.toHaveBeenCalled()
    expect(replace).toHaveBeenCalledWith('/blog')
  })

  it('isStandaloneDisplay is false in normal browser test env', () => {
    expect(isStandaloneDisplay()).toBe(false)
  })

  it('media capture flag stays active through post-close grace (iOS camera return)', () => {
    expect(isMediaCaptureActive()).toBe(false)
    beginMediaCapture()
    expect(isMediaCaptureActive()).toBe(true)
    endMediaCapture({ graceMs: 5000 })
    expect(isMediaCaptureActive()).toBe(true)
    endMediaCapture({ graceMs: 0 })
    // grace 0 ends immediately after open cleared
    expect(isMediaCaptureActive()).toBe(false)
  })
})
