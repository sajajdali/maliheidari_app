/**
 * First-login guide: install the app + turn notifications on (the most important thing in this app).
 * Shown automatically on the first visit, and again (max 3 times, 3+ days apart) while notifications are still off.
 * Profile has a button that opens it any time.
 */
import { ref } from 'vue'

const KEY = 'heidari.guide.v1'
const open = ref(false)

type Saved = { count: number; last: number; done: boolean }

function read(): Saved {
  try {
    const v = JSON.parse(localStorage.getItem(KEY) || 'null')
    if (v && typeof v.count === 'number') return v
  } catch {
    /* ignore */
  }
  return { count: 0, last: 0, done: false }
}

function write(v: Saved): void {
  try {
    localStorage.setItem(KEY, JSON.stringify(v))
  } catch {
    /* private mode */
  }
}

/** @param pushOn notifications already work on this device */
export function shouldAutoShowGuide(pushOn: boolean, standalone: boolean): boolean {
  const s = read()
  if (s.done) return false
  if (pushOn && standalone) return false
  if (s.count === 0) return true
  return !pushOn && s.count < 3 && Date.now() - s.last > 3 * 86400 * 1000
}

export function markGuideShown(completed: boolean): void {
  const s = read()
  write({ count: s.count + 1, last: Date.now(), done: s.done || completed })
}

export function useWelcomeGuide() {
  return {
    open,
    show: () => (open.value = true),
    hide: () => (open.value = false),
  }
}
