import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { appVersionPlugin } from '../../build/appVersion'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    vue(),
    appVersionPlugin(),
    VitePWA({
      registerType: 'autoUpdate',
      // Custom SW (precache + Web Push notifications). Built to /sw-leaf7.js — same URL as before,
      // so already-installed apps keep their registration (and their notification subscription).
      strategies: 'injectManifest',
      srcDir: 'src',
      filename: 'sw-leaf7.ts',
      injectRegister: false,
      injectManifest: {
        globPatterns: ['**/*.{js,css,html,ico,png,svg,woff2,woff}'],
        globIgnores: ['**/sw.js', '**/sw-leaf7.js', '**/workbox-*.js'],
      },
      includeAssets: [
        'favicon.ico',
        'assets/heidari-diet-logo-leaf.webp',
        'icons/favicon-32.png',
        'icons/apple-touch-icon.png',
        'apple-touch-icon.png',
        'apple-touch-icon-precomposed.png',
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
        background_color: '#efece5',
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
      devOptions: {
        // `VITE_PWA_DEV=1 pnpm dev` to test notifications in dev (localhost is a secure context).
        enabled: process.env.VITE_PWA_DEV === '1',
        type: 'module',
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
