import { createHttpClient } from '@heidari/api'

const TOKEN_KEY = 'hc_panel_token'

export function getPanelToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function setPanelToken(token: string | null): void {
  if (token) localStorage.setItem(TOKEN_KEY, token)
  else localStorage.removeItem(TOKEN_KEY)
}

let unauthorizedHandler: (() => void) | null = null

export function registerPanelApiHooks(hooks: { onUnauthorized: () => void }) {
  unauthorizedHandler = hooks.onUnauthorized
}

export const panelApi = createHttpClient({
  baseURL: import.meta.env.VITE_PANEL_API_BASE || '/panel/v1',
  getToken: getPanelToken,
  onUnauthorized: () => unauthorizedHandler?.(),
})
