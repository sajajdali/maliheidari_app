import { createHttpClient } from '@heidari/api'

const TOKEN_KEY = 'hc_client_token'

export function getClientToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function setClientToken(token: string | null): void {
  if (token) localStorage.setItem(TOKEN_KEY, token)
  else localStorage.removeItem(TOKEN_KEY)
}

let unauthorizedHandler: (() => void) | null = null
let expiredHandler: (() => void) | null = null

export function registerClientApiHooks(hooks: {
  onUnauthorized: () => void
  onSubscriptionExpired: () => void
}) {
  unauthorizedHandler = hooks.onUnauthorized
  expiredHandler = hooks.onSubscriptionExpired
}

export const clientApi = createHttpClient({
  baseURL: import.meta.env.VITE_API_BASE || '/client/v1',
  getToken: getClientToken,
  onUnauthorized: () => unauthorizedHandler?.(),
  onSubscriptionExpired: () => expiredHandler?.(),
})
