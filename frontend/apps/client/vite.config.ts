import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    vue(),
    VitePWA({
      registerType: 'autoUpdate',
      // New filename so Arvan-cached /sw.js cannot pin clients to a stale precache.
      filename: 'sw-leaf7.js',
      injectRegister: false,
      includeAssets: [
        'favicon.ico',
        'assets/heidari-diet-logo-leaf.webp',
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
        start_url: '/?v=7',
        scope: '/',
        icons: [
          {
            src: '/icons/pwa-192.png?v=7',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: '/icons/pwa-512.png?v=7',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: '/icons/pwa-192-maskable.png?v=7',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'maskable',
          },
          {
            src: '/icons/pwa-512-maskable.png?v=7',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
      },
      workbox: {
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/client\/v1/, /^\/media\//, /^\/panel\//],
        // Do not precache static brand webps by glob — only hashed build assets + icons.
        globPatterns: ['**/*.{js,css,html,ico,png,svg,woff2,woff}'],
        globIgnores: ['**/sw.js', '**/sw-leaf7.js', '**/workbox-*.js'],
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
      '/client/v1': {
        target: process.env.VITE_API_TARGET || 'http://127.0.0.1:8091',
        changeOrigin: true,
      },
      '/media': {
        target: process.env.VITE_API_TARGET || 'http://127.0.0.1:8091',
        changeOrigin: true,
      },
      '/broadcasting': {
        target: process.env.VITE_API_TARGET || 'http://127.0.0.1:8091',
        changeOrigin: true,
      },
      '/app': {
        target: process.env.VITE_REVERB_TARGET || 'http://127.0.0.1:8080',
        changeOrigin: true,
        ws: true,
      },
    },
  },
})
