import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  PWA_DISMISSED_KEY,
  PWA_INSTALLED_KEY,
  initPwaInstallCapture,
  markPwaDismissed,
  markPwaInstalled,
  promptNativeInstall,
  resetPwaInstallStateForTests,
  usePwaInstallOffer,
} from '../src/utils/pwaInstall'

describe('pwaInstall', () => {
  beforeEach(() => {
    resetPwaInstallStateForTests()
    vi.unstubAllGlobals()
  })

  it('persists dismissed and installed flags in localStorage', () => {
    markPwaDismissed()
    expect(localStorage.getItem(PWA_DISMISSED_KEY)).toBe('1')
    markPwaInstalled()
    expect(localStorage.getItem(PWA_INSTALLED_KEY)).toBe('1')
  })

  it('does not offer after dismiss', () => {
    markPwaDismissed()
    const { shouldOffer } = usePwaInstallOffer()
    expect(shouldOffer.value).toBe(false)
  })

  it('captures beforeinstallprompt and can prompt once', async () => {
    localStorage.clear()
    const prompt = vi.fn(async () => {})
    const userChoice = Promise.resolve({ outcome: 'accepted' as const, platform: 'web' })
    initPwaInstallCapture()

    const event = new Event('beforeinstallprompt') as Event & {
      prompt: typeof prompt
      userChoice: typeof userChoice
      preventDefault: () => void
    }
    Object.assign(event, { prompt, userChoice })
    window.dispatchEvent(event)

    const { canNativeInstall, shouldOffer } = usePwaInstallOffer()
    expect(canNativeInstall.value).toBe(true)
    expect(shouldOffer.value).toBe(true)

    const outcome = await promptNativeInstall()
    expect(outcome).toBe('accepted')
    expect(localStorage.getItem(PWA_INSTALLED_KEY)).toBe('1')
    expect(usePwaInstallOffer().shouldOffer.value).toBe(false)
  })
})
