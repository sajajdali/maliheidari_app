<script setup lang="ts">
import { computed, ref } from 'vue'
import { toFaDigits } from '@heidari/ui'

/**
 * «بدن من» — an illustrated front figure (women: sports bra + leggings, men: tee + shorts) drawn from height, weight and the clinic's tape measurements.
 *  - gender-specific anatomy (shoulders / bust / waist / hips / legs / arms with hands)
 *  - gold "tape" rings at chest, waist, abdomen, hips and thigh with value pills (+ change since day one)
 *  - toggle: الان / روز اول / مقایسه (dashed outline of day one over today's body)
 * Missing sizes are estimated from BMI so the figure always looks plausible.
 * `compact` = small, light, label-free version for the home card.
 */
type Key = 'chest' | 'waist' | 'abdomen' | 'hips' | 'thigh' | 'arm'
type Sizes = Record<Key, number>
const props = withDefaults(
  defineProps<{
    gender?: string | null
    heightCm?: number | null
    weightKg?: number | null
    startWeightKg?: number | null
    first?: Record<string, number> | null
    latest?: Record<string, number> | null
    labels?: boolean
    compact?: boolean
  }>(),
  { labels: true, compact: false },
)

const male = computed(() => props.gender === 'male')
const W = 400
const CX = 200
const uid = `b${Math.random().toString(36).slice(2, 8)}`

// ---------- sizes ----------
function estimate(weight: number | null | undefined): Sizes {
  const h = (props.heightCm || (male.value ? 176 : 163)) / 100
  const bmi = weight ? weight / (h * h) : 23
  const k = Math.pow(Math.max(16, Math.min(45, bmi)) / 22, 0.9)
  const hs = (props.heightCm || (male.value ? 176 : 163)) / (male.value ? 176 : 163)
  const base = male.value
    ? { chest: 98, waist: 84, abdomen: 89, hips: 98, thigh: 55, arm: 31 }
    : { chest: 90, waist: 72, abdomen: 82, hips: 99, thigh: 56, arm: 28 }
  return {
    chest: base.chest * Math.pow(k, 0.7) * hs,
    waist: base.waist * k * hs,
    abdomen: base.abdomen * k * hs,
    hips: base.hips * Math.pow(k, 0.75) * hs,
    thigh: base.thigh * Math.pow(k, 0.8) * hs,
    arm: base.arm * Math.pow(k, 0.8) * hs,
  }
}

function sizesFor(src: Record<string, number> | null | undefined, weight: number | null | undefined): Sizes {
  const est = estimate(weight)
  const pick = (k: Key) => {
    const v = Number(src?.[k])
    return Number.isFinite(v) && v > 5 ? v : est[k]
  }
  const s: Sizes = { chest: pick('chest'), waist: pick('waist'), abdomen: pick('abdomen'), hips: pick('hips'), thigh: pick('thigh'), arm: pick('arm') }
  s.abdomen = Math.max(s.abdomen, s.waist * 0.97)
  s.hips = Math.max(s.hips, s.waist * 0.95)
  return s
}

// ---------- geometry ----------
type Pt = [number, number]
function smooth(pts: Pt[], closed = true, t = 0.2): string {
  const n = pts.length
  const at = (i: number) => (closed ? pts[(i + n) % n] : pts[Math.max(0, Math.min(n - 1, i))])
  let d = `M${pts[0][0].toFixed(1)},${pts[0][1].toFixed(1)}`
  const last = closed ? n : n - 1
  for (let i = 0; i < last; i++) {
    const p0 = at(i - 1), p1 = at(i), p2 = at(i + 1), p3 = at(i + 2)
    d += ` C${(p1[0] + (p2[0] - p0[0]) * t).toFixed(1)},${(p1[1] + (p2[1] - p0[1]) * t).toFixed(1)} ${(p2[0] - (p3[0] - p1[0]) * t).toFixed(1)},${(p2[1] - (p3[1] - p1[1]) * t).toFixed(1)} ${p2[0].toFixed(1)},${p2[1].toFixed(1)}`
  }
  return closed ? d + 'Z' : d
}
const mirror = (pts: Pt[]): Pt[] => pts.map(([x, y]) => [2 * CX - x, y] as Pt).reverse()

/** levels (y) of the tape rings */
const Y = computed(() => ({ chest: male.value ? 150 : 160, waist: 214, abdomen: 242, hips: 276, thigh: 322 }))

function figure(s: Sizes) {
  const m = male.value
  const px = 480 / (props.heightCm || (m ? 176 : 163)) // px per cm (whole body = 480px)
  const torso = (c: number) => (c / Math.PI) * 1.16 * 0.5 * px // circumference → half front width
  const C = torso(s.chest)
  const Wt = torso(s.waist)
  const A = torso(s.abdomen)
  const H = torso(s.hips)
  const T = Math.min((s.thigh / Math.PI) * 1.04 * px, H * 1.02) // one thigh, full width
  const aw = Math.max(18, (s.arm / Math.PI) * 1.05 * px) // upper arm full width
  const S = Math.max(m ? C * 1.3 : C * 1.06, C + 8) // shoulder half width
  const n = m ? 13 : 10.5 // neck
  const legC = Math.max(T / 2 + 1.5, H - T / 2 - 1)
  const knee = T * 0.29
  const calf = T * 0.31
  const ankle = T * 0.15
  const y = Y.value

  const bustPts: Pt[] = m
    ? [[C + 1, 148], [C - (C - Wt) * 0.35, 182]]
    : [[C * 0.97, 146], [C, 160], [C * 0.9, 182]]

  const right: Pt[] = [
    [n, 84], [n + 0.5, 95], [n + 4, 103],
    [n + (S - n) * 0.5, 110], [S - 7, 116], [S, 128],
    [C + (S - C) * 0.35, 138],
    ...bustPts.map(([x, yy]) => [x, yy] as Pt),
    [Wt, y.waist], [A, y.abdomen], [H, y.hips], [H - 1.5, 298],
    [legC + T * 0.48, 322], [legC + knee + 1, 386], [legC + calf, 424], [legC + ankle, 476],
    [legC + ankle + 8, 493], [legC + ankle + 4, 500], [legC - ankle - 1, 500], [legC - ankle, 478],
    [legC - calf * 0.72, 432], [legC - knee * 0.9, 388], [Math.max(2.5, legC - T * 0.46), 326],
  ]
  const body = smooth([...right.map(([x, yy]) => [CX + x, yy] as Pt), [CX, 306], ...mirror(right.map(([x, yy]) => [CX + x, yy] as Pt))])

  // arms
  const ax0 = Math.max(S - aw * 0.2, C + aw * (male.value ? 0.5 : 0.4) + 2)
  const ax1 = Math.max(ax0 + 4, Wt + aw * 0.42 + 7)
  const ax2 = Math.max(ax1 + 5, H + aw * 0.25 + 5)
  const mid = (ax1 + ax2) / 2
  const armPts: Pt[] = [
    [S - 10, 115], [ax0 + aw * 0.52, 132], [ax0 + aw * 0.5, 160], [ax1 + aw * 0.37, 212],
    [mid + aw * 0.32, 250], [ax2 + aw * 0.2, 288], [ax2 + aw * 0.28, 304], [ax2 + aw * 0.08, 322],
    [ax2 - aw * 0.2, 316], [ax2 - aw * 0.2, 290], [mid - aw * 0.27, 250], [ax1 - aw * 0.34, 212],
    [ax0 - aw * 0.42, 162], [ax0 - aw * 0.3, 138],
  ]
  const armR = smooth(armPts.map(([x, yy]) => [CX + x, yy] as Pt))
  const armL = smooth(mirror(armPts.map(([x, yy]) => [CX + x, yy] as Pt)))

  return {
    body, armR, armL, extentX: ax2 + aw * 0.35,
    rings: {
      chest: { cx: CX, rx: (m ? C + 1 : C) + 2 },
      waist: { cx: CX, rx: Wt + 2 },
      abdomen: { cx: CX, rx: A + 2 },
      hips: { cx: CX, rx: H + 2 },
      thigh: { cx: CX + legC, rx: T / 2 + 2 },
    } as Record<Exclude<Key, 'arm'>, { cx: number; rx: number }>,
  }
}

const sNow = computed(() => sizesFor(props.latest, props.weightKg))
const sFirst = computed(() => sizesFor(props.first, props.startWeightKg ?? props.weightKg))
const figNow = computed(() => figure(sNow.value))
const figFirst = computed(() => figure(sFirst.value))
/** half chest width (px) for bra straps */
const sNowC = computed(() => ((sNow.value.chest / Math.PI) * 1.16 * 0.5 * 480) / (props.heightCm || (male.value ? 176 : 163)))

const hasHistory = computed(() => {
  const f = props.first || {}
  const l = props.latest || {}
  return Object.keys(l).some((k) => f[k] !== undefined && Math.abs((f[k] || 0) - (l[k] || 0)) >= 0.5) ||
    (props.startWeightKg != null && props.weightKg != null && Math.abs(props.startWeightKg - props.weightKg) >= 0.5)
})

// ---------- mode ----------
const mode = ref<'now' | 'first' | 'compare'>('now')
const shown = computed(() => (mode.value === 'first' ? figFirst.value : figNow.value))
const ghost = computed(() => (mode.value === 'compare' && hasHistory.value ? figFirst.value : null))

// ---------- tape labels ----------
const AREAS: Array<{ k: Exclude<Key, 'arm'>; t: string }> = [
  { k: 'chest', t: 'سینه' },
  { k: 'waist', t: 'کمر' },
  { k: 'abdomen', t: 'شکم' },
  { k: 'hips', t: 'باسن' },
  { k: 'thigh', t: 'ران' },
]
const fmt = (v: number) => toFaDigits(Math.round(v * 10) / 10)
const tags = computed(() => {
  const src = mode.value === 'first' ? props.first : props.latest
  const list = AREAS.filter((a) => src && src[a.k] != null)
  const sides: Record<string, number> = { L: -999, R: -999 }
  return list.map((a, i) => {
    const v = Number(src![a.k])
    const f = props.first?.[a.k]
    const d = mode.value !== 'first' && f != null ? Math.round((v - Number(f)) * 10) / 10 : null
    const ring = shown.value.rings[a.k]
    const side = a.k === 'thigh' ? 'R' : i % 2 === 0 ? 'R' : 'L'
    const y = Y.value[a.k]
    const py = Math.max(y, sides[side] + 66)
    sides[side] = py
    const edge = side === 'R' ? ring.cx + ring.rx : ring.cx - ring.rx
    return {
      ...a, side, y, py, edge, v: fmt(v), d,
      dTxt: d == null || Math.abs(d) < 0.1 ? '' : `${d < 0 ? '▼' : '▲'} ${fmt(Math.abs(d))} سانت ${d < 0 ? 'کمتر' : 'بیشتر'}`,
      ring,
    }
  })
})
const ringKeys = computed(() => new Set(tags.value.map((t) => t.k)))

const bmi = computed(() => {
  const w = mode.value === 'first' ? props.startWeightKg ?? props.weightKg : props.weightKg
  if (!props.heightCm || !w) return null
  const h = props.heightCm / 100
  return Math.round((w / (h * h)) * 10) / 10
})
const shownWeight = computed(() => (mode.value === 'first' ? props.startWeightKg ?? props.weightKg : props.weightKg))
const weightDelta = computed(() =>
  props.startWeightKg != null && props.weightKg != null ? Math.round((props.weightKg - props.startWeightKg) * 10) / 10 : null,
)

/** clothing bands (y ranges) — women: sports bra + high-rise leggings; men: tee + shorts */
const neckD = computed(() => {
  const n = male.value ? 13 : 10.5
  return `M${CX - n + 1},64 L${CX + n - 1},64 C${CX + n},78 ${CX + n},88 ${CX + n + 1},100 L${CX - n - 1},100 C${CX - n},88 ${CX - n},78 ${CX - n + 1},64Z`
})
const cloth = computed(() =>
  male.value
    ? { top0: 99, top1: 252, sleeve: 170, bot0: 246, bot1: 356 }
    : { top0: 138, top1: Y.value.chest + 22, sleeve: 0, bot0: 250, bot1: 470 },
)

const viewBox = computed(() => {
  if (!props.compact && props.labels) return `0 0 ${W} 520`
  const half = Math.max(figNow.value.extentX, figFirst.value.extentX) + 6
  return `${CX - half} 12 ${half * 2} 500`
})
</script>

<template>
  <figure class="bs" :class="{ compact, card: !compact, f: !male }">
    <div v-if="!compact && labels" class="bs-head">
      <div class="bs-title">
        <b>بدن من</b>
        <small v-if="shownWeight">{{ fmt(shownWeight) }} کیلو<template v-if="bmi"> · BMI {{ fmt(bmi) }}</template></small>
      </div>
      <div v-if="hasHistory" class="seg" role="tablist" aria-label="نمایش">
        <button type="button" role="tab" :aria-selected="mode === 'now'" :class="{ on: mode === 'now' }" @click="mode = 'now'">الان</button>
        <button type="button" role="tab" :aria-selected="mode === 'first'" :class="{ on: mode === 'first' }" @click="mode = 'first'">روز اول</button>
        <button type="button" role="tab" :aria-selected="mode === 'compare'" :class="{ on: mode === 'compare' }" @click="mode = 'compare'">مقایسه</button>
      </div>
    </div>

    <svg :viewBox="viewBox" role="img" :aria-label="`تصویر بدن${bmi ? `، شاخص تودهٔ بدنی ${toFaDigits(bmi)}` : ''}`">
      <defs>
        <!-- skin: darker at the sides, light in the middle → volume -->
        <linearGradient :id="`${uid}skin`" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stop-color="#d49a76" />
          <stop offset="0.3" stop-color="#efc3a2" />
          <stop offset="0.5" stop-color="#f6d2b5" />
          <stop offset="0.7" stop-color="#efc3a2" />
          <stop offset="1" stop-color="#d49a76" />
        </linearGradient>
        <linearGradient :id="`${uid}top`" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" :stop-color="male ? '#145a43' : '#1b6e52'" />
          <stop offset="0.5" :stop-color="male ? '#23866a' : '#2f9a76'" />
          <stop offset="1" :stop-color="male ? '#145a43' : '#1b6e52'" />
        </linearGradient>
        <linearGradient :id="`${uid}bot`" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" :stop-color="male ? '#1f2b28' : '#0b3a2b'" />
          <stop offset="0.5" :stop-color="male ? '#3a4a45' : '#17614a'" />
          <stop offset="1" :stop-color="male ? '#1f2b28' : '#0b3a2b'" />
        </linearGradient>
        <linearGradient :id="`${uid}hair`" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" :stop-color="male ? '#2b1f19' : '#3d2519'" />
          <stop offset="1" :stop-color="male ? '#3f2e24' : '#6b3f27'" />
        </linearGradient>
        <linearGradient :id="`${uid}g`" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stop-color="#b8893c" />
          <stop offset="0.5" stop-color="#f0d08e" />
          <stop offset="1" stop-color="#b8893c" />
        </linearGradient>
        <radialGradient :id="`${uid}halo`" cx="0.5" cy="0.5" r="0.5">
          <stop offset="0" stop-color="#cfeadd" stop-opacity="0.95" />
          <stop offset="0.7" stop-color="#e3f1e9" stop-opacity="0.5" />
          <stop offset="1" stop-color="#e3f1e9" stop-opacity="0" />
        </radialGradient>
        <radialGradient :id="`${uid}hl`" cx="0.5" cy="0.25" r="0.6">
          <stop offset="0" stop-color="#fff" stop-opacity="0.35" />
          <stop offset="1" stop-color="#fff" stop-opacity="0" />
        </radialGradient>
        <filter :id="`${uid}soft`" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="2.6" /></filter>
        <filter :id="`${uid}sh`" x="-20%" y="-40%" width="140%" height="180%"><feDropShadow dx="0" dy="3" stdDeviation="4" flood-color="#0d2a21" flood-opacity="0.14" /></filter>
        <clipPath :id="`${uid}cb`"><path :d="shown.body" /></clipPath>
        <clipPath :id="`${uid}ca`"><path :d="shown.armR" /><path :d="shown.armL" /></clipPath>
        <clipPath :id="`${uid}cn`"><path :d="neckD" /></clipPath>
        <clipPath :id="`${uid}ch`"><ellipse :cx="CX" cy="52" :rx="male ? 22.5 : 21" ry="28.5" /></clipPath>
      </defs>

      <!-- backdrop -->
      <template v-if="!compact">
        <ellipse :cx="CX" cy="250" rx="175" ry="230" :fill="`url(#${uid}halo)`" />
        <ellipse :cx="CX" cy="506" rx="92" ry="9" fill="#0d2a21" opacity="0.1" />
        <ellipse :cx="CX" cy="506" rx="52" ry="5" fill="#0d2a21" opacity="0.1" />
      </template>
      <ellipse v-else :cx="CX" cy="505" rx="70" ry="7" fill="#0f4a37" opacity="0.12" />

      <!-- back half of tape rings (behind body) -->
      <g v-if="!compact && labels" class="tape-back">
        <template v-for="t in tags" :key="'b' + t.k">
          <path :d="`M${t.ring.cx - t.ring.rx},${t.y} A${t.ring.rx},${t.ring.rx * 0.2} 0 0 1 ${t.ring.cx + t.ring.rx},${t.y}`" />
        </template>
      </g>

      <!-- long hair behind the shoulders (women) -->
      <path
        v-if="!male"
        :fill="`url(#${uid}hair)`"
        :d="`M${CX - 26},52 C${CX - 31},14 ${CX + 31},14 ${CX + 26},52 C${CX + 29},84 ${CX + 34},108 ${CX + 30},130 C${CX + 20},138 ${CX + 12},128 ${CX + 10},112 L${CX - 10},112 C${CX - 12},128 ${CX - 20},138 ${CX - 30},130 C${CX - 34},108 ${CX - 29},84 ${CX - 26},52Z`"
      />

      <g class="fig" :class="{ faded: mode === 'compare' }">
        <!-- arms -->
        <path class="skin" :d="shown.armR" :fill="`url(#${uid}skin)`" />
        <path class="skin" :d="shown.armL" :fill="`url(#${uid}skin)`" />
        <g :clip-path="`url(#${uid}ca)`">
          <rect v-if="male" :x="CX - 200" y="90" width="400" :height="cloth.sleeve - 90" :fill="`url(#${uid}top)`" />
          <rect v-if="male" :x="CX - 200" :y="cloth.sleeve - 4" width="400" height="4" fill="#0f4a37" opacity="0.55" />
          <path :d="shown.armR" class="inner" :filter="`url(#${uid}soft)`" />
          <path :d="shown.armL" class="inner" :filter="`url(#${uid}soft)`" />
        </g>

        <!-- torso + legs -->
        <path class="skin" :d="shown.body" :fill="`url(#${uid}skin)`" />
        <g :clip-path="`url(#${uid}cb)`">
          <!-- top -->
          <rect :x="CX - 200" :y="cloth.top0" width="400" :height="cloth.top1 - cloth.top0" :fill="`url(#${uid}top)`" />
          <rect v-if="!male" :x="CX - 200" :y="cloth.top1 - 6" width="400" height="6" fill="#0f4a37" opacity="0.6" />
          <!-- bottoms -->
          <rect :x="CX - 200" :y="cloth.bot0" width="400" :height="cloth.bot1 - cloth.bot0" :fill="`url(#${uid}bot)`" />
          <rect :x="CX - 200" :y="cloth.bot0" width="400" height="6" :fill="male ? '#121a18' : '#2a8a66'" />
          <path class="seam" :d="`M${CX},${cloth.bot0 + 6} L${CX},306`" />
          <!-- shoes -->
          <rect :x="CX - 200" y="483" width="400" height="24" fill="#fbfaf7" />
          <rect :x="CX - 200" y="497" width="400" height="10" fill="#d8d1c4" />
          <!-- neck shadow + volume -->
          <path :d="shown.body" class="inner" :filter="`url(#${uid}soft)`" />
          <rect :x="CX - 150" y="90" width="300" height="250" :fill="`url(#${uid}hl)`" />
        </g>
        <!-- women: straps + navel -->
        <template v-if="!male">
          <path class="strap" :d="`M${CX - 13},100 L${CX - sNowC * 0.6},${cloth.top0 + 3} M${CX + 13},100 L${CX + sNowC * 0.6},${cloth.top0 + 3}`" />
          <path class="cup" :d="`M${CX - 30},${cloth.top1 - 14} Q${CX - 15},${cloth.top1 - 2} ${CX - 2},${cloth.top1 - 16} M${CX + 30},${cloth.top1 - 14} Q${CX + 15},${cloth.top1 - 2} ${CX + 2},${cloth.top1 - 16}`" />
          <ellipse class="navel" :cx="CX" :cy="cloth.bot0 - 18" rx="1.6" ry="2.4" />
        </template>

        <!-- neck (covers the flat top of the torso path) -->
        <path class="skin" :d="neckD" :fill="`url(#${uid}skin)`" />
        <g :clip-path="`url(#${uid}cn)`">
          <ellipse :cx="CX" cy="80" rx="16" ry="7" fill="#7a3f22" opacity="0.3" :filter="`url(#${uid}soft)`" />
        </g>
        <path v-if="male" class="collar" :d="`M${CX - 14.5},100 Q${CX},114 ${CX + 14.5},100`" />

        <!-- head -->
        <ellipse :cx="CX - (male ? 22 : 20.5)" cy="56" rx="4" ry="7" class="skin ear" />
        <ellipse :cx="CX + (male ? 22 : 20.5)" cy="56" rx="4" ry="7" class="skin ear" />
        <ellipse class="skin" :cx="CX" cy="52" :rx="male ? 22.5 : 21" ry="28.5" :fill="`url(#${uid}skin)`" />
        <g :clip-path="`url(#${uid}ch)`">
          <ellipse :cx="CX" cy="30" rx="26" ry="16" fill="#fff" opacity="0.18" />
        </g>
        <!-- hair (front) -->
        <path
          v-if="male"
          :fill="`url(#${uid}hair)`"
          :d="`M${CX - 23.5},54 C${CX - 29},22 ${CX - 14},14 ${CX + 2},15 C${CX + 20},15 ${CX + 29},26 ${CX + 23.5},52 C${CX + 22},42 ${CX + 19},36 ${CX + 12},35 C${CX + 4},39 ${CX - 8},36 ${CX - 15},33 C${CX - 19},38 ${CX - 22},45 ${CX - 23.5},54Z`"
        />
        <path
          v-else
          :fill="`url(#${uid}hair)`"
          :d="`M${CX - 22.5},58 C${CX - 27},16 ${CX + 27},14 ${CX + 22.5},56 C${CX + 20},40 ${CX + 10},32 ${CX - 4},33 C${CX - 12},38 ${CX - 19},46 ${CX - 22.5},58Z`"
        />
        <path :d="shown.body" class="edge" /><path :d="shown.armR" class="edge" /><path :d="shown.armL" class="edge" />
      </g>

      <!-- day one outline -->
      <g v-if="ghost" class="ghost">
        <path :d="ghost.armR" /><path :d="ghost.armL" /><path :d="ghost.body" />
      </g>
      <g v-else-if="compact && hasHistory" class="ghost thin">
        <path :d="figFirst.armR" /><path :d="figFirst.armL" /><path :d="figFirst.body" />
      </g>

      <!-- tape rings (front half) + labels -->
      <g v-if="!compact && labels">
        <g v-for="t in tags" :key="t.k" class="tag">
          <path class="tape" :d="`M${t.ring.cx - t.ring.rx},${t.y} A${t.ring.rx},${t.ring.rx * 0.2} 0 0 0 ${t.ring.cx + t.ring.rx},${t.y}`" :stroke="`url(#${uid}g)`" />
          <circle class="knot" :cx="t.edge" :cy="t.y" r="3" />
          <polyline class="lead" :points="t.side === 'R' ? `${t.edge + 3},${t.y} ${Math.max(t.edge + 12, 292)},${t.y} 300,${t.py}` : `${t.edge - 3},${t.y} ${Math.min(t.edge - 12, 108)},${t.y} 100,${t.py}`" />
          <g :transform="`translate(${t.side === 'R' ? 300 : 8},${t.py - 20})`" :filter="`url(#${uid}sh)`">
            <rect class="pill" width="92" height="40" rx="12" />
            <rect class="pill-bar" x="86" y="9" width="3" height="22" rx="1.5" />
            <text x="80" y="16" text-anchor="start" class="pl">{{ t.t }}</text>
            <text x="80" y="33" text-anchor="start" class="pv">{{ t.v }}&#160;<tspan class="pu">سانت</tspan></text>
            <g v-if="t.dTxt" :transform="`translate(0,44)`">
              <rect class="dpill" :class="(t.d || 0) < 0 ? 'down' : 'up'" x="0" width="92" height="18" rx="9" />
              <text x="46" y="12.5" text-anchor="middle" class="dt" :class="(t.d || 0) < 0 ? 'down' : 'up'">{{ t.dTxt }}</text>
            </g>
          </g>
        </g>
      </g>
    </svg>

    <figcaption v-if="!compact && labels" class="bs-foot">
      <span><i class="sw now" />{{ mode === 'first' ? 'روز اول' : 'الان' }}</span>
      <span v-if="mode === 'compare'"><i class="sw ghost" />روز اول</span>
      <span v-if="weightDelta != null && Math.abs(weightDelta) >= 0.1 && mode !== 'first'" class="wd" :class="weightDelta < 0 ? 'down' : 'up'">
        وزن {{ weightDelta < 0 ? '▼' : '▲' }} {{ fmt(Math.abs(weightDelta)) }} کیلو از روز اول
      </span>
      <span v-if="!tags.length" class="est">این شکل از قد و وزنت تخمین زده شده</span>
    </figcaption>
  </figure>
</template>

<style scoped>
.bs { margin: 0; display: flex; flex-direction: column; align-items: stretch; gap: 8px; width: 100%; }
.bs svg { width: 100%; height: auto; display: block; }
.bs.card {
  padding: 14px 12px 12px; border-radius: 26px; box-sizing: border-box; color: #0d2a21;
  background: radial-gradient(120% 75% at 50% 30%, #ffffff 0%, #f7f3ec 55%, #efe8dc 100%);
  border: 1px solid rgb(13 42 33 / 0.07);
  box-shadow: 0 24px 46px -32px rgb(13 42 33 / 0.55), inset 0 1px 0 #fff;
}
.bs.compact { align-items: center; }
.bs.compact svg { max-width: 120px; }

.bs-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.bs-title { display: flex; align-items: baseline; gap: 8px; }
.bs-title b { font-size: 15px; font-weight: 900; }
.bs-title small { font-size: 11.5px; font-weight: 700; color: #6a776f; }
.seg { display: inline-flex; padding: 3px; border-radius: 12px; background: rgb(13 42 33 / 0.06); }
.seg button { border: 0; background: none; color: #4b5a52; font: 800 11.5px Vazirmatn, sans-serif; padding: 6px 10px; border-radius: 9px; cursor: pointer; }
.seg button.on { background: #fff; color: #0f4a37; box-shadow: 0 2px 8px -3px rgb(13 42 33 / 0.3); }

.fig path, .fig ellipse, .fig rect { transition: d 0.6s ease, opacity 0.3s; }
.fig.faded { opacity: 0.9; }
.skin { stroke: none; }
.ear { fill: #e2ad8a; }
.inner { fill: none; stroke: #5a2a14; stroke-width: 7; opacity: 0.22; }
.edge { fill: none; stroke: rgb(110 58 32 / 0.35); stroke-width: 0.9; }
.collar { fill: none; stroke: #0f4a37; stroke-width: 3; stroke-linecap: round; }
.seam { stroke: rgb(255 255 255 / 0.14); stroke-width: 1; }
.strap { stroke: #1b6e52; stroke-width: 3.2; stroke-linecap: round; fill: none; }
.cup { fill: none; stroke: rgb(255 255 255 / 0.22); stroke-width: 1.2; stroke-linecap: round; }
.navel { fill: rgb(120 60 30 / 0.45); }

.ghost path { fill: rgb(201 162 75 / 0.06); stroke: #b8893c; stroke-width: 1.8; stroke-dasharray: 6 5; }
.ghost.thin path { fill: none; stroke: #c9a25a; stroke-width: 2.4; }

.tape-back path { fill: none; stroke: rgb(184 137 60 / 0.45); stroke-width: 1.4; stroke-dasharray: 3 3; }
.tape { fill: none; stroke-width: 2.8; stroke-linecap: round; }
.knot { fill: #f0d08e; stroke: #7a5a1f; stroke-width: 1; }
.lead { fill: none; stroke: rgb(184 137 60 / 0.7); stroke-width: 1; }
.pill { fill: #fff; stroke: rgb(13 42 33 / 0.06); }
.pill-bar { fill: #c9a25a; }
.pl { font: 700 10px Vazirmatn, sans-serif; fill: #6a776f; }
.pv { font: 900 15px Vazirmatn, sans-serif; fill: #0d2a21; }
.pu { font: 700 9.5px Vazirmatn, sans-serif; fill: #6a776f; }
.dpill.down { fill: #dcf3e8; }
.dpill.up { fill: #fde4da; }
.dt { font: 800 9.5px Vazirmatn, sans-serif; }
.dt.down { fill: #0f5a40; }
.dt.up { fill: #8a2f17; }

.bs-foot { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 14px; font-size: 11.5px; font-weight: 700; color: #5d6a63; }
.bs-foot span { display: inline-flex; align-items: center; gap: 6px; }
.sw { width: 14px; height: 10px; border-radius: 3px; display: inline-block; }
.sw.now { background: linear-gradient(90deg, #d49a76, #f6d2b5, #d49a76); }
.sw.ghost { border: 1.5px dashed #b8893c; }
.wd { padding: 3px 9px; border-radius: 999px; font-weight: 800; }
.wd.down { background: #dcf3e8; color: #0f5a40; }
.wd.up { background: #fde4da; color: #8a2f17; }
.est { color: #7a877f; }

@media (prefers-reduced-motion: reduce) {
  .fig path, .fig ellipse, .fig rect { transition: none; }
}
</style>
