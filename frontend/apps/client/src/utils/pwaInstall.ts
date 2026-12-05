import { computed, readonly, ref, shallowRef } from 'vue'
import { isStandaloneDisplay } from './navigation'

export const PWA_DISMISSED_KEY = 'heidari.pwa.installDismissed'
export const PWA_INSTALLED_KEY = 'heidari.pwa.installed'

type BeforeInstallPromptEvent = Event & {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>
}

const deferredPrompt = shallowRef<BeforeInstallPromptEvent | null>(null)
const installedFlag = ref(false)
const dismissedFlag = ref(false)
let listening = false
let stopListening: (() => void) | null = null

/** Test-only: clear in-memory + storage install state. */
export function resetPwaInstallStateForTests(): void {
  stopListening?.()
  stopListening = null
  listening = false
  deferredPrompt.value = null
  installedFlag.value = false
  dismissedFlag.value = false
  try {
    localStorage.removeItem(PWA_DISMISSED_KEY)
    localStorage.removeItem(PWA_INSTALLED_KEY)
  } catch {
    // ignore
  }
}

function readStorage(key: string): boolean {
  try {
    return localStorage.getItem(key) === '1'
  } catch {
    return false
  }
}

function writeStorage(key: string): void {
  try {
    localStorage.setItem(key, '1')
  } catch {
    // private mode / quota
  }
}

export function isIosSafari(): boolean {
  if (typeof navigator === 'undefined') return false
  const ua = navigator.userAgent || ''
  const iOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
  const webkit = /WebKit/.test(ua)
  const notOther = !/CriOS|FxiOS|EdgiOS|OPiOS|OPT\//.test(ua)
  return iOS && webkit && notOther
}

export function markPwaInstalled(): void {
  installedFlag.value = true
  writeStorage(PWA_INSTALLED_KEY)
  deferredPrompt.value = null
}

export function markPwaDismissed(): void {
  dismissedFlag.value = true
  writeStorage(PWA_DISMISSED_KEY)
  deferredPrompt.value = null
}

/** Capture beforeinstallprompt early (once) so Profile can still use it. */
export function initPwaInstallCapture(): () => void {
  if (typeof window === 'undefined') {
    return () => {}
  }
  installedFlag.value = readStorage(PWA_INSTALLED_KEY) || isStandaloneDisplay()
  dismissedFlag.value = readStorage(PWA_DISMISSED_KEY)
  if (listening) {
    return stopListening || (() => {})
  }
  listening = true

  const onBeforeInstall = (event: Event) => {
    event.preventDefault()
    deferredPrompt.value = event as BeforeInstallPromptEvent
  }

  const onAppInstalled = () => {
    markPwaInstalled()
  }

  window.addEventListener('beforeinstallprompt', onBeforeInstall)
  window.addEventListener('appinstalled', onAppInstalled)

  stopListening = () => {
    window.removeEventListener('beforeinstallprompt', onBeforeInstall)
    window.removeEventListener('appinstalled', onAppInstalled)
    listening = false
    stopListening = null
  }
  return stopListening
}

export async function promptNativeInstall(): Promise<'accepted' | 'dismissed' | 'unavailable'> {
  const event = deferredPrompt.value
  if (!event) return 'unavailable'
  try {
    await event.prompt()
    const choice = await event.userChoice
    deferredPrompt.value = null
    if (choice.outcome === 'accepted') {
      markPwaInstalled()
      return 'accepted'
    }
    markPwaDismissed()
    return 'dismissed'
  } catch {
    return 'unavailable'
  }
}

/** Should Profile show the one-time install card? Never nag after dismiss/install/standalone. */
export function usePwaInstallOffer() {
  const canNativeInstall = computed(() => Boolean(deferredPrompt.value))
  const isIos = computed(() => isIosSafari())
  const alreadyHandled = computed(
    () => installedFlag.value || dismissedFlag.value || isStandaloneDisplay() || readStorage(PWA_INSTALLED_KEY) || readStorage(PWA_DISMISSED_KEY)
  )
  const shouldOffer = computed(() => {
    if (alreadyHandled.value) return false
    // Chromium: wait for beforeinstallprompt; iOS Safari: show A2HS instructions.
    if (canNativeInstall.value) return true
    if (isIos.value) return true
    return false
  })

  return {
    deferredPrompt: readonly(deferredPrompt),
    canNativeInstall,
    isIos,
    shouldOffer,
    promptNativeInstall,
    markPwaDismissed,
    markPwaInstalled,
  }
}
