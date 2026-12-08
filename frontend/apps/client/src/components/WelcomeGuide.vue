<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useClientAuthStore } from '../stores/auth'
import { usePush } from '../utils/push'
import { isStandaloneDisplay } from '../utils/navigation'
import { promptNativeInstall, usePwaInstallOffer } from '../utils/pwaInstall'
import { markGuideShown, shouldAutoShowGuide, useWelcomeGuide } from '../utils/welcomeGuide'

/**
 * Step-by-step, phone-specific guide shown on first login:
 *   Android: install (one tap or ⋮ menu) → turn notifications on → keep them alive (Xiaomi/Samsung battery settings)
 *   iPhone in Safari: open in Safari → Share → «Add to Home Screen» → open from the icon (notifications only work there)
 *   iPhone installed / desktop: turn notifications on
 */
const auth = useClientAuthStore()
const { state, status, platform, enablePush, refreshPush, sendTestPush } = usePush()
const { canNativeInstall } = usePwaInstallOffer()
const { open, hide } = useWelcomeGuide()

const ua = typeof navigator !== 'undefined' ? navigator.userAgent : ''
const standalone = isStandaloneDisplay()
const isAndroid = platform === 'android'
const isIos = platform === 'ios'
const iosNotSafari = isIos && /CriOS|FxiOS|EdgiOS|OPiOS|GSA\//.test(ua)
const firstName = computed(() => auth.client?.first_name || String(auth.client?.full_name || '').split(' ')[0] || '')

type StepKey = 'intro' | 'safari' | 'install' | 'ios-add' | 'ios-open' | 'notify' | 'keep'
const steps = computed<StepKey[]>(() => {
  const list: StepKey[] = ['intro']
  if (isIos && !standalone) {
    if (iosNotSafari) list.push('safari')
    list.push('ios-add', 'ios-open')
    return list
  }
  if (isAndroid && !standalone) list.push('install')
  list.push('notify')
  if (isAndroid) list.push('keep')
  return list
})
const idx = ref(0)
const step = computed(() => steps.value[Math.min(idx.value, steps.value.length - 1)])
const isLast = computed(() => idx.value >= steps.value.length - 1)

onMounted(async () => {
  // don't keep a new user waiting on the service worker: decide after ≤2.5 s
  await Promise.race([refreshPush().catch(() => undefined), new Promise((r) => setTimeout(r, 2500))])
  if (shouldAutoShowGuide(status.value === 'on', standalone)) open.value = true
})
watch(open, (v) => {
  if (v) idx.value = 0
})

function close() {
  markGuideShown(status.value === 'on' && (standalone || platform === 'desktop'))
  hide()
}
function next() {
  if (isLast.value) return close()
  idx.value++
}
function back() {
  if (idx.value > 0) idx.value--
}

// ---- install ----
const installState = ref<'' | 'accepted' | 'manual'>('')
async function installNow() {
  const r = await promptNativeInstall()
  if (r === 'accepted') {
    installState.value = 'accepted'
    return
  }
  installState.value = 'manual'
}

// ---- notifications ----
const enabling = ref(false)
const testMsg = ref<{ ok: boolean; message: string } | null>(null)
const testing = ref(false)
async function turnOn() {
  enabling.value = true
  testMsg.value = null
  try {
    await enablePush()
  } finally {
    enabling.value = false
  }
}
async function test() {
  testing.value = true
  testMsg.value = null
  testMsg.value = await sendTestPush()
  testing.value = false
}
</script>

<template>
  <Transition name="wg">
    <div v-if="open" class="wg-bg" dir="rtl" @click.self="close">
      <section class="wg" role="dialog" aria-modal="true" aria-labelledby="wg-title" data-testid="welcome-guide">
        <header class="wg-top">
          <div class="dots" aria-hidden="true">
            <i v-for="(s, i) in steps" :key="s" :class="{ on: i === idx, done: i < idx }" />
          </div>
          <button type="button" class="wg-x" aria-label="بستن راهنما" @click="close">×</button>
        </header>

        <!-- ===== art ===== -->
        <div class="art" aria-hidden="true">
          <!-- intro: lock screen with clinic notifications -->
          <svg v-if="step === 'intro'" viewBox="0 0 300 200">
            <rect x="80" y="8" width="140" height="230" rx="24" class="phone" />
            <rect x="88" y="16" width="124" height="214" rx="18" class="screen-dk" />
            <text x="150" y="58" text-anchor="middle" class="clock">۰۹:۴۱</text>
            <text x="150" y="74" text-anchor="middle" class="date">سه‌شنبه ۱۸ آذر</text>
            <g class="notif n1"><rect x="62" y="92" width="176" height="44" rx="13" /><image href="/icons/pwa-192.png?v=7" x="70" y="100" width="28" height="28" /><text x="228" y="110" text-anchor="end" class="nt">Heidari Diet</text><text x="228" y="126" text-anchor="end" class="nb">آب یادت نره 💧 هنوز ۳ لیوان مانده</text></g>
            <g class="notif n2"><rect x="62" y="142" width="176" height="44" rx="13" /><image href="/icons/pwa-192.png?v=7" x="70" y="150" width="28" height="28" /><text x="228" y="160" text-anchor="end" class="nt">جلسهٔ فردا 📅</text><text x="228" y="176" text-anchor="end" class="nb">کرایولیپولیز · ساعت ۱۷:۰۰</text></g>
          </svg>

          <!-- android install: Chrome ⋮ menu -->
          <svg v-else-if="step === 'install'" viewBox="0 0 300 200">
            <rect x="60" y="8" width="180" height="230" rx="24" class="phone" />
            <rect x="68" y="16" width="164" height="214" rx="18" class="screen-lt" />
            <rect x="68" y="16" width="164" height="30" rx="0" class="bar" />
            <rect x="76" y="23" width="118" height="16" rx="8" class="url" /><text x="88" y="35" class="urlt">maliheidari.ir</text>
            <circle cx="216" cy="31" r="13" class="pulse" /><g class="kebab"><circle cx="216" cy="25" r="2" /><circle cx="216" cy="31" r="2" /><circle cx="216" cy="37" r="2" /></g>
            <g class="menu"><rect x="112" y="50" width="114" height="112" rx="10" />
              <text x="216" y="70" text-anchor="end" class="mi">برگهٔ جدید</text>
              <text x="216" y="92" text-anchor="end" class="mi">نشانک‌ها</text>
              <rect x="116" y="102" width="106" height="24" rx="7" class="hl" /><text x="216" y="118" text-anchor="end" class="mi on">⊕ نصب برنامه</text>
              <text x="216" y="146" text-anchor="end" class="mi">تنظیمات</text>
            </g>
          </svg>

          <!-- iPhone: open in Safari -->
          <svg v-else-if="step === 'safari'" viewBox="0 0 300 200">
            <circle cx="150" cy="100" r="62" class="safari-ring" />
            <circle cx="150" cy="100" r="54" class="safari" />
            <path d="M150 58l8 42-8 42-8-42z" class="needle-r" transform="rotate(45 150 100)" />
            <path d="M150 58l8 42h-16z" class="needle-w" transform="rotate(45 150 100)" />
          </svg>

          <!-- iPhone: Share → Add to Home Screen -->
          <svg v-else-if="step === 'ios-add'" viewBox="0 0 300 200">
            <rect x="60" y="8" width="180" height="230" rx="26" class="phone" />
            <rect x="68" y="16" width="164" height="214" rx="20" class="screen-lt" />
            <g class="sheet"><rect x="74" y="54" width="152" height="86" rx="12" />
              <text x="216" y="76" text-anchor="end" class="mi">کپی</text>
              <rect x="80" y="86" width="140" height="26" rx="8" class="hl" /><text x="214" y="104" text-anchor="end" class="mi on">Add to Home Screen ⊞</text>
              <text x="216" y="130" text-anchor="end" class="mi">افزودن به نشانک‌ها</text>
            </g>
            <rect x="68" y="160" width="164" height="34" class="bar" />
            <circle cx="150" cy="177" r="14" class="pulse" />
            <g class="share" transform="translate(150 177)"><path d="M-6 -2v9h12v-9" /><path d="M0 -10v11M-4 -6l4-4 4 4" /></g>
          </svg>

          <!-- home screen icon -->
          <svg v-else-if="step === 'ios-open'" viewBox="0 0 300 200">
            <rect x="60" y="8" width="180" height="230" rx="26" class="phone" />
            <rect x="68" y="16" width="164" height="214" rx="20" class="screen-home" />
            <g class="apps"><rect v-for="i in 8" :key="i" :x="84 + ((i - 1) % 4) * 36" :y="34 + Math.floor((i - 1) / 4) * 46" width="26" height="26" rx="7" /></g>
            <circle cx="113" cy="138" r="22" class="pulse" />
            <image href="/icons/pwa-192.png?v=7" x="98" y="123" width="30" height="30" class="appicon" />
            <text x="113" y="168" text-anchor="middle" class="iconlbl">Heidari Diet</text>
          </svg>

          <!-- notifications -->
          <svg v-else-if="step === 'notify'" viewBox="0 0 300 200">
            <g class="bell" transform="translate(150 86)">
              <circle r="52" class="bell-bg" />
              <path d="M-22 14c4-6 5-12 5-22a17 17 0 0 1 34 0c0 10 1 16 5 22z" class="bell-b" />
              <path d="M-6 20a6 6 0 0 0 12 0" class="bell-c" />
              <circle cx="20" cy="-22" r="9" class="bell-dot" />
            </g>
            <g class="perm"><rect x="66" y="150" width="168" height="40" rx="12" /><text x="226" y="166" text-anchor="end" class="nb dk">maliheidari.ir می‌خواهد اعلان بفرستد</text><rect x="74" y="171" width="52" height="14" rx="7" class="allow" /><text x="100" y="181" text-anchor="middle" class="allowt">اجازه</text></g>
          </svg>

          <!-- keep alive: battery -->
          <svg v-else viewBox="0 0 300 200">
            <g transform="translate(150 100)">
              <rect x="-40" y="-62" width="80" height="124" rx="16" class="batt" />
              <rect x="-14" y="-72" width="28" height="12" rx="4" class="batt-cap" />
              <rect x="-30" y="-20" width="60" height="72" rx="8" class="batt-fill" />
              <path d="M6 -50l-18 34h12l-6 28 20-36h-12z" class="bolt" />
            </g>
          </svg>
        </div>

        <!-- ===== text ===== -->
        <div class="wg-body">
          <template v-if="step === 'intro'">
            <h2 id="wg-title">{{ firstName ? `${firstName} عزیز، خوش آمدی 🌿` : 'خوش آمدی 🌿' }}</h2>
            <p>مهم‌ترین بخش این اپ <b>اعلان‌ها</b> هستند: یادآوری آب، ثبت غذا، پیاده‌روی، جلسهٔ بعدی و پیام‌های کلینیک، حتی وقتی گوشی قفل است.</p>
            <p class="muted">در {{ ['', 'یک', 'دو', 'سه', 'چهار'][steps.length - 1] || 'چند' }} قدم کوتاه آماده‌اش می‌کنیم؛ کمتر از یک دقیقه.</p>
          </template>

          <template v-else-if="step === 'safari'">
            <h2 id="wg-title">اپ را در Safari باز کن</h2>
            <p>در آیفون فقط <b>Safari</b> می‌تواند اپ را نصب کند و اعلان بدهد. آدرس زیر را در Safari باز کن:</p>
            <p class="addr" dir="ltr">maliheidari.ir</p>
          </template>

          <template v-else-if="step === 'install'">
            <h2 id="wg-title">اپ را روی گوشی نصب کن</h2>
            <p>با نصب، اپ با آیکون خودش باز می‌شود و اعلان‌ها با اسم و آیکون کلینیک می‌آیند (نه به اسم Chrome).</p>
            <button v-if="canNativeInstall && installState !== 'accepted'" type="button" class="cta" data-testid="wg-install" @click="installNow">نصب با یک لمس</button>
            <p v-if="installState === 'accepted'" class="ok">نصب شد ✅ بعد از این راهنما، اپ را از آیکون <b>Heidari Diet</b> باز کن.</p>
            <ol v-if="!canNativeInstall || installState === 'manual'" class="howto">
              <li>منوی <span class="kb" aria-label="سه‌نقطه"><i /><i /><i /></span> (سه‌نقطه) بالای Chrome را بزن.</li>
              <li><b>«نصب برنامه»</b> یا <b>«افزودن به صفحهٔ اصلی»</b> را بزن و <b>نصب</b> را تأیید کن.</li>
              <li>آیکون <b>Heidari Diet</b> روی صفحهٔ گوشی می‌آید.</li>
            </ol>
            <p class="note">📱 شیائومی، پوکو و ردمی: اگر آیکون نیامد، تنظیمات ← برنامه‌ها ← Chrome ← مجوزهای دیگر ← <b>«میان‌برهای صفحهٔ اصلی»</b> را مجاز کن.</p>
          </template>

          <template v-else-if="step === 'ios-add'">
            <h2 id="wg-title">به صفحهٔ اصلی اضافه کن</h2>
            <ol class="howto">
              <li>دکمهٔ <b>اشتراک‌گذاری</b> <span class="ico">⬆︎</span> پایین Safari را بزن.</li>
              <li>کمی پایین برو و <b>«Add to Home Screen»</b> (افزودن به صفحهٔ اصلی) را بزن.</li>
              <li>بالا سمت راست <b>Add</b> را بزن.</li>
            </ol>
          </template>

          <template v-else-if="step === 'ios-open'">
            <h2 id="wg-title">از آیکون باز کن و اعلان را روشن کن</h2>
            <p>حالا Safari را ببند و اپ را از آیکون <b>Heidari Diet</b> روی صفحهٔ گوشی باز کن. همان‌جا یک بار دیگر وارد شو؛ این راهنما دوباره می‌آید و با یک دکمه اعلان‌ها را روشن می‌کنی.</p>
            <p class="note">ℹ️ اعلان در آیفون از iOS نسخهٔ ۱۶٫۴ به بعد و فقط در اپ نصب‌شده کار می‌کند.</p>
          </template>

          <template v-else-if="step === 'notify'">
            <h2 id="wg-title">اعلان‌ها را روشن کن</h2>
            <template v-if="status === 'on'">
              <p class="ok">اعلان‌ها روی این گوشی روشن است ✅</p>
              <button type="button" class="cta ghost" :disabled="testing" data-testid="wg-test" @click="test">{{ testing ? 'در حال بررسی رسیدن…' : 'ارسال اعلان آزمایشی' }}</button>
              <p v-if="testMsg" :class="testMsg.ok ? 'ok' : 'warn'">{{ testMsg.message }}</p>
            </template>
            <template v-else-if="status === 'denied'">
              <p class="warn">اعلان‌ها برای این سایت مسدود شده است. برای باز کردنش:</p>
              <ol v-if="isIos" class="howto"><li>تنظیمات آیفون ← <b>Notifications</b> ← <b>Heidari Diet</b></li><li><b>Allow Notifications</b> را روشن کن و به اپ برگرد.</li></ol>
              <ol v-else class="howto"><li>در Chrome روی 🔒 کنار آدرس بزن (یا سه‌نقطه ← تنظیمات ← تنظیمات سایت ← اعلان‌ها).</li><li><b>maliheidari.ir</b> را روی <b>مجاز</b> بگذار و صفحه را دوباره باز کن.</li></ol>
            </template>
            <template v-else-if="status === 'unsupported' || status === 'server-off' || status === 'ios-old'">
              <p class="warn">{{ status === 'server-off' ? 'ارسال اعلان از طرف کلینیک موقتاً خاموش است.' : status === 'ios-old' ? 'برای اعلان، iOS را به نسخهٔ ۱۶٫۴ یا بالاتر به‌روز کن.' : 'این مرورگر اعلان را پشتیبانی نمی‌کند؛ با Chrome (اندروید) یا Safari (آیفون) باز کن.' }}</p>
            </template>
            <template v-else>
              <p>دکمهٔ زیر را بزن و در پنجره‌ای که باز می‌شود <b>«اجازه»</b> (Allow) را انتخاب کن.</p>
              <button type="button" class="cta" :disabled="enabling || state.busy" data-testid="wg-enable" @click="turnOn">{{ enabling ? 'لحظه‌ای صبر کن…' : '🔔 روشن کردن اعلان‌ها' }}</button>
            </template>
          </template>

          <template v-else>
            <h2 id="wg-title">مطمئن شو اعلان‌ها قطع نمی‌شوند</h2>
            <p>بعضی گوشی‌ها برای صرفه‌جویی باتری، اعلان‌ها را نگه می‌دارند. یک بار این‌ها را تنظیم کن:</p>
            <ul class="tips">
              <li><b>شیائومی / پوکو / ردمی:</b> تنظیمات ← برنامه‌ها ← Chrome ← <b>Autostart</b> روشن، و <b>Battery saver</b> ← <b>No restrictions</b>.</li>
              <li><b>سامسونگ:</b> تنظیمات ← برنامه‌ها ← Chrome ← باتری ← <b>Unrestricted</b>.</li>
              <li>اگر با یک اینترنت اعلان نرسید، با وای‌فای یا اینترنت دیگر امتحان کن؛ پیام‌ها همیشه در بخش پیام‌های اپ هم هستند.</li>
            </ul>
          </template>
        </div>

        <footer class="wg-foot">
          <button v-if="idx > 0" type="button" class="nav back" @click="back">قبلی</button>
          <button type="button" class="nav next" data-testid="wg-next" @click="next">
            {{ isLast ? 'تمام 🎉' : step === 'intro' ? 'شروع کنیم' : 'بعدی' }}
          </button>
        </footer>
        <button v-if="!isLast" type="button" class="later" @click="close">بعداً</button>
      </section>
    </div>
  </Transition>
</template>

<style scoped>
.wg-bg { position: fixed; inset: 0; z-index: 90; display: flex; align-items: flex-end; justify-content: center; background: rgb(6 26 19 / 0.55); backdrop-filter: blur(4px); }
.wg { position: relative; width: 100%; max-width: 420px; max-height: 94dvh; overflow-y: auto; box-sizing: border-box; display: flex; flex-direction: column; border-radius: 30px 30px 0 0; background: #fbfaf7; font-family: Vazirmatn, Tahoma, sans-serif; color: #0d2a21; padding-bottom: calc(12px + env(safe-area-inset-bottom)); }
.wg-top { position: absolute; top: 0; inset-inline: 0; z-index: 2; display: flex; align-items: center; justify-content: space-between; padding: 14px 16px; }
.dots { display: flex; gap: 6px; }
.dots i { width: 7px; height: 7px; border-radius: 4px; background: rgb(255 255 255 / 0.35); transition: width 0.25s, background 0.25s; }
.dots i.done { background: rgb(243 215 154 / 0.8); }
.dots i.on { width: 22px; background: #f3d79a; }
.wg-x { width: 34px; height: 34px; border-radius: 50%; border: 0; background: rgb(255 255 255 / 0.14); color: #fff; font-size: 20px; line-height: 1; cursor: pointer; }

.art { height: 230px; overflow: hidden; display: grid; place-items: center; background: radial-gradient(120% 100% at 80% 0%, #23805e 0%, #0f4a37 50%, #082a20 100%); border-radius: 30px 30px 0 0; padding-top: 26px; box-sizing: border-box; }
.art svg { width: 100%; max-width: 330px; height: 200px; direction: ltr; }
.phone { fill: #062018; stroke: rgb(255 255 255 / 0.18); stroke-width: 1.5; }
.screen-dk { fill: #12533f; }
.screen-lt { fill: #f6f4ef; }
.screen-home { fill: #1d6b52; }
.clock { font: 800 26px Vazirmatn, sans-serif; fill: #fff; }
.date { font: 600 9px Vazirmatn, sans-serif; fill: rgb(255 255 255 / 0.75); }
.notif rect { fill: rgb(255 255 255 / 0.94); }
.notif image { clip-path: inset(0 round 7px); }
.nt { font: 800 9px Vazirmatn, sans-serif; fill: #0d2a21; }
.nb { font: 600 8.5px Vazirmatn, sans-serif; fill: #3f5049; }
.nb.dk { fill: #0d2a21; }
.n1 { animation: drop 0.6s ease both 0.2s; }
.n2 { animation: drop 0.6s ease both 0.6s; }
@keyframes drop { from { transform: translateY(-14px); opacity: 0; } to { transform: none; opacity: 1; } }
.bar { fill: #e9e6df; }
.url { fill: #fff; }
.urlt { font: 600 8px sans-serif; fill: #5d6a63; }
.pulse { fill: rgb(243 215 154 / 0.35); stroke: #f3d79a; stroke-width: 2; transform-box: fill-box; transform-origin: center; animation: pulse 1.6s ease-in-out infinite; }
@keyframes pulse { 50% { transform: scale(1.18); opacity: 0.6; } }
.kebab circle { fill: #33443c; }
.menu rect:first-child, .sheet rect:first-child { fill: #fff; filter: drop-shadow(0 6px 10px rgb(0 0 0 / 0.25)); }
.mi { font: 600 9.5px Vazirmatn, sans-serif; fill: #33443c; }
.mi.on { font-weight: 900; fill: #0f4a37; }
.hl { fill: #e2f3ea; stroke: #1b6e52; stroke-width: 1.2; }
.share path { fill: none; stroke: #0f4a37; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.apps rect { fill: rgb(255 255 255 / 0.22); }
.appicon { clip-path: inset(0 round 8px); }
.iconlbl { font: 700 8px sans-serif; fill: #fff; }
.safari-ring { fill: none; stroke: rgb(255 255 255 / 0.2); stroke-width: 2; }
.safari { fill: #eaf4ff; }
.needle-r { fill: #e0423a; }
.needle-w { fill: #fff; stroke: #c9d4df; }
.bell-bg { fill: rgb(255 255 255 / 0.1); }
.bell-b { fill: #f3d79a; transform-origin: 0 -26px; animation: ring 2s ease-in-out infinite; }
.bell-c { fill: none; stroke: #f3d79a; stroke-width: 3; stroke-linecap: round; }
.bell-dot { fill: #e0583a; stroke: #0f4a37; stroke-width: 3; }
@keyframes ring { 0%, 60%, 100% { transform: rotate(0); } 10% { transform: rotate(14deg); } 20% { transform: rotate(-12deg); } 30% { transform: rotate(8deg); } 40% { transform: rotate(-5deg); } }
.perm rect:first-child { fill: #fff; }
.allow { fill: #1b6e52; }
.allowt { font: 800 8px Vazirmatn, sans-serif; fill: #fff; }
.batt { fill: none; stroke: rgb(255 255 255 / 0.85); stroke-width: 4; }
.batt-cap { fill: rgb(255 255 255 / 0.85); }
.batt-fill { fill: #3fb58b; }
.bolt { fill: #f3d79a; }

.wg-body { display: flex; flex-direction: column; gap: 10px; padding: 18px 20px 6px; min-height: 190px; }
.wg-body h2 { margin: 0; font-size: 19px; font-weight: 900; line-height: 1.6; }
.wg-body p { margin: 0; font-size: 13.5px; line-height: 2; font-weight: 600; color: #33443c; }
.wg-body p.muted { color: #6a776f; font-size: 12.5px; }
.wg-body .ok { color: #14553f; font-weight: 800; padding: 10px 12px; border-radius: 12px; background: rgb(27 110 82 / 0.1); }
.wg-body .warn { color: #8f2f1f; font-weight: 700; padding: 10px 12px; border-radius: 12px; background: rgb(200 65 47 / 0.08); }
.note { font-size: 12px !important; padding: 9px 12px; border-radius: 12px; background: #fff7e6; color: #6b4a10 !important; }
.addr { font: 800 18px sans-serif !important; text-align: center; padding: 10px; border-radius: 12px; background: #fff; border: 1.5px dashed #c9a25a; color: #0f4a37 !important; }
.howto, .tips { margin: 0; padding-inline-start: 20px; display: flex; flex-direction: column; gap: 6px; font-size: 13px; line-height: 1.95; font-weight: 600; color: #33443c; }
.howto li::marker { font-weight: 900; color: #1b6e52; }
.tips li::marker { color: #c9a25a; }
.kb { display: inline-flex; flex-direction: column; justify-content: center; gap: 2px; width: 18px; height: 20px; border-radius: 6px; background: #e9e6df; vertical-align: middle; align-items: center; }
.kb i { width: 3.5px; height: 3.5px; border-radius: 50%; background: #0d2a21; }
.ico { display: inline-grid; place-items: center; width: 20px; height: 20px; border-radius: 6px; background: #e7f0ff; color: #2563eb; font-size: 12px; }
.cta { min-height: 52px; border: 0; border-radius: 16px; font: 900 15px Vazirmatn, sans-serif; cursor: pointer; color: #2b1d05; background: linear-gradient(180deg, #f6dea8, #d4ad62); box-shadow: 0 14px 24px -14px rgb(201 162 90 / 0.95); }
.cta.ghost { background: #fff; color: #0f4a37; border: 1.5px solid rgb(15 74 55 / 0.25); box-shadow: none; }
.cta:disabled { opacity: 0.6; }

.wg-foot { display: flex; gap: 8px; padding: 12px 20px 4px; }
.nav { flex: 1; min-height: 50px; border-radius: 15px; font: 900 14.5px Vazirmatn, sans-serif; cursor: pointer; }
.nav.next { flex: 2; border: 0; color: #fff; background: linear-gradient(180deg, #1b6e52, #0f4a37); box-shadow: 0 12px 22px -12px rgb(15 74 55 / 0.9); }
.nav.back { border: 1.5px solid rgb(13 42 33 / 0.12); background: #fff; color: #33443c; }
.later { align-self: center; margin-top: 4px; border: 0; background: none; font: 700 12.5px Vazirmatn, sans-serif; color: #6a776f; cursor: pointer; padding: 6px 12px; }

.wg-enter-active, .wg-leave-active { transition: opacity 0.25s; }
.wg-enter-active .wg, .wg-leave-active .wg { transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1); }
.wg-enter-from, .wg-leave-to { opacity: 0; }
.wg-enter-from .wg, .wg-leave-to .wg { transform: translateY(100%); }
@media (prefers-reduced-motion: reduce) {
  .n1, .n2, .pulse, .bell-b { animation: none; }
}
</style>
