import { createHttpClient } from '@heidari/api'
import { busy } from './stores/busy'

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

// global loading bar: count requests in flight (background polls pass `headers: { 'X-Silent': '1' }`)
clientApi.interceptors.request.use((config) => {
  const silent = (config.headers as any)?.['X-Silent']
  if (silent) delete (config.headers as any)['X-Silent']
  else {
    busy.api++
    ;(config as any).__busy = true
  }
  return config
})
const done = (cfg: any) => {
  if (cfg?.__busy) busy.api = Math.max(0, busy.api - 1)
}
clientApi.interceptors.response.use(
  (res) => {
    done(res.config)
    return res
  },
  (err) => {
    done(err?.config)
    return Promise.reject(err)
  },
)
