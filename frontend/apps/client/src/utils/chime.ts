/**
 * Soft two-note chime + vibration for "you have a new message".
 * iOS only allows audio after a user touch, so the audio context is unlocked on the first tap.
 */
let ctx: AudioContext | null = null

function getCtx(): AudioContext | null {
  if (ctx) return ctx
  const AC = (window as any).AudioContext || (window as any).webkitAudioContext
  if (!AC) return null
  try {
    ctx = new AC()
  } catch {
    ctx = null
  }
  return ctx
}

export function unlockChimeOnFirstTouch() {
  const unlock = () => {
    const c = getCtx()
    if (c && c.state === 'suspended') c.resume().catch(() => null)
    // a silent blip fully unlocks iOS
    if (c) {
      const o = c.createOscillator()
      const g = c.createGain()
      g.gain.value = 0
      o.connect(g).connect(c.destination)
      o.start()
      o.stop(c.currentTime + 0.01)
    }
    window.removeEventListener('pointerdown', unlock)
    window.removeEventListener('touchend', unlock)
  }
  window.addEventListener('pointerdown', unlock, { once: true })
  window.addEventListener('touchend', unlock, { once: true })
}

export function playChime() {
  try {
    navigator.vibrate?.([60, 70, 90])
  } catch {}
  const c = getCtx()
  if (!c) return
  if (c.state === 'suspended') c.resume().catch(() => null)
  const now = c.currentTime
  for (const [i, f] of [880, 1318.5].entries()) {
    const o = c.createOscillator()
    const g = c.createGain()
    o.type = 'sine'
    o.frequency.value = f
    const t = now + i * 0.16
    g.gain.setValueAtTime(0.0001, t)
    g.gain.exponentialRampToValueAtTime(0.22, t + 0.02)
    g.gain.exponentialRampToValueAtTime(0.0001, t + 0.55)
    o.connect(g).connect(c.destination)
    o.start(t)
    o.stop(t + 0.6)
  }
}
