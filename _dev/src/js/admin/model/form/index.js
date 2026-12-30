import '../../common/index.js'
import '@/scss/admin/model/form.scss'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from '@/vue/admin/model/App.vue'
import { useTranslator } from '@/js/composables/useTranslator.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { SESSION_MESSAGE } from '@/js/admin/model/form/utils.js'

const container = document.getElementById('drsoft-fr-kit-builder-model-editor')

if (container) {
  const data = JSON.parse(container.dataset.editor)
  const app = createApp(App)

  app.use(createPinia())
  app.provide('$t', useTranslator(data.texts))
  useModelStore().open(data)
  app.mount(container)

  // Opened by an editor that lost its session: this page gives it valid addresses. They hold a token,
  // so they go to that window only, and only if it shows the same site.
  if (window.opener && !data.readOnly) {
    window.opener.postMessage(
      { type: SESSION_MESSAGE, id: data.id, urls: data.urls },
      window.location.origin,
    )
  }
}
