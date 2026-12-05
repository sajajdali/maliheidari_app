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
    (res) => {
      const ct = String(res.headers?.['content-type'] ?? '')
      if (ct.includes('text/html')) {
        return Promise.reject({
          message: 'پاسخ نامعتبر از سرور دریافت شد. آدرس API را بررسی کنید.',
          response: { status: res.status, data: { message: 'پاسخ نامعتبر از سرور دریافت شد. آدرس API را بررسی کنید.' } },
        })
      }
      return res
    },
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
    code?: string
    message?: string
    response?: {
      status?: number
      data?: string | { message?: string; errors?: Record<string, string[]> }
    }
  }

  // No HTTP response: network / CORS / DNS / offline
  if (!anyErr?.response) {
    if (anyErr?.code === 'ECONNABORTED' || /timeout/i.test(anyErr?.message ?? '')) {
      return 'زمان درخواست تمام شد. دوباره تلاش کنید.'
    }
    if (anyErr?.message && !/^Request failed with status code/i.test(anyErr.message)) {
      // Prefer our explicit Persian messages from interceptors
      if (/[\u0600-\u06FF]/.test(anyErr.message)) return anyErr.message
    }
    return 'ارتباط با سرور برقرار نشد. اینترنت یا آدرس API را بررسی کنید.'
  }

  const data = anyErr.response.data
  if (typeof data === 'string') {
    if (data.includes('<!DOCTYPE') || data.includes('<html')) {
      return 'پاسخ نامعتبر از سرور دریافت شد. آدرس API را بررسی کنید.'
    }
  } else if (data && typeof data === 'object') {
    const errors = data.errors
    if (errors) {
      const first = Object.values(errors).flat()[0]
      if (first) return first
    }
    if (data.message) return data.message
  }

  const status = anyErr.response.status
  if (status === 401 || status === 422) return 'نام کاربری یا رمز عبور درست نیست.'
  if (status === 403) return 'دسترسی مجاز نیست.'
  if (status === 429) return 'تعداد تلاش‌ها زیاد است. کمی بعد دوباره تلاش کنید.'
  if (status && status >= 500) return 'خطای سرور. کمی بعد دوباره تلاش کنید.'

  return fallback
}
