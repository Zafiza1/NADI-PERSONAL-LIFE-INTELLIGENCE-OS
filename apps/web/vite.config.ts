/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

const api = process.env.NADI_API_URL ?? 'http://127.0.0.1:8000'
const proxy = Object.fromEntries(['/api', '/sanctum'].map((p) => [p, { target: api, changeOrigin: false }]))

export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.svg', 'apple-touch-icon.png'],
      manifest: {
        name: 'NADI — Personal Life Intelligence OS',
        short_name: 'NADI',
        description: 'Your Life. One Intelligence. Infinite Possibilities.',
        lang: 'id',
        start_url: '/',
        display: 'standalone',
        background_color: '#0a1122',
        theme_color: '#0a1122',
        icons: [
          { src: '/icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: '/icon-512.png', sizes: '512x512', type: 'image/png' },
          { src: '/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
        shortcuts: [{ name: 'Tangkap cepat', url: '/?capture=1' }],
      },
      // Only the app shell is cached here. Personal data lives in IndexedDB, where logout can erase it.
      workbox: { importScripts: ['/push-sw.js'], navigateFallbackDenylist: [/^\/api/, /^\/sanctum/], globPatterns: ['**/*.{js,css,html,svg,png,woff2}'] },
    }),
  ],
  build: { assetsInlineLimit: 0 }, // data: URLs would need a weaker Content-Security-Policy
  server: { port: 5173, strictPort: true, proxy },
  preview: { port: 5173, strictPort: true, proxy },
  test: { environment: 'jsdom', setupFiles: './src/test/setup.ts', restoreMocks: true },
})
