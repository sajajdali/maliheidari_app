const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'] as const

export function toFaDigits(value: string | number | null | undefined): string {
  if (value === null || value === undefined) return ''
  return String(value).replace(/\d/g, (d) => FA_DIGITS[Number(d)] ?? d)
}

export function toEnDigits(value: string | number | null | undefined): string {
  if (value === null || value === undefined) return ''
  return String(value)
    .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
    .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660))
}

export function normalizeMobile(input: string): string {
  const digits = toEnDigits(input).replace(/\D/g, '')
  if (digits.startsWith('98') && digits.length === 12) {
    return `0${digits.slice(2)}`
  }
  if (digits.startsWith('9') && digits.length === 10) {
    return `0${digits}`
  }
  return digits.slice(0, 11)
}

export function isValidIranMobile(input: string): boolean {
  return /^09\d{9}$/.test(normalizeMobile(input))
}

export function formatNumber(value: number | string | null | undefined, decimals = 0): string {
  if (value === null || value === undefined || value === '') return '۰'
  const num = Number(value)
  if (Number.isNaN(num)) return toFaDigits(String(value))
  const formatted = num.toLocaleString('en-US', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  })
  return toFaDigits(formatted).replace(/,/g, '٬')
}

export function formatMoney(toman: number | null | undefined): string {
  return `${formatNumber(toman ?? 0)} تومان`
}

export function formatPhone(mobile: string | null | undefined): string {
  if (!mobile) return ''
  const clean = normalizeMobile(mobile)
  if (clean.length === 11) {
    return toFaDigits(`${clean.slice(0, 4)} ${clean.slice(4, 7)} ${clean.slice(7)}`)
  }
  return toFaDigits(mobile)
}

export function goalLabel(goal: string | null | undefined): string {
  switch (goal) {
    case 'lose':
      return 'کاهش وزن'
    case 'gain':
      return 'افزایش وزن'
    case 'maintain':
      return 'تثبیت وزن'
    default:
      return goal ?? '—'
  }
}

export function paceLabel(pace: string | null | undefined): string {
  switch (pace) {
    case 'slow':
      return 'آهسته و پایدار'
    case 'medium':
      return 'متعادل'
    case 'fast':
      return 'سریع'
    default:
      return pace ?? '—'
  }
}

export function dayStatusLabel(status: string | null | undefined): string {
  switch (status) {
    case 'ok':
      return 'در مسیر هدف'
    case 'near':
      return 'نزدیک سقف کالری'
    case 'over':
      return 'بیش از سقف کالری'
    case 'partial':
      return 'ثبت ناقص'
    case 'none':
    default:
      return 'ثبت نشده'
  }
}

export function mealStateLabel(state: string | null | undefined): string {
  switch (state) {
    case 'logged':
      return 'ثبت شده'
    case 'missed':
      return 'جاافتاده'
    case 'due':
      return 'زمان ثبت'
    case 'upcoming':
    default:
      return 'پیشِ رو'
  }
}

export function clientStatusLabel(status: string | null | undefined): string {
  switch (status) {
    case 'active':
      return 'فعال'
    case 'expired':
      return 'منقضی'
    case 'no_program':
      return 'بدون برنامه'
    case 'blocked':
      return 'مسدود'
    default:
      return status ?? '—'
  }
}
