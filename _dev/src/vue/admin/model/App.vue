<script setup>
import { inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import OptionList from '@/vue/admin/model/components/OptionList.vue'
import ParameterList from '@/vue/admin/model/components/ParameterList.vue'
import ModelSettings from '@/vue/admin/model/components/ModelSettings.vue'
import ToggleField from '@/vue/admin/model/components/ToggleField.vue'

const $t = inject('$t')
const store = useModelStore()
const tab = ref('options')
const tabs = [
  { key: 'options', label: $t('Options'), component: OptionList },
  { key: 'parameters', label: $t('Parameters'), component: ParameterList },
  { key: 'settings', label: $t('Settings'), component: ModelSettings },
]

const warnBeforeLeaving = (event) => {
  if (store.changed && !store.readOnly) {
    event.preventDefault()
  }
}

onMounted(() => window.addEventListener('beforeunload', warnBeforeLeaving))
onBeforeUnmount(() =>
  window.removeEventListener('beforeunload', warnBeforeLeaving),
)
</script>

<template>
  <form novalidate @submit.prevent="store.save($t)">
    <div class="kit-editor-bar">
      <a :href="store.urls.index">{{ $t('Back to the list') }}</a>
      <span class="text-muted">{{
        $t('Model %id%, revision %revision%', {
          id: store.id,
          revision: store.revision,
        })
      }}</span>
      <span
        v-if="store.changed && !store.readOnly"
        class="kit-editor-changed"
        >{{ $t('Unsaved changes') }}</span
      >
      <button
        v-if="!store.readOnly"
        type="submit"
        class="btn btn-primary ml-auto"
        :disabled="!store.changed || store.saving"
        :aria-busy="store.saving"
      >
        {{ $t('Save') }}
      </button>
    </div>

    <div v-if="store.readOnly" class="alert alert-info">
      <p class="alert-text">
        {{ $t('You can view this kit model, but not change it.') }}
      </p>
    </div>

    <div role="status">
      <div
        v-if="store.message"
        class="alert"
        :class="
          store.message.severity === 'success'
            ? 'alert-success'
            : 'alert-danger'
        "
      >
        <p class="alert-text">{{ store.message.text }}</p>
      </div>
      <div v-if="store.issues.length" class="alert alert-danger">
        <ul class="alert-text mb-0">
          <li v-for="(issue, index) in store.issues" :key="index">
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
  </form>
</template>
