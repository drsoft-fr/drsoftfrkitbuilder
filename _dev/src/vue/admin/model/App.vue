<script setup>
import { inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import OptionList from '@/vue/admin/model/components/OptionList.vue'
import ParameterList from '@/vue/admin/model/components/ParameterList.vue'
import ModelSettings from '@/vue/admin/model/components/ModelSettings.vue'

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
      <span v-if="store.changed && !store.readOnly" class="kit-editor-changed">{{
        $t('Unsaved changes')
      }}</span>
      <Button
        v-if="!store.readOnly"
        type="submit"
        class="ml-auto"
        :label="$t('Save')"
        :loading="store.saving"
        :disabled="!store.changed"
      />
    </div>

    <Message v-if="store.readOnly" severity="info" class="mb-3">{{
      $t('You can view this kit model, but not change it.')
    }}</Message>

    <div role="status">
      <Message
        v-if="store.message"
        :severity="store.message.severity"
        class="mb-3"
        >{{ store.message.text }}</Message
      >
      <Message v-if="store.issues.length" severity="error" class="mb-3">
        <ul class="mb-0">
          <li v-for="(issue, index) in store.issues" :key="index">
            <strong v-if="issue.place">{{ issue.place }} – </strong
            >{{ issue.message }}
          </li>
        </ul>
      </Message>
    </div>

    <div class="card p-3" :inert="store.saving || store.readOnly">
      <div class="form-group">
        <label for="kit-model-name">{{ $t('Name') }}</label>
        <InputText
          id="kit-model-name"
          v-model="store.model.name"
          maxlength="255"
          fluid
        />
      </div>
      <div class="form-group">
        <label for="kit-model-description">{{ $t('Description') }}</label>
        <Textarea
          id="kit-model-description"
          v-model="store.model.description"
          maxlength="5000"
          rows="2"
          auto-resize
          fluid
        />
      </div>
      <div class="kit-editor-switch">
        <ToggleSwitch
          v-model="store.model.active"
          input-id="kit-model-active"
        />
        <label for="kit-model-active">{{ $t('Active') }}</label>
      </div>
    </div>

    <Tabs v-model:value="tab" class="card">
      <TabList>
        <Tab v-for="item in tabs" :key="item.key" :value="item.key">
          {{ item.label }}
          <Badge
            v-if="store.issueCount(item.key)"
            severity="danger"
            :value="store.issueCount(item.key)"
          />
        </Tab>
      </TabList>
      <TabPanels>
        <TabPanel v-for="item in tabs" :key="item.key" :value="item.key">
          <div :inert="store.saving || store.readOnly">
            <component :is="item.component" />
          </div>
        </TabPanel>
      </TabPanels>
    </Tabs>
  </form>
</template>
