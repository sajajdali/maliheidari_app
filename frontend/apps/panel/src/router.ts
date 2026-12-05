import { createRouter, createWebHistory } from 'vue-router'
import { usePanelAuthStore } from './stores/auth'

export const router = createRouter({
  history: createWebHistory(),
  scrollBehavior() {
    return { top: 0, left: 0 }
  },
  routes: [
    { path: '/login', name: 'login', component: () => import('./views/AdminLoginView.vue'), meta: { guest: true } },
    { path: '/', redirect: '/dashboard' },
    { path: '/dashboard', name: 'dashboard', component: () => import('./views/DashboardView.vue') },
    { path: '/clients/new', name: 'client-new', component: () => import('./views/ClientNewView.vue') },
    { path: '/clients/:id/inbody', name: 'client-inbody', component: () => import('./views/ClientInBodyView.vue') },
    { path: '/clients/:id/activate', name: 'client-activate', component: () => import('./views/ClientActivateView.vue') },
    { path: '/clients/:id/food-logs', name: 'client-food-logs', component: () => import('./views/ClientFoodLogsView.vue') },
    { path: '/clients/:id', name: 'client-profile', component: () => import('./views/ClientProfileView.vue') },
    { path: '/programs', name: 'programs', component: () => import('./views/ProgramsView.vue') },
    { path: '/logging', name: 'logging', component: () => import('./views/LoggingMonitorView.vue') },
    { path: '/expired', name: 'expired', component: () => import('./views/ExpiredClientsView.vue') },
    { path: '/chat', name: 'chat', component: () => import('./views/ChatCenterView.vue') },
    { path: '/contact-requests', name: 'contact-requests', component: () => import('./views/ContactRequestsView.vue') },
    { path: '/auto-rules', name: 'auto-rules', component: () => import('./views/AutoRulesView.vue') },
    { path: '/auto-rules/new', name: 'auto-rule-new', component: () => import('./views/AutoRuleEditView.vue') },
    { path: '/auto-rules/:id', name: 'auto-rule-edit', component: () => import('./views/AutoRuleEditView.vue') },
    { path: '/diets', name: 'diets', component: () => import('./views/DietTemplatesView.vue') },
    { path: '/packages', name: 'packages', component: () => import('./views/PackagesView.vue') },
    { path: '/articles', name: 'articles', component: () => import('./views/ArticlesView.vue') },
    { path: '/articles/new', name: 'article-new', component: () => import('./views/ArticleEditView.vue') },
    { path: '/articles/:id', name: 'article-edit', component: () => import('./views/ArticleEditView.vue') },
    { path: '/staff', name: 'staff', component: () => import('./views/StaffView.vue') },
    { path: '/staff/new', name: 'staff-new', component: () => import('./views/StaffNewView.vue') },
    { path: '/staff/:id', name: 'staff-edit', component: () => import('./views/StaffNewView.vue') },
    { path: '/usage', name: 'usage', component: () => import('./views/UsageBillingView.vue') },
    { path: '/settings', name: 'settings', component: () => import('./views/SettingsView.vue') },
    { path: '/:pathMatch(.*)*', redirect: '/dashboard' },
  ],
})

router.beforeEach(async (to) => {
  const auth = usePanelAuthStore()
  if (!auth.initialized) {
    await auth.fetchMe()
  }
  if (to.meta.guest) {
    if (auth.isAuthenticated) return '/dashboard'
    return true
  }
  if (!auth.isAuthenticated) {
    return '/login'
  }
  return true
})
