import { fileURLToPath, URL } from 'node:url'
import { resolve } from 'node:path'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import Components from 'unplugin-vue-components/vite'
import { PrimeVueResolver } from '@primevue/auto-import-resolver'

// Back office only: the module has no front office script.
// Entry keys are the manifest keys read by AssetManifest (src/Infrastructure/Asset).
export default defineConfig({
  build: {
    manifest: true,
    // views/ holds tracked index.php guards: never empty it.
    emptyOutDir: false,
    outDir: '../views',
    rollupOptions: {
      external: ['prestashop', '$', 'jquery'],
      input: {
        'admin-common': resolve(__dirname, 'src/js/admin/common/index.js'),
        'admin-model': resolve(__dirname, 'src/js/admin/model/index.js'),
        'admin-model-form': resolve(
          __dirname,
          'src/js/admin/model/form/index.js',
        ),
      },
      output: {
        assetFileNames: (assetInfo) => {
          const name = assetInfo.names?.[0] ?? assetInfo.name ?? ''
          const extType = name.split('.').pop().toLowerCase()

          if (/png|jpe?g|svg|gif|webp|ico/.test(extType)) {
            return 'img/[name]-[hash][extname]'
          }

          if (/woff2?/.test(extType)) {
            return 'css/[name]-[hash][extname]'
          }

          return `${extType}/[name]-[hash][extname]`
        },
        chunkFileNames: 'js/[name]-[hash].js',
        entryFileNames: 'js/[name]-[hash].js',
        globals: {
          prestashop: 'prestashop',
          $: '$',
          jquery: 'jQuery',
        },
      },
    },
  },
  plugins: [
    vue(),
    Components({
      resolvers: [PrimeVueResolver()],
    }),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
})
