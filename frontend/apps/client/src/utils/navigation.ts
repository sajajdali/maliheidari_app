import type { Router, RouteLocationNormalizedLoaded } from 'vue-router'

type VueHistoryState = {
  back?: string | null
  current?: string
  forward?: string | null
  position?: number
  replaced?: boolean
  scroll?: unknown
  __heidariGuard?: boolean
}

const ROOT_ROUTE_NAMES = new Set(['home', 'main', 'expired', 'login-code', 'new-user'])
const DETAIL_ROUTE_NAMES = new Set([
  'article',
  'blog',
  'log-choose',
  'log-photo',
  'log-manual',
  'messages',
  'calendar',
  'chat',
  'profile',
  'renew',
])

/**
 * iOS / Android WebView often fires pagehide, visibilitychange, and sometimes
 * a synthetic history pop when opening <input type="file" capture>. While the
 * system camera/gallery sheet is up, route leaves and history soft-lands must
 * be suppressed so /log/photo is not replaced away.
 */
let mediaCaptureOpen = false
let mediaCaptureGraceUntil = 0

/** Mark native file/camera picker as open (call right before input.click()). */
export function beginMediaCapture(): void {
  mediaCaptureOpen = true
  mediaCaptureGraceUntil = 0
}

/**
 * Clear picker-open state. Pass graceMs so late popstate/visibility after the
 * sheet closes (common on iOS) still blocks soft-land for a short window.
 */
export function endMediaCapture(options?: { graceMs?: number }): void {
  mediaCaptureOpen = false
  const grace = options?.graceMs ?? 1200
  mediaCaptureGraceUntil = Date.now() + Math.max(0, grace)
}

/** True while the OS file/camera UI is up, or within the post-close grace window. */
export function isMediaCaptureActive(): boolean {
  return mediaCaptureOpen || Date.now() < mediaCaptureGraceUntil
}

/** Test-only reset. */
export function resetMediaCaptureForTests(): void {
  mediaCaptureOpen = false
  mediaCaptureGraceUntil = 0
}

function displayModeMatches(query: string): boolean {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return false
  try {
    return window.matchMedia(query).matches
  } catch {
    return false
  }
}

/** True when running as installed PWA / iOS Add to Home Screen. */
export function isStandaloneDisplay(): boolean {
  if (typeof window === 'undefined') return false
  const nav = window.navigator as Navigator & { standalone?: boolean }
  return (
    Boolean(nav.standalone) ||
    displayModeMatches('(display-mode: standalone)') ||
    displayModeMatches('(display-mode: fullscreen)') ||
    displayModeMatches('(display-mode: minimal-ui)')
  )
}

export function canGoBack(): boolean {
  if (typeof window === 'undefined') return false
  const state = window.history.state as VueHistoryState | null
  return Boolean(state?.back)
}

export function fallbackForRoute(route: Pick<RouteLocationNormalizedLoaded, 'name' | 'path'>): string {
  const name = String(route.name || '')
  if (name === 'article') return '/blog'
  if (name === 'log-photo' || name === 'log-manual') return '/log'
  if (name === 'log-choose' || name === 'blog') return '/home'
  if (DETAIL_ROUTE_NAMES.has(name)) return '/home'
  return '/home'
}

/** In-app back: prefer history, otherwise replace to a safe fallback (never leave the SPA). */
export function goAppBack(router: Router, fallback?: string): void {
  const fb = fallback ?? fallbackForRoute(router.currentRoute.value)
  if (canGoBack()) {
    router.back()
    return
  }
  if (router.currentRoute.value.fullPath !== fb) {
    void router.replace(fb)
  }
}

/**
 * Keep browser / PWA chrome «بازگشت» inside the app.
 *
 * Compatible with installable PWAs (`display: standalone`):
 * - Does not touch beforeinstallprompt, SW, or manifest.
 * - Only arms a pushState buffer when the Vue Router stack has no `back`
 *   (bottom of history). Never stacks a guard on top of detail pages, so
 *   one Back still leaves Article → Blog/Home and Log photo → /log.
 * - In standalone, that bottom buffer is what stops Back from closing the app.
 */
export function installPwaHistoryGuard(router: Router): () => void {
  if (typeof window === 'undefined') {
    return () => {}
  }

  let seeding = false

  function readState(): VueHistoryState | null {
    return (window.history.state as VueHistoryState | null) || null
  }

  /** Buffer entry only at history bottom — same URL, preserves Vue Router fields. */
  function armExitGuard(): void {
    const state = readState()
    if (state?.__heidariGuard) return
    if (canGoBack()) return
    try {
      const current = state?.current || window.location.pathname + window.location.search + window.location.hash
      window.history.pushState(
        {
          ...(state || {}),
          back: state?.back ?? null,
          current,
          forward: null,
          position: typeof state?.position === 'number' ? state.position + 1 : (window.history.length || 1),
          replaced: false,
          __heidariGuard: true,
        },
        '',
        window.location.href
      )
    } catch {
      // Private mode / quota — soft goAppBack fallbacks still apply.
    }
  }

  async function seedDetailStack(route: RouteLocationNormalizedLoaded): Promise<void> {
    if (seeding) return
    // Never replace away from a detail route while the OS camera/gallery is open.
    if (isMediaCaptureActive()) {
      armExitGuard()
      return
    }
    const name = String(route.name || '')
    if (!DETAIL_ROUTE_NAMES.has(name) || ROOT_ROUTE_NAMES.has(name)) return
    if (canGoBack()) return

    const fallback = fallbackForRoute(route)
    const target = route.fullPath
    if (!fallback || fallback === target) {
      armExitGuard()
      return
    }

    seeding = true
    try {
      await router.replace(fallback)
      await router.push(target)
    } finally {
      seeding = false
    }
  }

  const onPopState = (): void => {
    // Vue Router handles the pop first (listener registered at createWebHistory).
    // If we are now at the bottom, re-arm so the next Back cannot leave /
    // close standalone. If a detail somehow lost its prior entry, soft-land.
    queueMicrotask(() => {
      if (seeding) return
      // Camera/file picker on iOS often pops or empties history; do not soft-land
      // off /log/photo (or other details) — only re-arm the exit buffer.
      if (isMediaCaptureActive()) {
        if (!canGoBack()) armExitGuard()
        return
      }
      if (canGoBack()) return

      const route = router.currentRoute.value
      const name = String(route.name || '')
      if (DETAIL_ROUTE_NAMES.has(name) && !ROOT_ROUTE_NAMES.has(name)) {
        const fb = fallbackForRoute(route)
        if (route.fullPath !== fb) {
          void router.replace(fb).then(() => armExitGuard())
          return
        }
      }
      armExitGuard()
    })
  }

  const stopAfterEach = router.afterEach((to) => {
    if (seeding) return
    if (isMediaCaptureActive()) {
      if (!canGoBack()) armExitGuard()
      return
    }
    if (!canGoBack() && DETAIL_ROUTE_NAMES.has(String(to.name || ''))) {
      void seedDetailStack(to)
      return
    }
    // Only buffer when stack is empty (home after login, etc.) — safe for standalone.
    if (!canGoBack()) armExitGuard()
  })

  void router.isReady().then(() => {
    void seedDetailStack(router.currentRoute.value).then(() => {
      if (!canGoBack()) armExitGuard()
    })
  })

  window.addEventListener('popstate', onPopState)

  return () => {
    stopAfterEach()
    window.removeEventListener('popstate', onPopState)
  }
}
