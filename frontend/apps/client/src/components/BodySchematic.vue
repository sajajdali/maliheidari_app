<script setup lang="ts">
import { computed, ref } from 'vue'
import { toFaDigits } from '@heidari/ui'

/**
 * «بدن من» — a body-scan style front figure drawn from height, weight and the clinic's tape measurements.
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

const viewBox = computed(() => {
  if (!props.compact && props.labels) return `0 0 ${W} 520`
  const half = Math.max(figNow.value.extentX, figFirst.value.extentX) + 6
  return `${CX - half} 12 ${half * 2} 500`
})
</script>

<template>
  <figure class="bs" :class="{ compact, dark: !compact }">
    <div v-if="!compact && labels" class="bs-head">
      <div class="bs-title">
        <span class="bs-dot" aria-hidden="true" />
        <b>اسکن بدن</b>
        <small v-if="shownWeight">{{ fmt(shownWeight) }} کیلو<template v-if="bmi"> · BMI {{ fmt(bmi) }}</template></small>
      </div>
      <div v-if="hasHistory" class="seg" role="tablist" aria-label="نمایش">
        <button type="button" role="tab" :aria-selected="mode === 'now'" :class="{ on: mode === 'now' }" @click="mode = 'now'">الان</button>
        <button type="button" role="tab" :aria-selected="mode === 'first'" :class="{ on: mode === 'first' }" @click="mode = 'first'">روز اول</button>
        <button type="button" role="tab" :aria-selected="mode === 'compare'" :class="{ on: mode === 'compare' }" @click="mode = 'compare'">مقایسه</button>
      </div>
    </div>

    <svg :viewBox="viewBox" role="img" :aria-label="`شماتیک بدن${bmi ? `، شاخص تودهٔ بدنی ${toFaDigits(bmi)}` : ''}`">
      <defs>
        <linearGradient :id="`${uid}f`" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" :stop-color="compact ? '#3aa67e' : '#8be8c6'" />
          <stop offset="0.55" :stop-color="compact ? '#1b6e52' : '#3fb58b'" />
          <stop offset="1" :stop-color="compact ? '#0f4a37' : '#1b7a5a'" />
        </linearGradient>
        <radialGradient :id="`${uid}h`" cx="0.5" cy="0.3" r="0.55">
          <stop offset="0" stop-color="#fff" stop-opacity="0.45" />
          <stop offset="1" stop-color="#fff" stop-opacity="0" />
        </radialGradient>
        <linearGradient :id="`${uid}g`" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stop-color="#c9a25a" />
          <stop offset="0.5" stop-color="#f6dea8" />
          <stop offset="1" stop-color="#c9a25a" />
        </linearGradient>
        <filter :id="`${uid}glow`" x="-30%" y="-10%" width="160%" height="120%">
          <feGaussianBlur stdDeviation="7" />
        </filter>
        <pattern v-if="!compact" :id="`${uid}grid`" width="20" height="20" patternUnits="userSpaceOnUse">
          <path d="M20 0H0V20" fill="none" stroke="rgb(160 240 210 / 0.07)" stroke-width="1" />
        </pattern>
        <linearGradient :id="`${uid}scan`" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stop-color="#8be8c6" stop-opacity="0" />
          <stop offset="1" stop-color="#8be8c6" stop-opacity="0.35" />
        </linearGradient>
        <clipPath :id="`${uid}clip`">
          <path :d="shown.body" /><path :d="shown.armR" /><path :d="shown.armL" />
          <ellipse :cx="CX" cy="52" :rx="male ? 23 : 21.5" ry="29" />
        </clipPath>
      </defs>

      <!-- backdrop -->
      <template v-if="!compact">
        <rect x="0" y="0" :width="W" height="520" :fill="`url(#${uid}grid)`" />
        <ellipse :cx="CX" cy="503" rx="96" ry="12" fill="#8be8c6" opacity="0.16" />
        <ellipse :cx="CX" cy="503" rx="56" ry="6" fill="#8be8c6" opacity="0.22" />
      </template>
      <ellipse v-else :cx="CX" cy="504" rx="70" ry="8" fill="#0f4a37" opacity="0.12" />

      <!-- glow -->
      <g v-if="!compact" :filter="`url(#${uid}glow)`" opacity="0.55">
        <path :d="shown.body" fill="#3fb58b" /><path :d="shown.armR" fill="#3fb58b" /><path :d="shown.armL" fill="#3fb58b" />
      </g>

      <!-- back half of tape rings (behind body) -->
      <g v-if="!compact && labels" class="tape-back">
        <template v-for="t in tags" :key="'b' + t.k">
          <path :d="`M${t.ring.cx - t.ring.rx},${t.y} A${t.ring.rx},${t.ring.rx * 0.2} 0 0 1 ${t.ring.cx + t.ring.rx},${t.y}`" />
        </template>
      </g>

      <!-- hair -->
      <path v-if="!male" class="hair" :d="`M${CX - 25},60 C${CX - 30},20 ${CX + 30},20 ${CX + 25},60 C${CX + 27},80 ${CX + 22},92 ${CX + 14},96 L${CX - 14},96 C${CX - 22},92 ${CX - 27},80 ${CX - 25},60Z`" />

      <!-- body -->
      <g class="fig" :class="{ faded: mode === 'compare' }">
        <path class="arm" :d="shown.armR" :fill="`url(#${uid}f)`" />
        <path class="arm" :d="shown.armL" :fill="`url(#${uid}f)`" />
        <path class="torso" :d="shown.body" :fill="`url(#${uid}f)`" />
        <ellipse class="head" :cx="CX" cy="52" :rx="male ? 23 : 21.5" ry="29" :fill="`url(#${uid}f)`" />
        <path v-if="male" class="hair m" :d="`M${CX - 23},48 C${CX - 25},16 ${CX + 25},16 ${CX + 23},44 C${CX + 16},31 ${CX - 16},31 ${CX - 23},44Z`" />
        <g :clip-path="`url(#${uid}clip)`">
          <rect :x="CX - 140" y="20" width="280" height="300" :fill="`url(#${uid}h)`" />
          <!-- anatomy hints -->
          <path v-if="!compact" class="hint" :d="`M${CX},118 L${CX},${male ? 300 : 296}`" />
          <path v-if="!compact && male" class="hint" :d="`M${CX - 34},${156} Q${CX - 16},${168} ${CX - 2},${156} M${CX + 34},${156} Q${CX + 16},${168} ${CX + 2},${156}`" />
          <path v-if="!compact && !male" class="hint" :d="`M${CX - 38},${166} Q${CX - 20},${184} ${CX - 4},${168} M${CX + 38},${166} Q${CX + 20},${184} ${CX + 4},${168}`" />
          <circle v-if="!compact" class="hint dot" :cx="CX" cy="244" r="1.6" />
          <!-- scan line -->
          <rect v-if="!compact" class="scan" :x="CX - 140" y="-40" width="280" height="40" :fill="`url(#${uid}scan)`" />
        </g>
        <path class="edge" :d="shown.body" /><path class="edge" :d="shown.armR" /><path class="edge" :d="shown.armL" />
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
          <g :transform="`translate(${t.side === 'R' ? 300 : 8},${t.py - 20})`">
            <rect class="pill" width="92" height="40" rx="12" />
            <text x="82" y="16" text-anchor="start" class="pl">{{ t.t }}</text>
            <text x="82" y="33" text-anchor="start" class="pv">{{ t.v }}&#160;<tspan class="pu">سانت</tspan></text>
            <g v-if="t.dTxt" :transform="`translate(0,44)`">
              <rect class="dpill" :class="(t.d || 0) < 0 ? 'down' : 'up'" x="0" width="92" height="18" rx="9" />
              <text x="46" y="12.5" text-anchor="middle" class="dt">{{ t.dTxt }}</text>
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
.bs.dark { padding: 14px 12px 12px; border-radius: 26px; box-sizing: border-box; color: #fff; background: radial-gradient(110% 70% at 50% 35%, #145a43 0%, #0b3a2b 55%, #072519 100%); box-shadow: 0 28px 50px -30px rgb(7 37 25 / 0.95), inset 0 1px 0 rgb(255 255 255 / 0.1); }
.bs.compact { align-items: center; }
.bs.compact svg { max-width: 120px; }

.bs-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.bs-title { display: flex; align-items: center; gap: 7px; }
.bs-title b { font-size: 14px; font-weight: 900; }
.bs-title small { font-size: 11.5px; font-weight: 700; color: rgb(255 255 255 / 0.7); }
.bs-dot { width: 8px; height: 8px; border-radius: 50%; background: #8be8c6; box-shadow: 0 0 0 4px rgb(139 232 198 / 0.18); }
.seg { display: inline-flex; padding: 3px; border-radius: 12px; background: rgb(255 255 255 / 0.08); border: 1px solid rgb(255 255 255 / 0.1); }
.seg button { border: 0; background: none; color: rgb(255 255 255 / 0.75); font: 800 11.5px Vazirmatn, sans-serif; padding: 6px 10px; border-radius: 9px; cursor: pointer; }
.seg button.on { background: linear-gradient(180deg, #f6dea8, #d4ad62); color: #2b1d05; }

.fig path, .fig ellipse { transition: d 0.6s ease, opacity 0.3s; }
.fig.faded { opacity: 0.92; }
.edge { fill: none; stroke: rgb(200 255 232 / 0.55); stroke-width: 1.1; }
.compact .edge { stroke: rgb(255 255 255 / 0.25); }
.arm { stroke: rgb(7 37 25 / 0.35); stroke-width: 1; }
.hair { fill: #0e4433; }
.dark .hair { fill: #2f9470; }
.dark .hair.m { fill: #2a8a66; }
.hint { fill: none; stroke: rgb(7 37 25 / 0.22); stroke-width: 1.2; stroke-linecap: round; }
.hint.dot { fill: rgb(7 37 25 / 0.3); stroke: none; }
.scan { animation: scan 3.6s ease-in-out infinite; }
@keyframes scan { 0% { transform: translateY(20px); opacity: 0; } 15% { opacity: 1; } 85% { opacity: 1; } 100% { transform: translateY(330px); opacity: 0; } }

.ghost path { fill: rgb(246 222 168 / 0.06); stroke: #f3d79a; stroke-width: 1.8; stroke-dasharray: 6 5; }
.ghost.thin path { fill: none; stroke: #c9a25a; stroke-width: 2.4; }

.tape-back path { fill: none; stroke: rgb(246 222 168 / 0.35); stroke-width: 1.4; stroke-dasharray: 3 3; }
.tape { fill: none; stroke-width: 2.6; stroke-linecap: round; }
.knot { fill: #f6dea8; stroke: #7a5a1f; stroke-width: 1; }
.lead { fill: none; stroke: rgb(246 222 168 / 0.55); stroke-width: 1; }
.pill { fill: rgb(255 255 255 / 0.96); }
.pl { font: 700 10px Vazirmatn, sans-serif; fill: #5d6a63; }
.pv { font: 900 15px Vazirmatn, sans-serif; fill: #0d2a21; }
.pu { font: 700 9.5px Vazirmatn, sans-serif; fill: #6a776f; }
.dpill.down { fill: #8be8c6; }
.dpill.up { fill: #f2b8a5; }
.dt { font: 800 9.5px Vazirmatn, sans-serif; fill: #072519; }

.bs-foot { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 14px; font-size: 11.5px; font-weight: 700; color: rgb(255 255 255 / 0.75); }
.bs-foot span { display: inline-flex; align-items: center; gap: 6px; }
.sw { width: 14px; height: 10px; border-radius: 3px; display: inline-block; }
.sw.now { background: linear-gradient(#8be8c6, #1b7a5a); }
.sw.ghost { border: 1.5px dashed #f3d79a; }
.wd { padding: 3px 9px; border-radius: 999px; font-weight: 800; }
.wd.down { background: rgb(139 232 198 / 0.16); color: #a8f0d6; }
.wd.up { background: rgb(242 184 165 / 0.16); color: #f6c7b8; }
.est { color: rgb(255 255 255 / 0.6); }

@media (prefers-reduced-motion: reduce) {
  .scan { animation: none; opacity: 0; }
  .fig path, .fig ellipse { transition: none; }
}
</style>
