<script setup>
import {
  computed,
  inject,
  nextTick,
  onBeforeUnmount,
  onMounted,
  ref,
  watch,
} from 'vue'
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { SESSION_MESSAGE } from '@/js/admin/model/form/utils.js'
import ExclusionList from '@/vue/admin/model/components/ExclusionList.vue'
import OptionList from '@/vue/admin/model/components/OptionList.vue'
import LineList from '@/vue/admin/model/components/LineList.vue'
import ParameterList from '@/vue/admin/model/components/ParameterList.vue'
import ModelSettings from '@/vue/admin/model/components/ModelSettings.vue'
import ToggleField from '@/vue/admin/model/components/ToggleField.vue'
import ConfirmDialog from '@/vue/admin/model/components/ConfirmDialog.vue'

const $t = inject('$t')
const store = useModelStore()
const tab = ref('options')
const tabs = [
  { key: 'options', label: $t('Options'), component: OptionList },
  { key: 'parameters', label: $t('Parameters'), component: ParameterList },
  { key: 'lines', label: $t('Lines'), component: LineList },
  { key: 'exclusions', label: $t('Exclusions'), component: ExclusionList },
  { key: 'settings', label: $t('Settings'), component: ModelSettings },
]

// "Saved" is no longer true once something else is changed.
const message = computed(() =>
  store.message?.severity === 'success' && store.changed ? null : store.message,
)

const listed = computed(() =>
  ['error', 'warning']
    .map((severity) => ({
      severity,
      issues: store.listed.filter((issue) => issue.severity === severity),
    }))
    .filter((group) => group.issues.length),
)

const alerts = {
  success: 'alert-success',
  info: 'alert-info',
  error: 'alert-danger',
}

// The new tab keeps a link to this page while the user signs in: once it shows the same kit model,
// it sends valid addresses (see index.js).
let signInTab = null

const signIn = () => {
  signInTab = window.open(store.urls.page, 'drsoft-fr-kit-builder-sign-in')
}

const readMessage = ({ origin, source, data }) => {
  if (
    signInTab &&
    source === signInTab &&
    origin === window.location.origin &&
    data?.type === SESSION_MESSAGE
  ) {
    store.resume(data, $t)
  }
}

// A new model gets its own address once saved: reloading the page must not start another one.
watch(
  () => store.urls.page,
  (url) => window.history.replaceState(window.history.state, '', url),
)

const issueList = ref(null)

// Waits for a pause in the typing.
let timer = null

const save = async () => {
  // The save checks everything: a check now would only make the shop work twice.
  clearTimeout(timer)
  await store.save($t)
  await nextTick()

  if (listed.value.some((group) => group.severity === 'error')) {
    issueList.value.scrollIntoView({ block: 'center' })
  }
}

watch(
  () => store.model,
  () => {
    clearTimeout(timer)
    timer = setTimeout(() => store.check($t), 500)
  },
  { deep: true },
)

const warnBeforeLeaving = (event) => {
  if (store.changed && !store.readOnly) {
    event.preventDefault()
  }
}

onMounted(() => {
  window.addEventListener('beforeunload', warnBeforeLeaving)
  window.addEventListener('message', readMessage)

  if (store.id !== null) {
    store.check($t)
  }
})
onBeforeUnmount(() => {
  clearTimeout(timer)
  window.removeEventListener('beforeunload', warnBeforeLeaving)
  window.removeEventListener('message', readMessage)
})
</script>

<template>
  <form novalidate @submit.prevent="save">
    <div class="kit-editor-bar">
      <a :href="store.urls.index">{{ $t('Back to the list') }}</a>
      <span class="text-muted">{{
        store.id === null
          ? $t('New kit model')
          : $t('Model %id%, revision %revision%', {
              id: store.id,
              revision: store.revision,
            })
      }}</span>
    </div>

    <div v-if="store.readOnly" class="alert alert-info">
      <p class="alert-text">
        {{ $t('You can view this kit model, but not change it.') }}
      </p>
    </div>

    <div ref="issueList" role="status">
      <div
        v-for="group in listed"
        :key="group.severity"
        class="alert"
        :class="group.severity === 'error' ? 'alert-danger' : 'alert-warning'"
      >
        <ul class="alert-text mb-0">
          <li v-for="(issue, index) in group.issues" :key="index">
            <strong v-if="issue.place">{{ issue.place }} – </strong
            >{{ issue.message }}
          </li>
        </ul>
      </div>
    </div>

    <div class="card p-3" :inert="store.saving || store.readOnly">
      <div class="form-group">
        <label for="kit-model-name">{{ $t('Name') }}</label>
        <input
          id="kit-model-name"
          v-model="store.model.name"
          type="text"
          class="form-control"
          maxlength="255"
        />
      </div>
      <div class="form-group">
        <label for="kit-model-description">{{ $t('Description') }}</label>
        <textarea
          id="kit-model-description"
          v-model="store.model.description"
          class="form-control"
          maxlength="5000"
          rows="3"
        />
      </div>
      <ToggleField
        id="kit-model-active"
        v-model="store.model.active"
        :label="$t('Active')"
      />
    </div>

    <TabsRoot v-model="tab" class="card" :unmount-on-hide="false">
      <TabsList class="nav nav-tabs">
        <TabsTrigger
          v-for="item in tabs"
          :key="item.key"
          :value="item.key"
          class="nav-link"
          :class="{ active: tab === item.key }"
        >
          {{ item.label }}
          <span v-if="store.issueCount(item.key)" class="badge badge-danger">{{
            store.issueCount(item.key)
          }}</span>
        </TabsTrigger>
      </TabsList>
      <TabsContent
        v-for="item in tabs"
        :key="item.key"
        :value="item.key"
        class="p-3"
      >
        <div :inert="store.saving || store.readOnly">
          <component :is="item.component" />
        </div>
      </TabsContent>
    </TabsRoot>

    <!-- Stays on the screen: the lines of a model make a long page. -->
    <div v-if="!store.readOnly" class="kit-editor-footer">
      <div role="status">
        <div v-if="message" class="alert" :class="alerts[message.severity]">
          <p class="alert-text">{{ message.text }}</p>
          <template v-if="message.signIn">
            <p class="alert-text">
              {{
                $t(
                  'Once signed in, open this kit model in the new tab, or the page that creates one if it was never saved: this page can then save again.',
                )
              }}
            </p>
            <p class="alert-text mt-2">
              <button
                type="button"
                class="btn btn-outline-secondary"
                @click="signIn"
              >
                {{ $t('Sign in again in a new tab') }}
              </button>
            </p>
          </template>
        </div>
      </div>
      <span v-if="store.changed" class="kit-editor-changed">{{
        $t('Unsaved changes')
      }}</span>
      <button
        type="submit"
        class="btn btn-primary"
        :disabled="!store.changed || store.saving"
        :aria-busy="store.saving"
      >
        {{ $t('Save') }}
      </button>
    </div>
  </form>
  <ConfirmDialog />
</template>
