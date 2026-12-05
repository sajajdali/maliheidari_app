import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 45_000,
  expect: {
    timeout: 12_000,
  },
  use: {
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  webServer: [
    {
      command:
        '/opt/homebrew/opt/php@8.3/bin/php artisan serve --host=127.0.0.1 --port=8091',
      cwd: '../backend',
      url: 'http://127.0.0.1:8091/up',
      reuseExistingServer: true,
      timeout: 30_000,
      stdout: 'pipe',
      stderr: 'pipe',
    },
    {
      command:
        'VITE_API_TARGET=http://127.0.0.1:8091 pnpm --filter @heidari/client exec vite --host 127.0.0.1 --port 5173',
      cwd: '.',
      url: 'http://127.0.0.1:5173',
      reuseExistingServer: true,
      timeout: 30_000,
      stdout: 'pipe',
      stderr: 'pipe',
    },
    {
      command:
        'VITE_API_TARGET=http://127.0.0.1:8091 pnpm --filter @heidari/panel exec vite --host 127.0.0.1 --port 5174',
      cwd: '.',
      url: 'http://127.0.0.1:5174',
      reuseExistingServer: true,
      timeout: 30_000,
      stdout: 'pipe',
      stderr: 'pipe',
    },
  ],
})
