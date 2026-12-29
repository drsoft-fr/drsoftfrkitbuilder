import '../../common/index.js'
import '@/scss/admin/model/form.scss'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import PrimeVue from 'primevue/config'
import Aura from '@primeuix/themes/aura'
import App from '@/vue/admin/model/App.vue'
import { useTranslator } from '@/js/composables/useTranslator.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

const container = document.getElementById('drsoft-fr-kit-builder-model-editor')

if (container) {
  const data = JSON.parse(container.dataset.editor)
  const app = createApp(App)

  app.use(PrimeVue, {
    theme: { preset: Aura, options: { darkModeSelector: '.theme-dark' } },
  })
  app.use(createPinia())

  const $t = useTranslator(data.texts)
  const { locale } = app.config.globalProperties.$primevue.config

  locale.emptyMessage = locale.emptySearchMessage = $t('No result')
  app.provide('$t', $t)
  useModelStore().open(data)
  app.mount(container)
}
