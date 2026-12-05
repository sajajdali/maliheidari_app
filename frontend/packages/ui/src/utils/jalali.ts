import { toEnDigits, toFaDigits } from './persian'

export const JALALI_MONTHS = [
  'فروردین',
  'اردیبهشت',
  'خرداد',
  'تیر',
  'مرداد',
  'شهریور',
  'مهر',
  'آبان',
  'آذر',
  'دی',
  'بهمن',
  'اسفند',
] as const

const FA_WEEKDAYS = [
  'یک‌شنبه',
  'دوشنبه',
  'سه‌شنبه',
  'چهارشنبه',
  'پنج‌شنبه',
  'جمعه',
  'شنبه',
] as const

const FA_WEEKDAYS_SHORT = ['ی', 'د', 'س', 'چ', 'پ', 'ج', 'ش'] as const

export interface JalaliParts {
  jy: number
  jm: number
  jd: number
}

export interface GregorianParts {
  gy: number
  gm: number
  gd: number
}

/**
 * Exact Gregorian -> Jalali conversion (standard Borjian / Jalaali algorithm).
 */
export function gregorianToJalali(gy: number, gm: number, gd: number): JalaliParts {
  const gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334]
  const gy2 = gm > 2 ? gy + 1 : gy
  let days =
    355666 +
    365 * gy +
    Math.floor((gy2 + 3) / 4) -
    Math.floor((gy2 + 99) / 100) +
    Math.floor((gy2 + 399) / 400) +
    gd +
    gdm[gm - 1]

  let jy = -1595 + 33 * Math.floor(days / 12053)
  days %= 12053
  jy += 4 * Math.floor(days / 1461)
  days %= 1461
  if (days > 365) {
    jy += Math.floor((days - 1) / 365)
    days = (days - 1) % 365
  }
  const jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30)
  const jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30)
  return { jy, jm, jd }
}

/**
 * Exact Jalali -> Gregorian conversion (standard Borjian / Jalaali algorithm).
 */
export function jalaliToGregorian(jy: number, jm: number, jd: number): GregorianParts {
  const jy2 = jy + 1595
  let days =
    -355668 +
    365 * jy2 +
    Math.floor(jy2 / 33) * 8 +
    Math.floor(((jy2 % 33) + 3) / 4) +
    jd +
    (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186)

  let gy = 400 * Math.floor(days / 146097)
  days %= 146097
  if (days > 36524) {
    gy += 100 * Math.floor(--days / 36524)
    days %= 36524
    if (days >= 365) days++
  }
  gy += 4 * Math.floor(days / 1461)
  days %= 1461
  if (days > 365) {
    gy += Math.floor((days - 1) / 365)
    days = (days - 1) % 365
  }
  let gd = days + 1
  const salA = [0, 31, (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0 ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]
  let gm = 1
  for (; gm <= 12 && gd > salA[gm]; gm++) {
    gd -= salA[gm]
  }
  return { gy, gm, gd }
}

export function isJalaliLeap(jy: number): boolean {
  const g1 = jalaliToGregorian(jy, 12, 30)
  const jBack = gregorianToJalali(g1.gy, g1.gm, g1.gd)
  return jBack.jy === jy && jBack.jm === 12 && jBack.jd === 30
}

export function jalaliMonthLength(jy: number, jm: number): number {
  if (jm <= 6) return 31
  if (jm <= 11) return 30
  return isJalaliLeap(jy) ? 30 : 29
}

export function jalaliToIso(jy: number, jm: number, jd: number): string {
  const { gy, gm, gd } = jalaliToGregorian(jy, jm, jd)
  return `${gy}-${String(gm).padStart(2, '0')}-${String(gd).padStart(2, '0')}`
}

/**
 * Parse a Jalali string like "1405/09/13" or "۱۴۰۵/۰۹/۱۳" into ISO YYYY-MM-DD, or null if invalid.
 */
export function parseJalaliToIso(raw: string | null | undefined): string | null {
  if (!raw) return null
  const clean = toEnDigits(raw.trim()).replace(/[-.]/g, '/')
  const m = clean.match(/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/)
  if (!m) return null
  const jy = Number(m[1])
  const jm = Number(m[2])
  const jd = Number(m[3])
  if (jy < 1300 || jy > 1500 || jm < 1 || jm > 12) return null
  const maxD = jalaliMonthLength(jy, jm)
  if (jd < 1 || jd > maxD) return null
  return jalaliToIso(jy, jm, jd)
}

export interface JalaliMonthCell {
  iso: string | null
  jd: number | null
  jDay: number | null
  blank: boolean
  jalaliLabel: string
  isToday: boolean
  isFuture: boolean
}

/**
 * Build a full Jalali month grid starting on Saturday (ش=0, ی=1, ..., ج=6).
 */
export function buildJalaliMonthGrid(jy: number, jm: number, todayIso?: string): {
  title: string
  monthName: string
  jy: number
  jm: number
  fromIso: string
  toIso: string
  firstIso: string
  lastIso: string
  cells: JalaliMonthCell[]
} {
  const len = jalaliMonthLength(jy, jm)
  const today = todayIso || formatIsoDate(new Date())
  const firstG = jalaliToGregorian(jy, jm, 1)
  const firstDate = new Date(firstG.gy, firstG.gm - 1, firstG.gd, 12, 0, 0)
  // JS getDay(): 0=Sun..6=Sat -> Persian week index: Sat=0, Sun=1, ..., Fri=6
  const startOffset = (firstDate.getDay() + 1) % 7

  const cells: JalaliMonthCell[] = []
  for (let i = 0; i < startOffset; i++) {
    cells.push({ iso: null, jd: null, jDay: null, blank: true, jalaliLabel: '', isToday: false, isFuture: false })
  }
  for (let jd = 1; jd <= len; jd++) {
    const iso = jalaliToIso(jy, jm, jd)
    cells.push({
      iso,
      jd,
      jDay: jd,
      blank: false,
      jalaliLabel: toFaDigits(jd),
      isToday: iso === today,
      isFuture: iso > today,
    })
  }
  while (cells.length % 7 !== 0) {
    cells.push({ iso: null, jd: null, jDay: null, blank: true, jalaliLabel: '', isToday: false, isFuture: false })
  }

  const fromIso = jalaliToIso(jy, jm, 1)
  const toIso = jalaliToIso(jy, jm, len)
  const monthName = JALALI_MONTHS[jm - 1]
  return {
    title: `${monthName} ${toFaDigits(jy)}`,
    monthName,
    jy,
    jm,
    fromIso,
    toIso,
    firstIso: fromIso,
    lastIso: toIso,
    cells,
  }
}

function parseDate(input: string | Date): Date {
  if (input instanceof Date) return input
  if (/^\d{4}-\d{2}-\d{2}$/.test(input)) {
    const [y, m, d] = input.split('-').map(Number)
    return new Date(y, m - 1, d, 12, 0, 0)
  }
  return new Date(input)
}

export function toJalaliParts(input: string | Date): JalaliParts {
  const d = parseDate(input)
  return gregorianToJalali(d.getFullYear(), d.getMonth() + 1, d.getDate())
}

export function formatJalaliNumeric(input: string | Date | null | undefined): string {
  if (!input) return '—'
  const { jy, jm, jd } = toJalaliParts(input)
  return toFaDigits(`${jy}/${String(jm).padStart(2, '0')}/${String(jd).padStart(2, '0')}`)
}

export function formatJalaliInputValue(input: string | Date | null | undefined): string {
  if (!input) return ''
  const { jy, jm, jd } = toJalaliParts(input)
  return `${jy}/${String(jm).padStart(2, '0')}/${String(jd).padStart(2, '0')}`
}

export function formatJalaliShort(input: string | Date | null | undefined): string {
  if (!input) return '—'
  const { jm, jd } = toJalaliParts(input)
  return `${toFaDigits(jd)} ${JALALI_MONTHS[jm - 1]}`
}

export function formatJalaliFull(input: string | Date | null | undefined): string {
  if (!input) return '—'
  const d = parseDate(input)
  const { jy, jm, jd } = gregorianToJalali(d.getFullYear(), d.getMonth() + 1, d.getDate())
  const wd = FA_WEEKDAYS[d.getDay()]
  return `${wd} ${toFaDigits(jd)} ${JALALI_MONTHS[jm - 1]} ${toFaDigits(jy)}`
}

export function formatJalaliWeekdayShort(input: string | Date): string {
  const d = parseDate(input)
  return FA_WEEKDAYS_SHORT[d.getDay()]
}

export function formatJalaliMonthTitle(input: string | Date): string {
  const { jy, jm } = toJalaliParts(input)
  return `${JALALI_MONTHS[jm - 1]} ${toFaDigits(jy)}`
}

export function formatTimeFa(input: string | Date | null | undefined): string {
  if (!input) return ''
  if (typeof input === 'string' && /^\d{2}:\d{2}/.test(input)) {
    return toFaDigits(input.slice(0, 5))
  }
  const d = parseDate(input)
  const hh = String(d.getHours()).padStart(2, '0')
  const mm = String(d.getMinutes()).padStart(2, '0')
  return toFaDigits(`${hh}:${mm}`)
}

export function formatIsoDate(d: Date): string {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

export function addDaysIso(iso: string, delta: number): string {
  const d = parseDate(iso)
  d.setDate(d.getDate() + delta)
  return formatIsoDate(d)
}

export function buildRollingWeek(centerIso: string): Array<{
  iso: string
  weekdayShort: string
  jalaliDay: string
  isToday: boolean
}> {
  const center = parseDate(centerIso)
  const todayIso = formatIsoDate(new Date())
  const days = []
  for (let offset = -5; offset <= 1; offset++) {
    const dt = new Date(center)
    dt.setDate(center.getDate() + offset)
    const iso = formatIsoDate(dt)
    const { jd } = gregorianToJalali(dt.getFullYear(), dt.getMonth() + 1, dt.getDate())
    days.push({
      iso,
      weekdayShort: FA_WEEKDAYS_SHORT[dt.getDay()],
      jalaliDay: toFaDigits(jd),
      isToday: iso === todayIso,
    })
  }
  return days
}
