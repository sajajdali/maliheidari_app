<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { toFaDigits } from '../utils/persian'

export type LatestOtpPayload = {
  id?: number
  code?: string | null
  status?: 'valid' | 'expired' | 'used' | string
  expires_at?: string | null
  expires_in_seconds?: number
  created_at?: string | null
  used_at?: string | null
  attempts?: number
} | null

const props = withDefaults(
  defineProps<{
    otp: LatestOtpPayload
    compact?: boolean
  }>(),
  { compact: false }
)

const nowMs = ref(Date.now())
let tick: number | null = null

onMounted(() => {
  tick = window.setInterval(() => {
    nowMs.value = Date.now()
  }, 250)
})

onUnmounted(() => {
  if (tick) window.clearInterval(tick)
})

watch(
  () => props.otp?.id,
  () => {
    nowMs.value = Date.now()
  }
)

const derived = computed(() => {
  const otp = props.otp
  if (!otp) {
    return {
      status: 'none' as const,
      remaining: 0,
      progress: 0,
      code: '— — — —',
      digits: [] as string[],
      label: 'بدون کد',
      tone: 'muted' as const,
    }
  }

  const expiresMs = otp.expires_at ? new Date(otp.expires_at).getTime() : 0
  const remaining = expiresMs ? Math.max(0, Math.ceil((expiresMs - nowMs.value) / 1000)) : Math.max(0, otp.expires_in_seconds || 0)
  let status: 'valid' | 'expired' | 'used' | 'none' = (otp.status as any) || 'expired'
  if (otp.used_at || otp.status === 'used') status = 'used'
  else if (remaining <= 0 || otp.status === 'expired') status = 'expired'
  else status = 'valid'

  const total = 120
  const progress = status === 'valid' ? Math.max(0, Math.min(1, remaining / total)) : 0
  const rawDigits = (otp.code || '').replace(/\D/g, '').slice(0, 4)
  const digits = rawDigits ? rawDigits.split('').map((d) => toFaDigits(d)) : []
  const code = digits.length ? digits.join(' ') : '· · · ·'

  const map = {
    valid: { label: 'معتبر', tone: 'ok' as const },
    expired: { label: 'منقضی', tone: 'near' as const },
    used: { label: 'استفاده‌شده', tone: 'muted' as const },
    none: { label: 'بدون کد', tone: 'muted' as const },
  }

  return {
    status,
    remaining,
    progress,
    code,
    digits,
    label: map[status].label,
    tone: map[status].tone,
  }
})

const mmss = computed(() => {
  const s = derived.value.remaining
  const m = Math.floor(s / 60)
  const r = s % 60
  return toFaDigits(`${String(m).padStart(2, '0')}:${String(r).padStart(2, '0')}`)
})

const ringStyle = computed(() => {
  const p = derived.value.progress
  const deg = Math.round(p * 360)
  const color = derived.value.status === 'valid' ? '#1b6e52' : '#b9c2bd'
  return {
    background: `conic-gradient(${color} ${deg}deg, rgb(13 42 33 / 0.08) 0deg)`,
  }
})
</script>

<template>
  <section
    class="otp-card"
    :class="{ compact, chip: compact }"
    aria-live="polite"
    data-testid="panel-latest-otp"
  >
    <!-- Compact: tiny elegant chip for chat sidebar -->
    <template v-if="compact">
      <div class="chip-row">
        <span class="chip-ico" aria-hidden="true">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="5" y="11" width="14" height="10" rx="2" />
            <path d="M8 11V8a4 4 0 0 1 8 0v3" />
          </svg>
        </span>
        <span class="chip-label">کد ورود</span>
        <span class="chip-code" dir="ltr">
          <template v-if="derived.digits.length">
            <i v-for="(d, i) in derived.digits" :key="i">{{ d }}</i>
          </template>
          <template v-else>— — — —</template>
        </span>
        <span class="chip-pill" :class="derived.tone">{{ derived.label }}</span>
        <span v-if="derived.status === 'valid'" class="chip-timer" dir="ltr">{{ mmss }}</span>
      </div>
    </template>

    <!-- Full card for profile -->
    <template v-else>
      <header class="otp-top">
        <div class="otp-title">
          <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="5" y="11" width="14" height="10" rx="2" />
            <path d="M8 11V8a4 4 0 0 1 8 0v3" />
          </svg>
          <b>آخرین کد ورود</b>
        </div>
        <span class="pill" :class="derived.tone">{{ derived.label }}</span>
      </header>

      <div class="otp-body">
        <div class="ring-wrap" :style="ringStyle" aria-hidden="true">
          <div class="ring-inner">
            <span class="timer" dir="ltr">{{ derived.status === 'valid' ? mmss : '۰۰:۰۰' }}</span>
            <span class="timer-sub">{{ derived.status === 'valid' ? 'مانده' : '—' }}</span>
          </div>
        </div>
        <div class="code-col">
          <span class="code" dir="ltr">
            <template v-if="derived.digits.length">
              <i v-for="(d, i) in derived.digits" :key="i">{{ d }}</i>
            </template>
            <template v-else>
              <i>·</i><i>·</i><i>·</i><i>·</i>
            </template>
          </span>
          <span class="hint">
            <template v-if="derived.status === 'valid'">{{ toFaDigits(derived.remaining) }} ثانیه تا انقضا</template>
            <template v-else-if="derived.status === 'used'">کد مصرف شده است</template>
            <template v-else-if="derived.status === 'expired'">کد منقضی شده — درخواست جدید لازم است</template>
            <template v-else>هنوز کدی برای این موبایل ثبت نشده</template>
          </span>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped>
.otp-card {
  font-family: Vazirmatn, Tahoma, sans-serif;
  border-radius: 14px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  background:
    radial-gradient(120% 90% at 100% 0%, rgb(201 162 90 / 0.16), transparent 55%),
    linear-gradient(160deg, rgb(255 255 255 / 0.92), rgb(255 255 255 / 0.72));
  border: 1px solid rgb(27 110 82 / 0.12);
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.85) inset, 0 14px 28px -22px rgb(13 42 33 / 0.35);
  color: #0d2a21;
}

/* —— Compact chip (chat sidebar) —— */
.otp-card.chip {
  padding: 6px 8px;
  gap: 0;
  border-radius: 10px;
  box-shadow: 0 1px 0 rgb(255 255 255 / 0.8) inset, 0 8px 18px -14px rgb(13 42 33 / 0.28);
}
.chip-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
  min-width: 0;
}
.chip-ico {
  width: 20px;
  height: 20px;
  border-radius: 6px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  color: #14553f;
  background: rgb(27 110 82 / 0.1);
}
.chip-label {
  font-size: 10.5px;
  font-weight: 800;
  color: #5d6a63;
  white-space: nowrap;
}
.chip-code {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 13px;
  font-weight: 900;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
  color: #0f4a37;
  direction: ltr;
  unicode-bidi: isolate;
}
.chip-code i {
  font-style: normal;
  min-width: 0.85em;
  text-align: center;
}
.chip-pill {
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 9.5px;
  font-weight: 800;
  padding: 2px 6px;
  border-radius: 999px;
  white-space: nowrap;
}
.chip-pill.ok { color: #14553f; background: rgb(27 110 82 / 0.12); }
.chip-pill.near { color: #8a6010; background: rgb(217 166 43 / 0.18); }
.chip-pill.muted { color: #5d6a63; background: rgb(13 42 33 / 0.07); }
.chip-timer {
  margin-inline-start: auto;
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 10.5px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: #34433c;
  direction: ltr;
  unicode-bidi: isolate;
}

/* —— Full card (profile) —— */
.otp-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.otp-title {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #0d2a21;
  font-family: Vazirmatn, Tahoma, sans-serif;
}
.otp-title b {
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 12px;
  font-weight: 900;
}
.pill {
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 10.5px;
  font-weight: 800;
  padding: 3px 8px;
  border-radius: 999px;
}
.pill.ok { color: #14553f; background: rgb(27 110 82 / 0.12); }
.pill.near { color: #8a6010; background: rgb(217 166 43 / 0.18); }
.pill.muted { color: #5d6a63; background: rgb(13 42 33 / 0.07); }
.otp-body { display: flex; align-items: center; gap: 12px; }
.ring-wrap {
  width: 58px;
  height: 58px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
}
.ring-inner {
  width: calc(100% - 8px);
  height: calc(100% - 8px);
  border-radius: 50%;
  background: #ffffff;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 1px;
  box-shadow: 0 0 0 1px rgb(13 42 33 / 0.04);
}
.timer {
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 12px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  line-height: 1;
  color: #0d2a21;
  letter-spacing: 0.02em;
  direction: ltr;
  unicode-bidi: isolate;
}
.timer-sub {
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 9px;
  font-weight: 700;
  color: #6a776f;
}
.code-col { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.code {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 22px;
  font-weight: 900;
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
  color: #0f4a37;
  direction: ltr;
  unicode-bidi: isolate;
}
.code i {
  font-style: normal;
  min-width: 1em;
  text-align: center;
  padding: 4px 0;
  border-radius: 7px;
  background: rgb(27 110 82 / 0.07);
}
.hint {
  font-family: Vazirmatn, Tahoma, sans-serif;
  font-size: 11px;
  font-weight: 600;
  color: #5d6a63;
  line-height: 1.55;
}
</style>
