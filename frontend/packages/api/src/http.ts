import axios, { type AxiosInstance } from 'axios'

export interface ApiClientOptions {
  baseURL: string
  getToken: () => string | null
  onUnauthorized?: () => void
  onSubscriptionExpired?: () => void
  onForbidden?: (code?: string) => void
}

export function createHttpClient(opts: ApiClientOptions): AxiosInstance {
  const client = axios.create({
    baseURL: opts.baseURL,
    headers: {
      Accept: 'application/json',
    },
    timeout: 30_000,
  })

  client.interceptors.request.use((config) => {
    const token = opts.getToken()
    if (token) {
      config.headers = config.headers ?? {}
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  })

  client.interceptors.response.use(
    (res) => res,
    (error) => {
      const status = error?.response?.status
      const code = error?.response?.data?.code
      if (status === 401) {
        opts.onUnauthorized?.()
      } else if (status === 402) {
        opts.onSubscriptionExpired?.()
      } else if (status === 403) {
        opts.onForbidden?.(code)
      }
      return Promise.reject(error)
    }
  )

  return client
}

export function extractErrorMessage(err: unknown, fallback = 'خطایی رخ داد. دوباره تلاش کنید.'): string {
  const anyErr = err as {
    response?: { data?: { message?: string; errors?: Record<string, string[]> } }
    message?: string
  }
  const errors = anyErr?.response?.data?.errors
  if (errors) {
    const first = Object.values(errors).flat()[0]
    if (first) return first
  }
  return anyErr?.response?.data?.message || fallback
}
