import { formatJalaliFull, toFaDigits } from '@heidari/ui'

export type LogDayBlockReason = 'future' | 'before_start' | 'after_end' | 'no_program'

export interface LogDayGate {
  canLog: boolean
  reason: LogDayBlockReason | null
  /** Whole days from today until the selected day (future only). */
  daysUntil: number
  title: string
  body: string
  showGoToday: boolean
}

export function diffIsoDays(fromIso: string, toIso: string): number {
  const a = Date.parse(`${fromIso}T12:00:00`)
  const b = Date.parse(`${toIso}T12:00:00`)
  if (Number.isNaN(a) || Number.isNaN(b)) return 0
  return Math.round((b - a) / 86_400_000)
}

/**
 * Food logging is allowed only on today-or-past days inside the active program window.
 */
export function evaluateLogDay(opts: {
  day: string
  today: string
  startsOn?: string | null
  endsOn?: string | null
}): LogDayGate {
  const { day, today, startsOn, endsOn } = opts

  if (!startsOn || !endsOn) {
    return {
      canLog: false,
      reason: 'no_program',
      daysUntil: 0,
      title: 'برنامهٔ فعالی نداری',
      body: 'برای ثبت غذا باید دورهٔ فعالی داشته باشی.',
      showGoToday: false,
    }
  }

  if (day < startsOn) {
    return {
      canLog: false,
      reason: 'before_start',
      daysUntil: 0,
      title: 'برنامه‌ات هنوز شروع نشده',
      body: `این روز خارج از روزهای بسته است. ثبت غذا از ${formatJalaliFull(startsOn)} ممکن است.`,
      showGoToday: day !== today,
    }
  }

  if (day > endsOn) {
    return {
      canLog: false,
      reason: 'after_end',
      daysUntil: 0,
      title: 'خارج از بازهٔ برنامه',
      body: `ثبت غذا فقط تا ${formatJalaliFull(endsOn)} مجاز است.`,
      showGoToday: day !== today,
    }
  }

  if (day > today) {
    const daysUntil = Math.max(1, diffIsoDays(today, day))
    const when = formatJalaliFull(day)
    return {
      canLog: false,
      reason: 'future',
      daysUntil,
      title: `هنوز ${toFaDigits(daysUntil)} روز مانده تا ${when} که بتونی غذا ثبت کنی`,
      body: 'اگر می‌خوای غذا ثبت کنی برو به امروز',
      showGoToday: true,
    }
  }

  return {
    canLog: true,
    reason: null,
    daysUntil: 0,
    title: '',
    body: '',
    showGoToday: false,
  }
}

/** True when the selected log day is before Tehran "today" (past backfill). */
export function isPastLogDay(day: string, today: string): boolean {
  return Boolean(day && today && day < today)
}

/**
 * Confirmation copy when submitting a food log for a past day inside the program window.
 * X = target past date (Jalali full).
 */
export function pastDayConfirmCopy(day: string): { title: string; body: string } {
  const when = formatJalaliFull(day)
  return {
    title: `الان روز ${when} هستی و این غذا برای امروز ثبت نمی‌شود`,
    body: 'اگر این همان روزی است که می‌خوای ثبت کنی، تأیید کن. در غیر این صورت برو به امروز.',
  }
}
