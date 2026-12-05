import { describe, it, expect, vi } from 'vitest'
import { createHttpClient, extractErrorMessage } from '../src/index'

describe('@heidari/api client', () => {
  it('attaches Bearer token when present', async () => {
    const client = createHttpClient({
      baseURL: 'http://127.0.0.1:8000/client/v1',
      getToken: () => 'secret-token-123',
    })

    const requestInterceptor = (client.interceptors.request as unknown as {
      handlers: Array<{ fulfilled: (cfg: Record<string, unknown>) => Record<string, unknown> }>
    }).handlers[0].fulfilled

    const cfg = requestInterceptor({ headers: {} }) as { headers: Record<string, string> }
    expect(cfg.headers.Authorization).toBe('Bearer secret-token-123')
  })

  it('invokes 401/402/403 hooks from response interceptor', async () => {
    const onUnauthorized = vi.fn()
    const onSubscriptionExpired = vi.fn()
    const onForbidden = vi.fn()

    const client = createHttpClient({
      baseURL: 'http://127.0.0.1:8000/client/v1',
      getToken: () => null,
      onUnauthorized,
      onSubscriptionExpired,
      onForbidden,
    })

    const rejected = (client.interceptors.response as unknown as {
      handlers: Array<{ rejected: (err: unknown) => Promise<never> }>
    }).handlers[0].rejected

    await expect(rejected({ response: { status: 401 } })).rejects.toBeTruthy()
    await expect(rejected({ response: { status: 402 } })).rejects.toBeTruthy()
    await expect(rejected({ response: { status: 403, data: { code: 'chat_closed' } } })).rejects.toBeTruthy()

    expect(onUnauthorized).toHaveBeenCalledTimes(1)
    expect(onSubscriptionExpired).toHaveBeenCalledTimes(1)
    expect(onForbidden).toHaveBeenCalledWith('chat_closed')
  })

  it('extracts validation and API error messages cleanly', () => {
    expect(
      extractErrorMessage({
        response: { data: { errors: { mobile: ['شماره موبایل نامعتبر است.'] } } },
      })
    ).toBe('شماره موبایل نامعتبر است.')

    expect(
      extractErrorMessage({
        response: { data: { message: 'کد تایید اشتباه است.' } },
      })
    ).toBe('کد تایید اشتباه است.')

    expect(extractErrorMessage({ message: 'Network Error' })).toBe(
      'ارتباط با سرور برقرار نشد. اینترنت یا آدرس API را بررسی کنید.',
    )

    expect(
      extractErrorMessage({
        response: { status: 200, data: '<!DOCTYPE html><html></html>' },
      }),
    ).toBe('پاسخ نامعتبر از سرور دریافت شد. آدرس API را بررسی کنید.')

    expect(extractErrorMessage({ response: { status: 401, data: {} } })).toBe(
      'نام کاربری یا رمز عبور درست نیست.',
    )
  })
})
