import '../../common/index.js'
import '@/scss/admin/model/form.scss'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from '@/vue/admin/model/App.vue'
import { useTranslator } from '@/js/composables/useTranslator.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

const container = document.getElementById('drsoft-fr-kit-builder-model-editor')

if (container) {
  const data = JSON.parse(container.dataset.editor)
  const app = createApp(App)

  app.use(createPinia())
  app.provide('$t', useTranslator(data.texts))
  useModelStore().open(data)
  app.mount(container)
}
