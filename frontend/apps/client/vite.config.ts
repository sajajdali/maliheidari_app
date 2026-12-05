import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    vue(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: [
        'favicon.ico',
        'assets/heidari-diet-logo-v2.webp',
        'icons/favicon-32.png',
        'icons/apple-touch-icon.png',
        'icons/pwa-192.png',
        'icons/pwa-512.png',
        'icons/pwa-192-maskable.png',
        'icons/pwa-512-maskable.png',
        'fonts/**/*',
      ],
      manifest: {
        name: 'Heidari Diet',
        short_name: 'Heidari Diet',
        description: 'اپلیکیشن همراه تغذیه و پیگیری روزانه Heidari Diet',
        dir: 'rtl',
        lang: 'fa',
        theme_color: '#0f4a37',
        background_color: '#1a1a1a',
        display: 'standalone',
        orientation: 'portrait',
        start_url: '/',
        scope: '/',
        icons: [
          {
            src: '/icons/pwa-192.png?v=2',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: '/icons/pwa-512.png?v=2',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: '/icons/pwa-192-maskable.png?v=2',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'maskable',
          },
          {
            src: '/icons/pwa-512-maskable.png?v=2',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
      },
      workbox: {
        // Offline shell: precache app shell + navigate fallback for SPA routes.
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/client\/v1/, /^\/media\//, /^\/panel\//],
        globPatterns: ['**/*.{js,css,html,ico,png,svg,webp,woff2,woff,jpg,jpeg}'],
        cleanupOutdatedCaches: true,
        clientsClaim: true,
        skipWaiting: true,
      },
      devOptions: {
        enabled: false,
      },
    }),
  ],
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    proxy: {
      // Relative /client/v1 from phone → Vite (LAN) → Laravel on this Mac
      '/client/v1': {
        target: process.env.VITE_API_TARGET || 'http://127.0.0.1:8091',
        changeOrigin: true,
      },
      '/media': {
        target: process.env.VITE_API_TARGET || 'http://127.0.0.1:8091',
        changeOrigin: true,
      },
    },
  },
})
