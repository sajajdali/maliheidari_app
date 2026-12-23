<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { extractErrorMessage } from '@heidari/api'
import { toFaDigits } from '@heidari/ui'
import { panelApi } from '../api'
import { usePanelAuthStore } from '../stores/auth'
import { usePanelToastStore } from '../stores/toast'
import { LOGO_HD_SRC } from '../branding/logo'

const logoHd = LOGO_HD_SRC

const route = useRoute()
const router = useRouter()
const auth = usePanelAuthStore()
const toast = usePanelToastStore()

const activeClientsCount = ref<number | null>(null)
const unreadChatsCount = ref<number | null>(null)
const contactRequestsNew = ref<number | null>(null)
const navOpen = ref(false)
const isMobile = ref(false)

const ICONS = {
  dash: 'M4 13h7V4H4zM13 20h7v-9h-7zM13 4v5h7V4zM4 20h7v-5H4z',
  add: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M19 8v6M16 11h6',
  phone: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z',
  users: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M17 11a3 3 0 1 0 0-6M22 21a6 6 0 0 0-4-5.6',
  meal: 'M4 3v8a3 3 0 0 0 6 0V3M7 3v18M17 3c-2 2-3 5-3 8h4V3zM18 11v10',
  clock: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
  chat: 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z',
  auto: 'M13 3 4 14h7l-1 7 9-11h-7z',
  diet: 'M5 20c0-8.5 6-15 15-15 0 9-6.5 15-15 15zM5 20l8.5-8.5',
  pkg: 'M3 7l9-4 9 4-9 4zM3 7v10l9 4 9-4V7M12 11v10',
  book: 'M4 5h11a3 3 0 0 1 3 3v11H7a3 3 0 0 1-3-3zM8 9h6M8 13h6',
  gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',
}

const navItems = computed(() => {
  const all = [
    { to: '/dashboard', label: 'داشبورد', icon: ICONS.dash, badge: '', perm: null, match: (p: string) => p === '/dashboard' },
    {
      to: '/clients/new',
      label: 'مراجع جدید',
      icon: ICONS.add,
      badge: '',
      perm: 'clients.create',
      match: (p: string) => p === '/clients/new' || /^\/clients\/\d+\/(inbody|activate)$/.test(p),
    },
    {
      to: '/programs',
      label: 'مراجعان و برنامه‌ها',
      icon: ICONS.users,
      badge: activeClientsCount.value !== null ? toFaDigits(activeClientsCount.value) : '',
      perm: ['clients.view', 'clients.view.own'],
      match: (p: string) => p === '/programs' || /^\/clients\/\d+$/.test(p),
    },
    { to: '/logging', label: 'پایش ثبت وعده‌ها', icon: ICONS.meal, badge: '', perm: ['clients.view', 'clients.view.own'], match: (p: string) => p.startsWith('/logging') },
    { to: '/expired', label: 'تمام‌شده و تمدیدنشده', icon: ICONS.clock, badge: '', perm: ['clients.view', 'clients.view.own'], match: (p: string) => p.startsWith('/expired') },
    {
      to: '/chat',
      label: 'چت آنلاین',
      icon: ICONS.chat,
      badge: unreadChatsCount.value && unreadChatsCount.value > 0 ? toFaDigits(unreadChatsCount.value) : '',
      perm: ['chat.reply', 'chat.reply.own'],
      match: (p: string) => p.startsWith('/chat'),
    },
    {
      to: '/contact-requests',
      label: 'درخواست‌های تماس',
      icon: ICONS.phone,
      badge: contactRequestsNew.value && contactRequestsNew.value > 0 ? toFaDigits(contactRequestsNew.value) : '',
      perm: ['clients.view', 'clients.view.own'],
      match: (p: string) => p.startsWith('/contact-requests'),
    },
    { to: '/auto-rules', label: 'پیام‌های خودکار', icon: ICONS.auto, badge: '', perm: 'auto_rules.manage', match: (p: string) => p.startsWith('/auto-rules') },
    { to: '/diets', label: 'الگوهای رژیم', icon: ICONS.diet, badge: '', perm: ['diets.manage', 'programs.manage', 'programs.manage.own'], match: (p: string) => p.startsWith('/diets') },
    { to: '/packages', label: 'بسته‌ها', icon: ICONS.pkg, badge: '', perm: ['packages.manage', 'programs.manage', 'programs.manage.own'], match: (p: string) => p.startsWith('/packages') },
    { to: '/articles', label: 'مقاله‌ها و ویدئوها', icon: ICONS.book, badge: '', perm: 'articles.manage', match: (p: string) => p.startsWith('/articles') },
    { to: '/staff', label: 'کارشناسان و مدیران', icon: ICONS.users, badge: '', perm: 'staff.manage', match: (p: string) => p.startsWith('/staff') },
    {
      to: '/settings',
      label: 'تنظیمات',
      icon: ICONS.gear,
      badge: '',
      perm: ['settings.manage', 'usage.view'],
      match: (p: string) => p.startsWith('/settings') || p.startsWith('/usage'),
    },
  ]
  return all.filter((item) => !item.perm || auth.can(item.perm))
})

const roleSubtitle = computed(() => {
  if (auth.staff?.is_owner) return 'دسترسی کامل'
  const r = auth.staff?.roles?.[0]
  const map: Record<string, string> = {
    owner: 'دسترسی کامل',
    admin: 'مدیر سیستم',
    expert: 'کارشناس تغذیه',
    reception: 'پذیرش کلینیک',
    content: 'مدیر محتوا',
  }
  return (r && map[r]) || 'همکار کلینیک'
})

const pageTitle = computed(() => {
  const hit = navItems.value.find((item) => item.match(route.path))
  return hit?.label || 'پنل مدیریت'
})

function syncMobile() {
  isMobile.value = window.matchMedia('(max-width: 900px)').matches
  if (!isMobile.value) navOpen.value = false
}

function closeNav() {
  navOpen.value = false
}

function toggleNav() {
  navOpen.value = !navOpen.value
}

function onKeydown(e: KeyboardEvent) {
  if (e.key === 'Escape' && navOpen.value) closeNav()
}

async function loadCounts() {
  if (!auth.token) return
  try {
    const { data } = await panelApi.get('/dashboard')
    activeClientsCount.value = data.counts?.active_clients ?? data.kpis?.active_clients ?? null
    unreadChatsCount.value = data.counts?.unread_chats ?? data.kpis?.unread_chats ?? null
  } catch {
    // Non-dashboard roles skip badge counts silently
  }
  try {
    const { data } = await panelApi.get('/contact-requests', { params: { status: 'new' } })
    contactRequestsNew.value = data.counts?.new ?? (data.requests || []).length
  } catch {
    contactRequestsNew.value = null
  }
}

onMounted(() => {
  syncMobile()
  window.addEventListener('resize', syncMobile)
  window.addEventListener('keydown', onKeydown)
  loadCounts()
})

onUnmounted(() => {
  window.removeEventListener('resize', syncMobile)
  window.removeEventListener('keydown', onKeydown)
  document.body.style.overflow = ''
})

watch(navOpen, (open) => {
  document.body.style.overflow = open && isMobile.value ? 'hidden' : ''
})

watch(
  () => route.fullPath,
  () => {
    if (isMobile.value) closeNav()
  }
)

// Forced password change modal
const curPass = ref('')
const newPass = ref('')
const confirmPass = ref('')
const changingPass = ref(false)

async function submitPasswordChange() {
  changingPass.value = true
  try {
    const { data } = await panelApi.post('/auth/change-password', {
      current_password: curPass.value,
      new_password: newPass.value,
      new_password_confirmation: confirmPass.value,
    })
    auth.staff = data.staff
    curPass.value = ''
    newPass.value = ''
    confirmPass.value = ''
    toast.ok('رمز عبور با موفقیت تغییر یافت.')
  } catch (err) {
    toast.error(extractErrorMessage(err))
  } finally {
    changingPass.value = false
  }
}

async function logout() {
  await auth.logout()
  router.replace('/login')
}
import { APP_VERSION } from '../version'
</script>

<template>
  <div class="root" dir="rtl" :class="{ 'nav-open': navOpen }">
    <button
      v-if="navOpen"
      type="button"
      class="nav-scrim"
      aria-label="بستن منو"
      @click="closeNav"
    />

    <aside
      id="panel-side-nav"
      class="side"
      aria-label="منوی پنل"
      :aria-hidden="isMobile && !navOpen ? 'true' : undefined"
    >
      <div class="brand">
        <img :src="logoHd" alt="لوگوی Heidari Diet" />
        <div class="brand-txt">
          <b dir="ltr">Heidari Diet</b>
          <span>پنل مدیریت</span>
        </div>
        <button type="button" class="side-close" aria-label="بستن منو" @click="closeNav">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <path d="M18 6 6 18M6 6l12 12" />
          </svg>
        </button>
      </div>

      <span class="nav-lbl">منوی اصلی</span>

      <nav class="side-nav">
        <router-link
          v-for="item in navItems"
          :key="item.to"
          :to="item.to"
          class="nav-i"
          :class="{ on: item.match(route.path) }"
          :aria-current="item.match(route.path) ? 'page' : undefined"
          @click="closeNav"
        >
          <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path :d="item.icon" />
          </svg>
          <span>{{ item.label }}</span>
          <span v-if="item.badge" class="bd">{{ item.badge }}</span>
        </router-link>
      </nav>

      <div class="me">
        <img src="/assets/ec0b5230fa33aa3af0511a1ea5aabcb8.jpg" alt="" />
        <div class="me-txt">
          <b>{{ auth.staff?.name || 'مدیر کلینیک' }}</b>
          <span>{{ roleSubtitle }}</span>
        </div>
        <button type="button" class="out-btn" title="خروج از پنل" aria-label="خروج" @click="logout">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            <polyline points="16 17 21 12 16 7" />
            <line x1="21" y1="12" x2="9" y2="12" />
          </svg>
        </button>
      </div>
      <span class="ver" dir="ltr" data-testid="panel-version">v{{ APP_VERSION }}</span>
    </aside>

    <div class="stage">
      <header class="topbar" aria-label="نوار موبایل">
        <button
          type="button"
          class="burger"
          :aria-expanded="navOpen ? 'true' : 'false'"
          aria-controls="panel-side-nav"
          aria-label="باز کردن منو"
          @click="toggleNav"
        >
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <path d="M4 7h16M4 12h16M4 17h16" />
          </svg>
        </button>
        <div class="topbar-brand">
          <img :src="logoHd" alt="" />
          <div class="topbar-txt">
            <b>{{ pageTitle }}</b>
            <span dir="ltr">Heidari Diet</span>
          </div>
        </div>
        <button type="button" class="topbar-out" aria-label="خروج" @click="logout">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            <polyline points="16 17 21 12 16 7" />
            <line x1="21" y1="12" x2="9" y2="12" />
          </svg>
        </button>
      </header>

      <main class="main">
        <slot />
      </main>
    </div>

    <!-- Forced password change modal -->
    <div v-if="auth.staff?.must_change_password" class="pw-backdrop">
      <form class="hc-card pw-modal" @submit.prevent="submitPasswordChange">
        <h2>تغییر رمز عبور الزامی</h2>
        <p>برای ادامه کار با پنل، لطفاً رمز عبور اولیه خود را تغییر دهید.</p>
        <input v-model="curPass" type="password" class="hc-pinput" placeholder="رمز عبور فعلی" required />
        <input v-model="newPass" type="password" class="hc-pinput" placeholder="رمز عبور جدید (حداقل ۸ کاراکتر)" required />
        <input v-model="confirmPass" type="password" class="hc-pinput" placeholder="تکرار رمز عبور جدید" required />
        <button type="submit" class="hc-pbtn pri" :disabled="changingPass">
          {{ changingPass ? 'در حال ذخیره...' : 'ثبت رمز عبور جدید' }}
        </button>
      </form>
    </div>
  </div>
</template>

<style scoped>
.root {
  --panel-side-w: 264px;
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  align-items: stretch;
  font-family: Vazirmatn, Tahoma, sans-serif;
  color: #0d2a21;
  background:
    radial-gradient(60% 50% at 85% 0%, rgb(31 138 95 / 0.16), rgb(31 138 95 / 0) 70%),
    radial-gradient(50% 45% at 10% 100%, rgb(201 162 90 / 0.18), rgb(201 162 90 / 0) 70%),
    linear-gradient(rgb(13 42 33 / 0.035) 1px, transparent 1px) 0 0 / 100% 32px,
    linear-gradient(90deg, rgb(13 42 33 / 0.035) 1px, transparent 1px) 0 0 / 32px 100%,
    #eef0ec;
  overflow-x: clip;
}
.nav-scrim {
  display: none;
}
.side {
  flex: 0 0 var(--panel-side-w);
  width: var(--panel-side-w);
  min-width: 0;
  align-self: stretch;
  position: sticky;
  top: 0;
  height: 100vh;
  height: 100dvh;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: 24px 14px calc(18px + env(safe-area-inset-bottom, 0px));
  display: flex;
  flex-direction: column;
  gap: 4px;
  color: #ffffff;
  background: linear-gradient(180deg, rgb(14 46 36 / 0.88), rgb(8 30 23 / 0.94));
  backdrop-filter: blur(24px) saturate(160%);
  -webkit-backdrop-filter: blur(24px) saturate(160%);
  border-left: 1px solid rgb(255 255 255 / 0.08);
  box-shadow: -20px 0 50px -30px rgb(8 30 23 / 0.6);
  z-index: 40;
}
.brand {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 4px 8px 18px;
}
.brand img {
  width: 38px;
  height: 38px;
  border-radius: 9px;
  object-fit: contain;
  background: #ffffff;
  box-shadow: 0 0 0 1px rgb(255 255 255 / 0.15);
}
.brand-txt {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  flex: 1;
}
.brand-txt b {
  font-size: 15px;
  font-weight: 900;
}
.brand-txt span {
  font-size: 11px;
  font-weight: 600;
  color: #e3c88a;
}
.side-close {
  display: none;
  width: 40px;
  height: 40px;
  border-radius: 10px;
  border: 1px solid rgb(255 255 255 / 0.15);
  background: rgb(255 255 255 / 0.06);
  color: #ffffff;
  place-items: center;
  cursor: pointer;
  flex: 0 0 auto;
}
.nav-lbl {
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: 0.04em;
  color: rgb(255 255 255 / 0.38);
  padding: 0 12px 6px;
}
.side-nav {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.nav-i {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  padding: 0 12px;
  border-radius: 8px;
  font-size: 13.5px;
  font-weight: 600;
  color: rgb(255 255 255 / 0.68);
  transition: background 0.2s, color 0.2s;
  text-decoration: none;
  touch-action: manipulation;
}
.nav-i:hover {
  background: rgb(255 255 255 / 0.06);
  color: #ffffff;
}
.nav-i.on {
  background: linear-gradient(270deg, rgb(227 200 138 / 0.16), rgb(255 255 255 / 0.04));
  color: #ffffff;
  font-weight: 800;
}
.nav-i.on::before {
  content: '';
  position: absolute;
  right: -14px;
  top: 8px;
  bottom: 8px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: #e3c88a;
}
.nav-i .bd {
  margin-right: auto;
  font-size: 10.5px;
  font-weight: 800;
  color: #2a1f0c;
  background: #e3c88a;
  padding: 2px 7px;
  border-radius: 5px;
}
.me {
  margin-top: auto;
  padding-top: 18px;
  display: flex;
  align-items: center;
  gap: 10px;
  border-top: 1px solid rgb(255 255 255 / 0.1);
}
.me img {
  width: 38px;
  height: 38px;
  border-radius: 9px;
  object-fit: contain;
  object-position: 55% 18%;
  box-shadow: 0 0 0 1.5px #e3c88a;
}
.me-txt {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.me-txt b {
  font-size: 13px;
  font-weight: 800;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.me-txt span {
  font-size: 11px;
  font-weight: 600;
  color: rgb(255 255 255 / 0.6);
}
.out-btn {
  width: 40px;
  height: 40px;
  border-radius: 8px;
  border: 1px solid rgb(255 255 255 / 0.15);
  background: rgb(255 255 255 / 0.06);
  color: rgb(255 255 255 / 0.78);
  display: grid;
  place-items: center;
  cursor: pointer;
  flex: 0 0 auto;
  touch-action: manipulation;
}
.out-btn:hover {
  background: rgb(255 255 255 / 0.14);
  color: #ffffff;
}
.stage {
  flex: 1 1 0;
  min-width: 0;
  display: flex;
  flex-direction: column;
  min-height: 100vh;
  min-height: 100dvh;
}
.topbar {
  display: none;
}
.main {
  flex: 1 1 auto;
  min-width: 0;
  width: 100%;
  padding: 22px 28px 32px;
  display: flex;
  flex-direction: column;
  gap: 16px;
  overflow-x: clip;
}
.pw-backdrop {
  position: fixed;
  inset: 0;
  z-index: 100;
  background: rgba(13, 42, 33, 0.5);
  backdrop-filter: blur(4px);
  display: grid;
  place-items: center;
  padding: max(16px, env(safe-area-inset-top, 0px)) 16px max(16px, env(safe-area-inset-bottom, 0px));
}
.pw-modal {
  width: 100%;
  max-width: 400px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.pw-modal h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 900;
}
.pw-modal p {
  margin: 0;
  font-size: 12.5px;
  color: #5d6a63;
}

@media (max-width: 900px) {
  .root {
    display: block;
  }
  .nav-scrim {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 55;
    border: 0;
    margin: 0;
    padding: 0;
    background: rgb(8 30 23 / 0.48);
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(3px);
    animation: scrim-in 0.2s ease both;
  }
  .side {
    position: fixed;
    top: 0;
    bottom: 0;
    right: 0;
    left: auto;
    width: min(82vw, 288px);
    max-width: 288px;
    height: 100vh;
    height: 100dvh;
    padding-top: calc(18px + env(safe-area-inset-top, 0px));
    padding-right: calc(14px + env(safe-area-inset-right, 0px));
    transform: translateX(105%);
    transition: transform 0.28s cubic-bezier(0.2, 0.8, 0.2, 1);
    box-shadow: -24px 0 60px -20px rgb(8 30 23 / 0.7);
    z-index: 60;
    border-left: 0;
    pointer-events: none;
    visibility: hidden;
  }
  .root.nav-open .side {
    transform: translateX(0);
    pointer-events: auto;
    visibility: visible;
  }
  .side-close {
    display: grid;
  }
  .nav-i.on::before {
    right: auto;
    inset-inline-start: -14px;
    border-radius: 3px 0 0 3px;
  }
  .topbar {
    display: flex;
    position: sticky;
    top: 0;
    z-index: 30;
    align-items: center;
    gap: 10px;
    min-height: 56px;
    padding:
      calc(10px + env(safe-area-inset-top, 0px))
      max(12px, env(safe-area-inset-inline-end, 0px))
      10px
      max(12px, env(safe-area-inset-inline-start, 0px));
    background: linear-gradient(180deg, rgb(255 255 255 / 0.92), rgb(255 255 255 / 0.78));
    backdrop-filter: blur(18px) saturate(160%);
    -webkit-backdrop-filter: blur(18px) saturate(160%);
    border-bottom: 1px solid rgb(13 42 33 / 0.08);
    box-shadow: 0 10px 28px -22px rgb(13 42 33 / 0.35);
  }
  .burger,
  .topbar-out {
    width: 44px;
    height: 44px;
    border-radius: 11px;
    border: 1px solid rgb(13 42 33 / 0.1);
    background: rgb(255 255 255 / 0.85);
    color: #0d2a21;
    display: grid;
    place-items: center;
    cursor: pointer;
    flex: 0 0 auto;
    touch-action: manipulation;
  }
  .topbar-brand {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 10px;
  }
  .topbar-brand img {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    object-fit: contain;
    background: #ffffff;
    box-shadow: 0 0 0 1px rgb(13 42 33 / 0.08);
  }
  .topbar-txt {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 1px;
  }
  .topbar-txt b {
    font-size: 14px;
    font-weight: 900;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .topbar-txt span {
    font-size: 11px;
    font-weight: 700;
    color: #7a5a22;
  }
  .main {
    padding: 14px 12px calc(24px + env(safe-area-inset-bottom, 0px));
    gap: 12px;
  }
}

@keyframes scrim-in {
  from { opacity: 0; }
  to { opacity: 1; }
}

@media (prefers-reduced-motion: reduce) {
  .side,
  .nav-scrim {
    transition: none !important;
    animation: none !important;
  }
}
.ver { display: block; text-align: center; font-size: 10px; font-weight: 600; letter-spacing: 0.04em; color: rgb(255 255 255 / 0.32); padding: 6px 0 2px; }
</style>
