<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { BottomSheet, toFaDigits } from '@heidari/ui'
import { clientApi } from '../api'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'

export type ContactRequestType = 'support' | 'appointment'

const props = defineProps<{
  open: boolean
  type: ContactRequestType
  source: string
}>()

const emit = defineEmits<{
  close: []
}>()

const auth = useClientAuthStore()
const toast = useClientToastStore()

type PhoneRow = {
  id: string
  label: string
  number: string
  kind: string
  tel: string
  wa?: string | null
}

const phones = ref<PhoneRow[]>([])
const logging = ref(false)
const openLogged = ref(false)

const title = computed(() =>
  props.type === 'appointment' ? 'تماس و رزرو نوبت' : 'تماس با پشتیبانی',
)
const subtitle = computed(() =>
  props.type === 'appointment'
    ? 'یکی از شماره‌ها را بزن تا رزرو حضوری انجام شود. درخواستت برای کلینیک ثبت می‌شود.'
    : 'پشتیبانی Heidari Diet آمادهٔ پاسخ‌گویی است. با زدن هر شماره، درخواستت ثبت می‌شود.',
)

const hours = computed(() => auth.clinic?.hours || '')
const address = computed(() => auth.clinic?.address || '')

watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen) {
      openLogged.value = false
      return
    }
    await auth.fetchClinicInfo()
    phones.value = normalizePhones(auth.clinic)
    if (!openLogged.value) {
      openLogged.value = true
      await recordRequest()
    }
  },
)

function normalizePhones(clinic: any): PhoneRow[] {
  const list = Array.isArray(clinic?.phones) ? clinic.phones : []
  if (list.length) {
    return list.map((p: any, i: number) => ({
      id: String(p.id || `p-${i}`),
      label: String(p.label || 'تماس'),
      number: String(p.number || ''),
      kind: String(p.kind || 'phone'),
      tel: String(p.tel || p.number || ''),
      wa: p.wa || null,
    }))
  }
  const fallback: PhoneRow[] = []
  if (clinic?.phone) {
    fallback.push({
      id: 'main',
      label: 'پشتیبانی کلینیک',
      number: clinic.phone,
      kind: 'landline',
      tel: clinic.phone,
      wa: null,
    })
  }
  return fallback
}

async function recordRequest(extra?: { phone_tapped?: string; phone_label?: string }) {
  logging.value = true
  try {
    const { data } = await clientApi.post('/contact-requests', {
      type: props.type,
      source: props.source,
      mobile: auth.pendingMobile || auth.client?.mobile || undefined,
      phone_tapped: extra?.phone_tapped,
      phone_label: extra?.phone_label,
    })
    if (Array.isArray(data?.phones) && data.phones.length) {
      phones.value = normalizePhones({ phones: data.phones })
    }
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    logging.value = false
  }
}

async function dial(phone: PhoneRow) {
  await recordRequest({ phone_tapped: phone.number, phone_label: phone.label })
  window.location.href = `tel:${phone.tel}`
}

async function openWhatsApp(phone: PhoneRow) {
  if (!phone.wa) return
  await recordRequest({ phone_tapped: phone.number, phone_label: `${phone.label} · واتساپ` })
  window.open(phone.wa, '_blank', 'noopener')
}

function displayNumber(n: string) {
  return toFaDigits(n)
}
</script>

<template>
  <BottomSheet :open="open" :title="title" @close="emit('close')">
    <p class="lead">{{ subtitle }}</p>

    <div v-if="hours || address" class="meta">
      <span v-if="hours" class="chip">
        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
        {{ hours }}
      </span>
      <span v-if="address" class="chip muted">{{ address }}</span>
    </div>

    <ul v-if="phones.length" class="phone-list" role="list">
      <li v-for="(p, i) in phones" :key="p.id" class="phone-card" :style="{ animationDelay: `${0.05 + i * 0.06}s` }">
        <div class="phone-ico" :class="p.kind">
          <svg v-if="p.kind === 'whatsapp'" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
            <path d="M12.04 2a9.9 9.9 0 0 0-8.5 14.9L2 22l5.3-1.4A9.9 9.9 0 1 0 12.04 2zm0 1.8a8.1 8.1 0 0 1 6.9 12.2l-.3.5.2 1.2.7 2.6-2.7-.7-1.1.3A8.1 8.1 0 1 1 12.04 3.8zm4.5 10.5c-.2-.1-1.4-.7-1.6-.8-.2-.1-.4-.1-.6.1-.2.2-.7.8-.8 1-.1.2-.3.2-.5.1-1.5-.6-2.8-1.6-3.7-3-.2-.3 0-.4.1-.6l.5-.6c.1-.2.1-.3 0-.5l-.8-1.8c-.2-.4-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.2.3-.9.9-.9 2.1s.9 2.4 1 2.5c.1.2 1.8 2.9 4.5 3.9 1.6.6 2.2.6 3 .5.5-.1 1.4-.6 1.6-1.1.2-.5.2-1 .1-1.1-.1 0-.3-.1-.5-.2z" />
          </svg>
          <svg v-else aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z" />
          </svg>
        </div>
        <div class="phone-txt">
          <b>{{ p.label }}</b>
          <span dir="ltr">{{ displayNumber(p.number) }}</span>
        </div>
        <div class="phone-acts">
          <button type="button" class="btn-call" :disabled="logging" @click="dial(p)">تماس</button>
          <button v-if="p.wa" type="button" class="btn-wa" :disabled="logging" aria-label="واتساپ" @click="openWhatsApp(p)">
            واتساپ
          </button>
        </div>
      </li>
    </ul>
    <p v-else class="empty">هنوز شماره‌ای در تنظیمات کلینیک ثبت نشده است.</p>

    <p class="note">با هر تماس، یک درخواست برای کارشناس پنل ثبت می‌شود تا پیگیری کنند.</p>
  </BottomSheet>
</template>

<style scoped>
.lead {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.9;
  font-weight: 600;
  color: #4f5d56;
}
.meta {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.chip {
  display: inline-flex;
  align-items: flex-start;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 14px;
  font-size: 12px;
  font-weight: 700;
  line-height: 1.7;
  color: #0f4a37;
  background: rgb(27 110 82 / 0.08);
}
.chip svg { flex: 0 0 auto; margin-top: 2px; }
.chip.muted {
  color: #5d6a63;
  background: rgb(13 42 33 / 0.05);
}
.phone-list {
  list-style: none;
  margin: 4px 0 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.phone-card {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px;
  border-radius: 18px;
  background: linear-gradient(160deg, rgb(255 255 255 / 0.95), rgb(255 255 255 / 0.72));
  border: 1px solid rgb(13 42 33 / 0.06);
  box-shadow: 0 1px 0 #fff inset, 0 14px 28px -22px rgb(15 74 55 / 0.45);
  animation: rise 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.phone-ico {
  width: 46px;
  height: 46px;
  border-radius: 15px;
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 10px 18px -10px rgb(15 74 55 / 0.75);
}
.phone-ico.whatsapp {
  background: linear-gradient(180deg, #c9a25a, #8a6a32);
}
.phone-txt {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 3px;
}
.phone-txt b {
  font-size: 14px;
  font-weight: 900;
  color: #0d2a21;
}
.phone-txt span {
  font-size: 15px;
  font-weight: 800;
  letter-spacing: 0.02em;
  color: #14553f;
}
.phone-acts {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.btn-call,
.btn-wa {
  min-height: 36px;
  padding: 0 14px;
  border-radius: 11px;
  border: 0;
  cursor: pointer;
  font: 800 12.5px/1 Vazirmatn, sans-serif;
}
.btn-call {
  color: #ffffff;
  background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 8px 16px -10px rgb(15 74 55 / 0.8);
}
.btn-wa {
  color: #7a5a22;
  background: rgb(201 162 90 / 0.18);
}
.btn-call:disabled,
.btn-wa:disabled { opacity: 0.55; cursor: wait; }
.empty {
  margin: 8px 0 0;
  padding: 16px;
  text-align: center;
  border-radius: 16px;
  font-size: 13px;
  font-weight: 700;
  color: #6a776f;
  background: rgb(13 42 33 / 0.04);
}
.note {
  margin: 4px 0 0;
  font-size: 11.5px;
  line-height: 1.8;
  font-weight: 600;
  color: #8a968f;
  text-align: center;
}
@keyframes rise {
  from { opacity: 0; transform: translateY(12px); }
  to { opacity: 1; transform: none; }
}
</style>
