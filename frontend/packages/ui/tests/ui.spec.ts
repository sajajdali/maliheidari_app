import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import {
  toFaDigits,
  toEnDigits,
  normalizeMobile,
  isValidIranMobile,
  formatNumber,
  formatMoney,
  gregorianToJalali,
  formatJalaliNumeric,
  formatJalaliFull,
  CalorieGauge,
  MacroBars,
  ToggleSwitch,
} from '../src/index'

describe('@heidari/ui persian & jalali utilities', () => {
  it('converts digits accurately in both directions', () => {
    expect(toFaDigits('09121112233')).toBe('۰۹۱۲۱۱۱۲۲۳۳')
    expect(toEnDigits('۰۹۱۲۱۱۱۲۲۳۳')).toBe('09121112233')
    expect(toEnDigits('١٢٣٤')).toBe('1234')
  })

  it('normalizes and validates Iranian mobile numbers', () => {
    expect(normalizeMobile('۰۹۱۲-۱۱۱-۲۲۳۳')).toBe('09121112233')
    expect(normalizeMobile('+989121112233')).toBe('09121112233')
    expect(normalizeMobile('9121112233')).toBe('09121112233')
    expect(isValidIranMobile('۰۹۱۲۱۱۱۲۲۳۳')).toBe(true)
    expect(isValidIranMobile('08121112233')).toBe(false)
    expect(isValidIranMobile('0912111')).toBe(false)
  })

  it('formats numbers and Toman currency with Persian digits', () => {
    expect(formatNumber(1520)).toBe('۱٬۵۲۰')
    expect(formatMoney(2600000)).toBe('۲٬۶۰۰٬۰۰۰ تومان')
  })

  it('converts Gregorian dates to exact Jalali dates', () => {
    // 2026-03-21 is 1405-01-01 (Nowruz 1405)
    expect(gregorianToJalali(2026, 3, 21)).toEqual({ jy: 1405, jm: 1, jd: 1 })
    expect(formatJalaliNumeric('2026-03-21')).toBe('۱۴۰۵/۰۱/۰۱')
    expect(formatJalaliFull('2026-12-04')).toContain('آذر')
    expect(formatJalaliFull('2026-12-04')).toContain('۱۴۰۵')
  })
})

describe('@heidari/ui components', () => {
  it('renders CalorieGauge with remaining and over-cap states', () => {
    const okWrapper = mount(CalorieGauge, {
      props: { consumed: 900, target: 1500, status: 'partial' },
    })
    expect(okWrapper.text()).toContain('مانده تا سقف')
    expect(okWrapper.text()).toContain('۶۰۰')

    const overWrapper = mount(CalorieGauge, {
      props: { consumed: 1750, target: 1500, status: 'over' },
    })
    expect(overWrapper.text()).toContain('مازاد کالری')
    expect(overWrapper.text()).toContain('۲۵۰')
    expect(overWrapper.find('.hc-gauge').classes()).toContain('over')
  })

  it('renders MacroBars with all four macros', () => {
    const wrapper = mount(MacroBars, {
      props: {
        protein: 65,
        proteinTarget: 96,
        carbs: 110,
        carbsTarget: 168,
        fat: 30,
        fatTarget: 46,
        fiber: 14,
        fiberTarget: 22,
      },
    })
    expect(wrapper.text()).toContain('پروتئین')
    expect(wrapper.text()).toContain('کربوهیدرات')
    expect(wrapper.text()).toContain('چربی')
    expect(wrapper.text()).toContain('فیبر')
    expect(wrapper.text()).toContain('۶۵')
  })

  it('toggles ToggleSwitch and emits updated value', async () => {
    const wrapper = mount(ToggleSwitch, {
      props: { modelValue: false, label: 'چت' },
    })
    expect(wrapper.find('button').attributes('aria-checked')).toBe('false')
    await wrapper.find('button').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([true])
  })
})
