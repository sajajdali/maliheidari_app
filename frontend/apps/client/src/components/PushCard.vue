<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useClientAuthStore } from '../stores/auth'
import { useClientToastStore } from '../stores/toast'
import { dismissHomeCard, homeCardDismissed, usePush, type PushPrefs } from '../utils/push'
import { isStandaloneDisplay } from '../utils/navigation'
import { promptNativeInstall, usePwaInstallOffer } from '../utils/pwaInstall'

const props = withDefaults(defineProps<{ variant?: 'home' | 'profile' }>(), { variant: 'profile' })

const auth = useClientAuthStore()
const toast = useClientToastStore()
const { state, status, platform, enablePush, disablePush, refreshPush, savePushPrefs, sendTestPush } = usePush()

const iosSheet = ref(false)
const justEnabled = ref(false)
const hiddenOnHome = ref(homeCardDismissed())
const testing = ref(false)
const testResult = ref<{ ok: boolean; message: string } | null>(null)
const tipOpen = ref(false)

// Android in a Chrome tab → notifications show as «Chrome». Installed (WebAPK) → own name + icon.
const { canNativeInstall } = usePwaInstallOffer()
const inBrowserTab = computed(() => platform === 'android' && !isStandaloneDisplay())
const installHelp = ref(false)
async function onInstallApp() {
  if (canNativeInstall.value) {
    const r = await promptNativeInstall()
    if (r === 'accepted') {
      toast.ok('نصب شد ✅ از این به بعد اپ را از آیکون «Heidari Diet» روی صفحهٔ گوشی باز کن.')
      return
    }
    if (r === 'dismissed') return
  }
  installHelp.value = true
}

onMounted(() => {
  void refreshPush()
})

const firstName = computed(() => auth.client?.first_name || 'دوست من')

const showHome = computed(() => {
  if (props.variant !== 'home') return false
  if (justEnabled.value) return true
  if (hiddenOnHome.value) return false
  return status.value === 'default' || status.value === 'ios-install'
})

const pill = computed(() => {
  switch (status.value) {
    case 'on':
      return { text: 'روشن', tone: 'on' }
    case 'denied':
      return { text: 'مسدود', tone: 'off' }
    case 'loading':
      return { text: '…', tone: 'idle' }
    default:
      return { text: 'خاموش', tone: 'idle' }
  }
})

const prefRows: Array<{ key: keyof PushPrefs; title: string; hint: string }> = [
  { key: 'reminders', title: 'یادآوری وعده‌ها', hint: 'وقتی وعده‌ای ثبت نشده یا روز خوبی داشتی' },
  { key: 'messages', title: 'پیام‌های کلینیک', hint: 'اطلاعیه‌ها، تمدید برنامه و مطالب جدید' },
  { key: 'chat', title: 'چت با مشاور', hint: 'هر پیام تازه از مشاور تغذیه' },
]

async function onEnable() {
  if (status.value === 'ios-install') {
    iosSheet.value = true
    return
  }
  const result = await enablePush()
  if (result === 'on') {
    justEnabled.value = true
    toast.ok('اعلان‌ها روشن شد.')
    if (props.variant === 'home') {
      window.setTimeout(() => {
        justEnabled.value = false
        hiddenOnHome.value = true
      }, 3500)
    }
  } else if (result === 'denied') {
    toast.warn('اجازهٔ اعلان داده نشد. از پروفایل می‌توانی دوباره روشنش کنی.')
  } else if (state.error) {
    toast.error(state.error)
  }
}

function onLater() {
  dismissHomeCard()
  hiddenOnHome.value = true
}

async function onTogglePref(key: keyof PushPrefs) {
  try {
    await savePushPrefs({ [key]: !state.prefs[key] })
  } catch {
    toast.error('ذخیره نشد؛ دوباره امتحان کن.')
  }
}

async function onTest() {
  testing.value = true
  testResult.value = null
  const r = await sendTestPush()
  testing.value = false
  testResult.value = r
  if (r.ok) {
    toast.ok(r.message)
  } else {
    toast.error(r.message)
  }
}

async function onDisable() {
  await disablePush()
  toast.info('اعلان‌ها روی این گوشی خاموش شد.')
}
</script>

<template>
  <!-- ───────── Home: compact invitation ───────── -->
  <Transition name="pc-fade">
    <section v-if="showHome" class="pc-home" :class="{ done: justEnabled }" data-testid="push-home-card" aria-labelledby="pc-home-title">
      <div class="bell" aria-hidden="true">
        <svg v-if="!justEnabled" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8" /><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0" />
        </svg>
        <svg v-else width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.2 4.2L19 7" /></svg>
        <i v-if="!justEnabled" class="dot" />
      </div>
      <div class="pc-body">
        <template v-if="justEnabled">
          <h2 id="pc-home-title">اعلان‌ها روشن شد</h2>
          <p>از این به بعد یادآوری‌ها و پیام مشاور مثل یک اپ واقعی روی گوشی‌ات می‌آید.</p>
        </template>
        <template v-else>
          <h2 id="pc-home-title">{{ firstName }}، اعلان‌ها را روشن کن</h2>
          <p v-if="status === 'ios-install'">برای اعلان در آیفون، اول اپ را به صفحهٔ اصلی اضافه کن. فقط یک دقیقه طول می‌کشد.</p>
          <p v-else>یادآوری وعده‌ها و پیام مشاور، حتی وقتی گوشی قفل است، روی صفحه می‌آید.</p>
          <div class="pc-acts">
            <button type="button" class="btn-gold" data-testid="push-enable" :disabled="state.busy" @click="onEnable">
              {{ state.busy ? 'لحظه‌ای صبر کن…' : status === 'ios-install' ? 'راهنمای آیفون' : 'روشن کردن اعلان‌ها' }}
            </button>
            <button type="button" class="btn-ghost" data-testid="push-later" @click="onLater">بعداً</button>
          </div>
        </template>
      </div>
    </section>
  </Transition>

  <!-- ───────── Profile: full settings ───────── -->
  <section v-if="variant === 'profile'" class="pc-card" data-testid="push-settings" aria-labelledby="pc-title">
    <header class="pc-hdr">
      <span class="tile" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8" /><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0" />
        </svg>
      </span>
      <div class="pc-ttl">
        <h2 id="pc-title">اعلان‌های گوشی</h2>
        <small>یادآوری‌ها و پیام‌ها، حتی وقتی اپ بسته است</small>
      </div>
      <span class="pill" :class="pill.tone" data-testid="push-status">{{ pill.text }}</span>
    </header>

    <!-- lock-screen preview -->
    <div v-if="status === 'default' || status === 'on'" class="lock" aria-hidden="true">
      <div class="lock-time">۹:۴۱</div>
      <div class="notif">
        <img src="/icons/pwa-192.png?v=7" alt="" width="34" height="34" />
        <div class="n-txt">
          <div class="n-top"><b>Heidari Diet</b><span>الان</span></div>
          <strong>یادآوری ناهار 🍽</strong>
          <span>{{ firstName }} جان، ناهار امروز هنوز ثبت نشده.</span>
        </div>
      </div>
    </div>

    <!-- states -->
    <template v-if="status === 'on'">
      <div v-if="inBrowserTab" class="install-tip" data-testid="push-install-tip">
        <img src="/icons/pwa-192.png?v=7" width="40" height="40" alt="" />
        <div class="it-body">
          <b>اعلان‌ها با اسم و آیکون کلینیک بیاید</b>
          <span>الان اپ داخل Chrome باز است و اعلان‌ها به اسم «Chrome» می‌آیند. اپ را نصب کن تا جداگانه و با آیکون خودش بیاید.</span>
          <button type="button" class="btn-green" data-testid="push-install-app" @click="onInstallApp">نصب اپ روی گوشی</button>
          <ol v-if="installHelp" class="it-steps">
            <li>در Chrome، منوی <b>⋮</b> بالای صفحه را بزن.</li>
            <li><b>«نصب برنامه»</b> (Install app) یا <b>«افزودن به صفحهٔ اصلی»</b> را بزن و تأیید کن.</li>
            <li>از این به بعد اپ را از آیکون <b>Heidari Diet</b> روی صفحهٔ گوشی باز کن.</li>
            <li class="miui">در گوشی‌های شیائومی/پوکو اگر آیکون نیامد: تنظیمات ← برنامه‌ها ← Chrome ← مجوزهای دیگر ← <b>«میان‌برهای صفحهٔ اصلی»</b> را مجاز کن و دوباره امتحان کن.</li>
          </ol>
        </div>
      </div>
      <ul class="prefs">
        <li v-for="row in prefRows" :key="row.key">
          <div>
            <b>{{ row.title }}</b>
            <small>{{ row.hint }}</small>
          </div>
          <button
            type="button"
            class="switch"
            role="switch"
            :aria-checked="state.prefs[row.key]"
            :aria-label="row.title"
            :data-testid="`push-pref-${row.key}`"
            :class="{ on: state.prefs[row.key] }"
            @click="onTogglePref(row.key)"
          >
            <i />
          </button>
        </li>
      </ul>
      <div class="pc-row">
        <button type="button" class="btn-green" data-testid="push-test" :disabled="testing" @click="onTest">
          {{ testing ? 'در حال بررسی رسیدن به گوشی…' : 'ارسال اعلان آزمایشی' }}
        </button>
        <p v-if="testResult" class="test-result" :class="testResult.ok ? 'ok' : 'bad'" role="status" data-testid="push-test-result">{{ testResult.message }}</p>
        <button type="button" class="btn-link" :disabled="state.busy" @click="onDisable">خاموش کردن روی این گوشی</button>
      </div>
      <div v-if="platform === 'android'" class="tip" :class="{ open: tipOpen }">
        <button type="button" class="tip-q" @click="tipOpen = !tipOpen">
          اعلان دیر می‌رسد؟
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 9l6 6 6-6" /></svg>
        </button>
        <ol v-if="tipOpen">
          <li>روی آیکون اپ (یا Chrome) انگشت را نگه دار و <b>App info / اطلاعات برنامه</b> را بزن.</li>
          <li>در <b>Battery / باتری</b> گزینهٔ <b>Unrestricted / بدون محدودیت</b> را انتخاب کن.</li>
          <li>در گوشی‌های شیائومی، <b>Autostart</b> را هم روشن کن.</li>
        </ol>
      </div>
    </template>

    <template v-else-if="status === 'default'">
      <p class="pc-text">با روشن کردن اعلان، یادآوری وعده‌ها، پیام مشاور و خبر تمدید برنامه مثل یک اپ واقعی روی صفحهٔ گوشی‌ات می‌آید.</p>
      <button type="button" class="btn-green wide" data-testid="push-enable-profile" :disabled="state.busy" @click="onEnable">
        {{ state.busy ? 'لحظه‌ای صبر کن…' : 'روشن کردن اعلان‌ها' }}
      </button>
    </template>

    <template v-else-if="status === 'ios-install'">
      <p class="pc-text">در آیفون، اعلان فقط وقتی کار می‌کند که اپ را به صفحهٔ اصلی اضافه کرده باشی و از همان آیکون بازش کنی.</p>
      <button type="button" class="btn-green wide" @click="iosSheet = true">راهنمای قدم‌به‌قدم</button>
    </template>

    <template v-else-if="status === 'ios-old'">
      <p class="pc-text">برای دریافت اعلان، iOS گوشی باید نسخهٔ <b>۱۶٫۴</b> یا جدیدتر باشد. از <b>Settings › General › Software Update</b> گوشی را به‌روز کن.</p>
    </template>

    <template v-else-if="status === 'denied'">
      <p class="pc-text">اعلان‌ها برای این اپ مسدود شده‌اند. برای روشن کردن دوباره:</p>
      <ol v-if="platform === 'ios'" class="steps">
        <li><b>Settings / تنظیمات</b> آیفون را باز کن.</li>
        <li><b>Notifications</b> › <b>Heidari Diet</b> را بزن.</li>
        <li><b>Allow Notifications</b> را روشن کن.</li>
      </ol>
      <ol v-else class="steps">
        <li>روی آیکون اپ انگشت را نگه دار و <b>App info</b> را بزن (یا در Chrome روی 🔒 کنار آدرس).</li>
        <li><b>Notifications / اعلان‌ها</b> را باز کن.</li>
        <li><b>Allow / اجازه</b> را روشن کن و به اپ برگرد.</li>
      </ol>
      <button type="button" class="btn-ghost-dark wide" @click="refreshPush()">روشن کردم، دوباره بررسی کن</button>
    </template>

    <template v-else-if="status === 'unsupported'">
      <p class="pc-text">این مرورگر اعلان را پشتیبانی نمی‌کند. اپ را با <b>Chrome</b> باز کن و روی گوشی نصب کن.</p>
    </template>

    <template v-else-if="status === 'server-off'">
      <p class="pc-text">ارسال اعلان از طرف کلینیک موقتاً خاموش است. پیام‌ها مثل قبل در بخش پیام‌ها و پیامک می‌رسند.</p>
    </template>

    <p v-else class="pc-text muted">در حال بررسی…</p>
  </section>

  <!-- ───────── iPhone guide ───────── -->
  <Teleport to="body">
    <div v-if="iosSheet" class="pc-modal" dir="rtl" data-testid="push-ios-sheet">
      <button type="button" class="scrim" aria-label="بستن" @click="iosSheet = false" />
      <section class="sheet" role="dialog" aria-modal="true" aria-labelledby="pc-ios-title">
        <span class="handle" aria-hidden="true" />
        <h2 id="pc-ios-title">اعلان در آیفون</h2>
        <p class="sheet-sub">این کار را یک بار در <b>Safari</b> انجام بده:</p>
        <ol class="ios-steps">
          <li>
            <span class="num">۱</span>
            <div>
              دکمهٔ
              <span class="share" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12" /><path d="M8 7l4-4 4 4" /><path d="M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5" /></svg></span>
              <b>Share</b> پایین صفحه را بزن.
            </div>
          </li>
          <li><span class="num">۲</span><div><b>Add to Home Screen</b> (افزودن به صفحهٔ اصلی) و بعد <b>Add</b> را بزن.</div></li>
          <li><span class="num">۳</span><div>اپ را از <b>آیکون Heidari Diet</b> روی صفحهٔ اصلی باز کن.</div></li>
          <li><span class="num">۴</span><div>در پروفایل، <b>روشن کردن اعلان‌ها</b> را بزن و <b>Allow</b> را انتخاب کن.</div></li>
        </ol>
        <button type="button" class="btn-green wide" @click="iosSheet = false">متوجه شدم</button>
      </section>
    </div>
  </Teleport>
</template>

<style scoped>
/* home card */
.pc-home {
  position: relative;
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 14px;
  border-radius: 22px;
  color: #fff;
  background: radial-gradient(120% 140% at 0% 0%, #1b6e52 0%, #0f4a37 55%, #0b3a2b 100%);
  box-shadow: 0 18px 34px -20px rgb(15 74 55 / 0.85);
  overflow: hidden;
}
.pc-home::after {
  content: '';
  position: absolute;
  inset: auto -30px -50px auto;
  width: 140px;
  height: 140px;
  border-radius: 50%;
  background: radial-gradient(circle, rgb(201 162 90 / 0.28), transparent 70%);
  pointer-events: none;
}
.pc-home.done { background: radial-gradient(120% 140% at 0% 0%, #2a8a63 0%, #1b6e52 60%, #0f4a37 100%); }
.bell {
  position: relative;
  flex: 0 0 auto;
  width: 46px;
  height: 46px;
  border-radius: 14px;
  display: grid;
  place-items: center;
  color: #2a1f0c;
  background: linear-gradient(180deg, #f3dfaa, #c9a25a);
  box-shadow: 0 8px 18px -10px rgb(0 0 0 / 0.6);
}
.pc-home:not(.done) .bell svg { animation: ring 2.6s ease-in-out infinite; transform-origin: 50% 10%; }
.bell .dot {
  position: absolute;
  top: 8px;
  right: 9px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #d9483b;
  box-shadow: 0 0 0 2px #e8cf93;
}
@keyframes ring {
  0%, 70%, 100% { transform: rotate(0); }
  74% { transform: rotate(14deg); }
  80% { transform: rotate(-12deg); }
  86% { transform: rotate(8deg); }
  92% { transform: rotate(-5deg); }
}
.pc-body { position: relative; z-index: 1; flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; }
.pc-body h2 { margin: 0; font-size: 15px; font-weight: 900; }
.pc-body p { margin: 0; font-size: 12px; line-height: 1.75; font-weight: 600; color: rgb(255 255 255 / 0.8); }
.pc-acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 4px; }
.btn-gold {
  min-height: 38px; padding: 0 14px; border: 0; border-radius: 12px; cursor: pointer;
  font: 800 12.5px/1 Vazirmatn, sans-serif; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a);
}
.btn-ghost {
  min-height: 38px; padding: 0 12px; border-radius: 12px; cursor: pointer;
  font: 700 12px/1 Vazirmatn, sans-serif; color: #fff; background: transparent; border: 1px solid rgb(255 255 255 / 0.28);
}
button:disabled { opacity: 0.65; cursor: wait; }
.pc-fade-enter-active, .pc-fade-leave-active { transition: opacity 0.3s ease, transform 0.3s ease; }
.pc-fade-enter-from, .pc-fade-leave-to { opacity: 0; transform: translateY(-6px); }

/* profile card */
.pc-card {
  display: flex; flex-direction: column; gap: 12px; padding: 16px; border-radius: 22px;
  background: #fff; border: 1px solid rgb(13 42 33 / 0.06); box-shadow: 0 14px 30px -24px rgb(13 42 33 / 0.5);
}
.pc-hdr { display: flex; align-items: center; gap: 10px; }
.tile { width: 40px; height: 40px; border-radius: 12px; display: grid; place-items: center; color: #0f4a37; background: #e6f0ea; flex: 0 0 auto; }
.pc-ttl { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.pc-ttl h2 { margin: 0; font-size: 15px; font-weight: 900; }
.pc-ttl small { font-size: 11.5px; color: #6b7c74; font-weight: 600; }
.pill { font-size: 11px; font-weight: 800; padding: 5px 10px; border-radius: 999px; }
.pill.on { color: #0f4a37; background: #d9ecdf; }
.pill.off { color: #a4321f; background: #f7e2dc; }
.pill.idle { color: #6b7c74; background: #efece5; }

.lock {
  border-radius: 18px; padding: 12px 12px 14px;
  background: linear-gradient(160deg, #22313c 0%, #10181f 100%);
  display: flex; flex-direction: column; align-items: center; gap: 10px;
}
.lock-time { color: rgb(255 255 255 / 0.92); font: 300 30px/1 Vazirmatn, sans-serif; letter-spacing: 1px; }
.notif {
  width: 100%; display: flex; gap: 10px; align-items: flex-start; padding: 10px 11px; border-radius: 16px;
  background: rgb(255 255 255 / 0.16); backdrop-filter: blur(8px); color: #fff;
  animation: drop 0.6s cubic-bezier(.2, .9, .3, 1.2) both 0.2s;
}
.notif img { border-radius: 9px; flex: 0 0 auto; background: #fff; }
.n-txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; font-size: 12px; }
.n-top { display: flex; justify-content: space-between; font-size: 10.5px; color: rgb(255 255 255 / 0.7); }
.n-top b { font-weight: 700; letter-spacing: 0.3px; }
.n-txt strong { font-size: 12.5px; font-weight: 800; }
.n-txt > span { color: rgb(255 255 255 / 0.85); font-weight: 500; }
@keyframes drop { from { opacity: 0; transform: translateY(-14px) scale(0.96); } to { opacity: 1; transform: none; } }

.pc-text { margin: 0; font-size: 12.5px; line-height: 1.85; font-weight: 600; color: #3d5249; }
.pc-text.muted { color: #8a968f; }
.prefs { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; }
.prefs li { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 2px; border-bottom: 1px solid #f0ede6; }
.prefs li:last-child { border-bottom: 0; }
.prefs b { display: block; font-size: 13px; font-weight: 800; }
.prefs small { display: block; font-size: 11px; color: #7a8a82; font-weight: 600; margin-top: 2px; }
.switch {
  position: relative; flex: 0 0 auto; width: 46px; height: 28px; border-radius: 999px; border: 0; cursor: pointer;
  background: #d8d4cb; transition: background 0.2s;
}
.switch i { position: absolute; top: 3px; right: 3px; width: 22px; height: 22px; border-radius: 50%; background: #fff; box-shadow: 0 2px 6px rgb(0 0 0 / 0.2); transition: transform 0.22s cubic-bezier(.3, .8, .3, 1.2); }
.switch.on { background: #1b6e52; }
.switch.on i { transform: translateX(-18px); }
.pc-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; justify-content: space-between; }
.btn-green {
  min-height: 42px; padding: 0 16px; border: 0; border-radius: 13px; cursor: pointer;
  font: 800 13px/1 Vazirmatn, sans-serif; color: #fff; background: linear-gradient(180deg, #1b6e52, #0f4a37);
  box-shadow: 0 10px 20px -14px rgb(15 74 55 / 0.9);
}
.btn-green.wide, .btn-ghost-dark.wide { width: 100%; }
.btn-ghost-dark { min-height: 42px; border-radius: 13px; cursor: pointer; font: 800 13px/1 Vazirmatn, sans-serif; color: #0f4a37; background: #fff; border: 1.5px solid #cfe0d6; }
.btn-link { border: 0; background: none; cursor: pointer; font: 700 12px/1 Vazirmatn, sans-serif; color: #a4321f; padding: 8px 2px; }
.tip { border-radius: 14px; background: #f6f3ec; padding: 2px 12px; }
.tip-q { width: 100%; display: flex; justify-content: space-between; align-items: center; border: 0; background: none; cursor: pointer; padding: 10px 0; font: 800 12px/1 Vazirmatn, sans-serif; color: #5a4a26; }
.tip.open .tip-q svg { transform: rotate(180deg); }
.tip ol, .steps { margin: 0 0 10px; padding-inline-start: 18px; display: flex; flex-direction: column; gap: 6px; font-size: 12px; line-height: 1.8; color: #3d5249; font-weight: 600; }

/* iPhone sheet */
.pc-modal { position: fixed; inset: 0; z-index: 80; display: flex; align-items: flex-end; justify-content: center; font-family: Vazirmatn, Tahoma, sans-serif; }
.scrim { position: absolute; inset: 0; border: 0; padding: 0; background: rgb(13 42 33 / 0.42); backdrop-filter: blur(3px); cursor: pointer; }
.sheet {
  position: relative; z-index: 2; width: 100%; max-width: 420px; border-radius: 28px 28px 0 0;
  padding: 10px 18px calc(22px + env(safe-area-inset-bottom, 0px)); background: #fbfaf7; color: #0d2a21;
  display: flex; flex-direction: column; gap: 12px; animation: up 0.32s cubic-bezier(.2, .9, .3, 1) both;
}
@keyframes up { from { transform: translateY(40px); opacity: 0; } to { transform: none; opacity: 1; } }
.handle { align-self: center; width: 42px; height: 5px; border-radius: 99px; background: #d8d4cb; }
.sheet h2 { margin: 0; font-size: 17px; font-weight: 900; }
.sheet-sub { margin: -6px 0 0; font-size: 12.5px; color: #5e6f67; font-weight: 600; }
.ios-steps { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.ios-steps li { display: flex; gap: 10px; align-items: flex-start; font-size: 13px; line-height: 1.8; font-weight: 600; }
.num { flex: 0 0 auto; width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; font-weight: 900; font-size: 12px; color: #2a1f0c; background: linear-gradient(180deg, #f3dfaa, #c9a25a); }
.share { display: inline-grid; place-items: center; width: 24px; height: 24px; border-radius: 7px; background: #e7eef9; color: #1d5fd6; vertical-align: middle; }
.test-result { flex-basis: 100%; order: 3; margin: 0; padding: 10px 12px; border-radius: 12px; font-size: 12.5px; line-height: 1.9; font-weight: 700; }
.test-result.ok { background: rgb(27 110 82 / 0.1); color: #14553f; }
.test-result.bad { background: rgb(200 65 47 / 0.08); color: #8f2f1f; }
.install-tip { display: flex; gap: 12px; align-items: flex-start; padding: 12px; margin-bottom: 12px; border-radius: 16px; background: linear-gradient(160deg, #fffaf0, #fbefd6); border: 1.5px solid #ecd09a; }
.install-tip img { border-radius: 11px; flex: 0 0 auto; }
.it-body { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.it-body > b { font-size: 13.5px; font-weight: 900; color: #0d2a21; }
.it-body > span { font-size: 12px; line-height: 1.9; font-weight: 600; color: #5d6a63; }
.it-body .btn-green { align-self: flex-start; }
.it-steps { margin: 4px 0 0; padding-inline-start: 18px; display: flex; flex-direction: column; gap: 5px; font-size: 12px; line-height: 1.9; font-weight: 600; color: #33443c; }
.it-steps .miui { color: #8a5a12; }
</style>
