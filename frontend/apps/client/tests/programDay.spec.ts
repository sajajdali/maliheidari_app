import { describe, expect, it } from 'vitest'
import {
  diffIsoDays,
  evaluateLogDay,
  isPastLogDay,
  pastDayConfirmCopy,
} from '../src/utils/programDay'

describe('evaluateLogDay', () => {
  const startsOn = '2026-12-05'
  const endsOn = '2026-12-20'
  const today = '2026-12-05'

  it('allows today inside the program window', () => {
    const gate = evaluateLogDay({ day: today, today, startsOn, endsOn })
    expect(gate.canLog).toBe(true)
    expect(gate.reason).toBeNull()
  })

  it('allows past days inside the program window', () => {
    const gate = evaluateLogDay({
      day: '2026-12-05',
      today: '2026-12-07',
      startsOn: '2026-12-01',
      endsOn,
    })
    expect(gate.canLog).toBe(true)
    expect(gate.reason).toBeNull()
  })

  it('blocks future days even inside the program window', () => {
    const gate = evaluateLogDay({ day: '2026-12-07', today, startsOn, endsOn })
    expect(gate.canLog).toBe(false)
    expect(gate.reason).toBe('future')
    expect(gate.daysUntil).toBe(2)
    expect(gate.title).toContain('۲')
    expect(gate.body).toContain('برو به امروز')
    expect(gate.showGoToday).toBe(true)
  })

  it('blocks past days before program start', () => {
    const gate = evaluateLogDay({ day: '2026-12-04', today, startsOn, endsOn })
    expect(gate.canLog).toBe(false)
    expect(gate.reason).toBe('before_start')
    expect(gate.title).toContain('شروع')
  })

  it('blocks days after program end', () => {
    const gate = evaluateLogDay({
      day: '2026-12-21',
      today: '2026-12-21',
      startsOn,
      endsOn,
    })
    expect(gate.canLog).toBe(false)
    expect(gate.reason).toBe('after_end')
  })

  it('diffIsoDays counts calendar days', () => {
    expect(diffIsoDays('2026-12-05', '2026-12-07')).toBe(2)
  })

  it('detects past log days and builds confirm copy with target date', () => {
    expect(isPastLogDay('2026-12-05', '2026-12-07')).toBe(true)
    expect(isPastLogDay('2026-12-07', '2026-12-07')).toBe(false)
    const copy = pastDayConfirmCopy('2026-12-05')
    expect(copy.title).toContain('الان روز')
    expect(copy.title).toContain('این غذا برای امروز ثبت نمی‌شود')
    expect(copy.title).toMatch(/آذر|۵|۱۴۰۵/)
  })
})
