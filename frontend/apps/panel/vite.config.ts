import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { appVersionPlugin } from '../../build/appVersion'

export default defineConfig({
  plugins: [vue(), appVersionPlugin()],
  server: {
    host: '0.0.0.0',
    port: 5174,
    strictPort: true,
    proxy: {
      // Relative /panel/v1 from phone → Vite (LAN) → Laravel on this Mac
      '/panel/v1': {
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
