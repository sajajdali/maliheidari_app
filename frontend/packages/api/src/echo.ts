import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

export type EchoConnectionState = 'connected' | 'disconnected' | 'connecting' | 'unavailable'

export type CreateEchoOptions = {
  /** Sanctum API base, e.g. https://api.example.com/client/v1 or /client/v1 */
  apiBaseURL: string
  getToken: () => string | null
  key: string
  host: string
  port?: number | string | null
  scheme?: string | null
  authURL?: string | null
}

declare global {
  interface Window {
    Pusher?: typeof Pusher
  }
}

function trimSlash(value: string): string {
  return value.replace(/\/+$/, '')
}

/** Derive https://api.host/broadcasting/auth from an API v1 base URL. */
export function broadcastAuthURL(apiBaseURL: string, override?: string | null): string {
  if (override && override.trim()) return override.trim()
  const base = trimSlash(apiBaseURL.trim())
  if (!base || base.startsWith('/')) {
    return '/broadcasting/auth'
  }
  try {
    const url = new URL(base)
    const path = url.pathname.replace(/\/?(client|panel)\/v\d+\/?$/, '')
    const normalized = path.replace(/\/+$/, '')
    url.pathname = `${normalized}/broadcasting/auth`.replace(/\/{2,}/g, '/') || '/broadcasting/auth'
    if (!url.pathname.startsWith('/')) url.pathname = `/${url.pathname}`
    url.search = ''
    url.hash = ''
    return url.toString()
  } catch {
    return '/broadcasting/auth'
  }
}

export function isEchoConfigured(opts: Pick<CreateEchoOptions, 'key' | 'host'>): boolean {
  return Boolean(opts.key?.trim() && opts.host?.trim())
}

/**
 * Build a Laravel Echo client for Reverb. Returns null when key/host are incomplete
 * so callers can keep HTTP poll fallback without throwing.
 */
export function createEchoClient(opts: CreateEchoOptions): Echo<'reverb'> | null {
  const key = opts.key.trim()
  const host = opts.host.trim()
  if (!key || !host) return null

  const schemeRaw = (opts.scheme ?? 'https').toString().trim().toLowerCase()
  const scheme = schemeRaw === 'http' ? 'http' : 'https'
  const portRaw = opts.port ?? (scheme === 'https' ? 443 : 80)
  const port = Number(portRaw) || (scheme === 'https' ? 443 : 80)
  const authEndpoint = broadcastAuthURL(opts.apiBaseURL, opts.authURL)

  window.Pusher = Pusher

  return new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: host,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint,
    authorizer: (channel: { name: string }) => ({
      authorize: (
        socketId: string,
        callback: (error: Error | null, data: unknown) => void,
      ) => {
        const token = opts.getToken()
        const headers: Record<string, string> = {
          Accept: 'application/json',
          'Content-Type': 'application/json',
        }
        if (token) headers.Authorization = `Bearer ${token}`

        fetch(authEndpoint, {
          method: 'POST',
          headers,
          credentials: 'omit',
          body: JSON.stringify({
            socket_id: socketId,
            channel_name: channel.name,
          }),
        })
          .then(async (res) => {
            if (!res.ok) {
              const text = await res.text().catch(() => '')
              throw new Error(text || `broadcast auth ${res.status}`)
            }
            return res.json()
          })
          .then((data) => callback(null, data))
          .catch((err: Error) => callback(err, null))
      },
    }),
  })
}

export type HeidariEcho = NonNullable<ReturnType<typeof createEchoClient>>

/** True when the underlying Pusher/Reverb socket reports connected. */
export function isEchoConnected(echo: HeidariEcho | null | undefined): boolean {
  if (!echo) return false
  try {
    const state = (echo.connector as { pusher?: { connection?: { state?: string } } })?.pusher?.connection?.state
    return state === 'connected'
  } catch {
    return false
  }
}

type PusherConnection = {
  bind: (event: string, cb: (...args: unknown[]) => void) => void
  unbind: (event: string, cb?: (...args: unknown[]) => void) => void
  state?: string
}

export function subscribeEchoConnection(
  echo: HeidariEcho,
  onState: (state: EchoConnectionState) => void,
): () => void {
  const connection = (echo.connector as { pusher?: { connection?: PusherConnection } })?.pusher?.connection
  if (!connection) {
    onState('unavailable')
    return () => undefined
  }

  const mapState = (raw?: string): EchoConnectionState => {
    if (raw === 'connected') return 'connected'
    if (raw === 'connecting') return 'connecting'
    if (raw === 'unavailable' || raw === 'failed') return 'unavailable'
    return 'disconnected'
  }

  const handler = () => onState(mapState(connection.state))
  connection.bind('state_change', handler)
  connection.bind('connected', handler)
  connection.bind('disconnected', handler)
  connection.bind('unavailable', handler)
  connection.bind('failed', handler)
  handler()

  return () => {
    connection.unbind('state_change', handler)
    connection.unbind('connected', handler)
    connection.unbind('disconnected', handler)
    connection.unbind('unavailable', handler)
    connection.unbind('failed', handler)
  }
}

export const CHAT_MESSAGE_SENT_EVENT = '.chat.message.sent'

export type ChatMessagePayload = {
  id: number
  conversation_id: number
  sender_type: string
  sender_id: number
  body?: string | null
  photo_url?: string | null
  attachment_url?: string | null
  article?: Record<string, unknown> | null
  read_at?: string | null
  created_at?: string | null
}
