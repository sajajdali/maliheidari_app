import { createRouter, createWebHistory } from 'vue-router'
import { useClientAuthStore } from './stores/auth'
import { busy } from './stores/busy'

const router = createRouter({
  history: createWebHistory(),
  // every new page opens at the top; back/forward returns to where you were
  scrollBehavior(to, from, savedPosition) {
    // back/forward: wait for the page's data to render, then restore
    if (savedPosition) return new Promise((resolve) => setTimeout(() => resolve({ ...savedPosition, behavior: 'instant' as ScrollBehavior }), 450))
    if (to.hash) return { el: to.hash, top: 12 }
    if (to.path === from.path) return false
    return { top: 0, left: 0, behavior: 'instant' as ScrollBehavior }
  },
  routes: [
    { path: '/', name: 'main', component: () => import('./views/MainView.vue'), meta: { guest: true } },
    { path: '/login-code', name: 'login-code', component: () => import('./views/LoginCodeView.vue'), meta: { guest: true } },
    { path: '/new-user', name: 'new-user', component: () => import('./views/NewUserView.vue'), meta: { guest: true } },
    { path: '/expired', name: 'expired', component: () => import('./views/ExpiredView.vue'), meta: { auth: true } },
    { path: '/renew', name: 'renew', component: () => import('./views/RenewView.vue'), meta: { auth: true } },
    { path: '/home', name: 'home', component: () => import('./views/HomeView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/log', name: 'log-choose', component: () => import('./views/LogChooseView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/log/photo', name: 'log-photo', component: () => import('./views/LogPhotoView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/log/manual', name: 'log-manual', component: () => import('./views/LogManualView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/messages', name: 'messages', component: () => import('./views/MessagesView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/calendar', name: 'calendar', component: () => import('./views/CalendarView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/chat', name: 'chat', component: () => import('./views/ChatView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/progress', name: 'progress', component: () => import('./views/ProgressView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/sessions', name: 'sessions', component: () => import('./views/SessionsView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/blog', name: 'blog', component: () => import('./views/BlogView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/blog/:slug', name: 'article', component: () => import('./views/ArticleView.vue'), meta: { auth: true, requireActive: true } },
    { path: '/profile', name: 'profile', component: () => import('./views/ProfileView.vue'), meta: { auth: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach(async (to) => {
  busy.route = true
  const auth = useClientAuthStore()
  if (!auth.initialized) {
    await auth.fetchMe()
  }

  if (to.meta.auth && !auth.isAuthenticated) {
    return { name: 'main' }
  }

  if (to.meta.guest && auth.isAuthenticated) {
    return auth.hasActiveProgram ? { name: 'home' } : { name: 'expired' }
  }

  if (to.meta.requireActive && !auth.hasActiveProgram) {
    return { name: 'expired' }
  }

  return true
})

router.afterEach(() => {
  busy.route = false
})

// After a deploy the old page may ask for a chunk that no longer exists: reload once to the new build.
router.onError((err, to) => {
  busy.route = false
  const msg = String((err as Error)?.message || err)
  if (/Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|Loading chunk/i.test(msg)) {
    const key = 'hc.chunk-reload'
    if (sessionStorage.getItem(key) !== to.fullPath) {
      sessionStorage.setItem(key, to.fullPath)
      window.location.assign(to.fullPath)
    }
  }
})

export default router
