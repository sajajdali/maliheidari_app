<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { extractErrorMessage } from '@heidari/api'
import { formatJalaliShort, toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelToastStore } from '../stores/toast'

const props = defineProps<{ clientId: number; firstName?: string }>()
const toast = usePanelToastStore()

type Device = { id: number; label: string; platform: string; standalone: boolean; created_at: string | null; last_success_at: string | null; failures: number; last_error: string | null }
type Log = { id: number; title: string; category: string; status: string; platform: string | null; error: string | null; created_at: string | null }

const loading = ref(true)
const sending = ref(false)
const configured = ref(true)
const enabled = ref(true)
const prefs = ref<Record<string, boolean>>({})
const devices = ref<Device[]>([])
const logs = ref<Log[]>([])
const showLogs = ref(false)

async function load() {
  loading.value = true
  try {
    const { data } = await panelApi.get(`/clients/${props.clientId}/push`)
    configured.value = data.configured
    enabled.value = data.enabled
    prefs.value = data.prefs || {}
    devices.value = data.devices || []
    logs.value = data.logs || []
  } catch {
    devices.value = []
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => props.clientId, load)

const offCats = computed(() =>
  [
    ['reminders', 'یادآوری‌ها'],
    ['messages', 'پیام‌ها'],
    ['chat', 'چت'],
  ]
    .filter(([k]) => prefs.value[k] === false)
    .map(([, t]) => t),
)

async function sendTest() {
  sending.value = true
  try {
    const { data } = await panelApi.post(`/clients/${props.clientId}/push/test`)
    if (data.ok) toast.ok(`اعلان آزمایشی به ${toFaDigits(data.sent)} دستگاه رسید.`)
    else toast.error(data.errors?.[0] || 'ارسال انجام نشد.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    sending.value = false
    load()
  }
}

async function removeDevice(d: Device) {
  if (!window.confirm(`اعلان روی «${d.label}» حذف شود؟`)) return
  try {
    await panelApi.delete(`/clients/${props.clientId}/push/devices/${d.id}`)
    devices.value = devices.value.filter((x) => x.id !== d.id)
  } catch (err) {
    toast.error(extractErrorMessage(err))
  }
}

const statusText: Record<string, string> = { sent: 'رسید', failed: 'خطا', expired: 'حذف‌شده', skipped: 'خاموش' }
const catText: Record<string, string> = { reminders: 'یادآوری', messages: 'پیام', chat: 'چت', test: 'آزمایشی' }
</script>

<template>
  <section class="card up push-card" data-testid="client-push-card">
    <div class="pc-head">
      <span class="pc-ico" :class="{ on: devices.length }" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8" /><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0" /></svg>
      </span>
      <div class="pc-t">
        <h2 class="h2">اعلان گوشی</h2>
        <span class="pc-sub">
          <template v-if="loading">در حال بررسی…</template>
          <template v-else-if="devices.length">روی {{ toFaDigits(devices.length) }} دستگاه فعال است</template>
          <template v-else>هنوز فعال نکرده</template>
        </span>
      </div>
      <span class="pc-pill" :class="devices.length ? 'ok' : 'idle'">{{ devices.length ? 'فعال' : 'غیرفعال' }}</span>
    </div>

    <p v-if="!configured" class="pc-warn">کلید اعلان روی سرور ساخته نشده (php artisan push:vapid).</p>
    <p v-else-if="!enabled" class="pc-warn">ارسال اعلان در تنظیمات خاموش است.</p>

    <ul v-if="devices.length" class="pc-devs">
      <li v-for="d in devices" :key="d.id">
        <span class="pc-dev-ico" aria-hidden="true">{{ d.platform === 'ios' ? '' : d.platform === 'android' ? '🤖' : '💻' }}</span>
        <div class="pc-dev-t">
          <b>{{ d.label }}</b>
          <small v-if="d.last_error" class="err">{{ d.last_error }}</small>
          <small v-else>آخرین ارسال موفق: {{ d.last_success_at ? formatJalaliShort(d.last_success_at) : '—' }}</small>
        </div>
        <button type="button" class="pc-x" aria-label="حذف دستگاه" @click="removeDevice(d)">×</button>
      </li>
    </ul>
    <p v-else-if="!loading" class="pc-hint">
      مراجع باید در اپ (پروفایل یا کارت بالای صفحهٔ خانه) «روشن کردن اعلان‌ها» را بزند. در آیفون اول باید اپ را به صفحهٔ اصلی اضافه کند.
    </p>

    <p v-if="offCats.length" class="pc-hint">مراجع این دسته‌ها را خاموش کرده: <b>{{ offCats.join('، ') }}</b></p>

    <div class="pc-acts">
      <button type="button" class="btn pri" :disabled="sending || !devices.length || !configured" data-testid="client-push-test" @click="sendTest">
        {{ sending ? 'در حال ارسال…' : 'ارسال اعلان آزمایشی' }}
      </button>
      <button v-if="logs.length" type="button" class="btn gh" @click="showLogs = !showLogs">{{ showLogs ? 'بستن' : 'آخرین اعلان‌ها' }}</button>
    </div>

    <ul v-if="showLogs" class="pc-logs">
      <li v-for="l in logs" :key="l.id">
        <span class="st" :class="l.status">{{ statusText[l.status] || l.status }}</span>
        <span class="lt" :title="l.error || ''">{{ l.title }}</span>
        <span class="lc">{{ catText[l.category] || l.category }} · {{ l.created_at ? formatJalaliShort(l.created_at) : '' }}</span>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.push-card { display: flex; flex-direction: column; gap: 10px; }
.pc-head { display: flex; align-items: center; gap: 10px; }
.pc-ico { width: 38px; height: 38px; border-radius: 11px; display: grid; place-items: center; color: #6b7c74; background: #efece5; flex: 0 0 auto; }
.pc-ico.on { color: #0f4a37; background: #dcebe2; }
.pc-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.pc-t .h2 { margin: 0; }
.pc-sub { font-size: 11.5px; color: #6b7c74; font-weight: 600; }
.pc-pill { font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 999px; }
.pc-pill.ok { color: #0f4a37; background: #d9ecdf; }
.pc-pill.idle { color: #6b7c74; background: #efece5; }
.pc-warn { margin: 0; font-size: 12px; font-weight: 700; color: #8a5a12; background: #fbf1dc; border-radius: 10px; padding: 8px 10px; }
.pc-hint { margin: 0; font-size: 11.5px; line-height: 1.8; color: #5e6f67; font-weight: 600; }
.pc-devs { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.pc-devs li { display: flex; align-items: center; gap: 9px; padding: 8px 10px; border-radius: 12px; background: #f7f5f0; }
.pc-dev-ico { width: 26px; text-align: center; font-size: 16px; }
.pc-dev-t { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
.pc-dev-t b { font-size: 12.5px; }
.pc-dev-t small { font-size: 10.5px; color: #7a8a82; font-weight: 600; }
.pc-dev-t small.err { color: #a4321f; }
.pc-x { width: 26px; height: 26px; border-radius: 8px; border: 0; cursor: pointer; background: transparent; color: #9aa59f; font-size: 18px; line-height: 1; }
.pc-x:hover { background: #f1dfd9; color: #a4321f; }
.pc-acts { display: flex; gap: 8px; flex-wrap: wrap; }
.pc-acts .btn { flex: 1; }
.pc-logs { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; max-height: 240px; overflow: auto; }
.pc-logs li { display: grid; grid-template-columns: auto 1fr; gap: 2px 8px; padding: 6px 8px; border-radius: 9px; background: #faf9f5; font-size: 11.5px; }
.pc-logs .st { grid-row: span 2; align-self: center; font-size: 10.5px; font-weight: 800; padding: 3px 7px; border-radius: 7px; background: #efece5; color: #6b7c74; }
.pc-logs .st.sent { background: #d9ecdf; color: #0f4a37; }
.pc-logs .st.failed { background: #f7e2dc; color: #a4321f; }
.pc-logs .lt { font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pc-logs .lc { color: #7a8a82; font-size: 10.5px; }
</style>
