<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { itemKey } from '@/js/admin/model/form/utils.js'
import ConditionField from '@/vue/admin/model/components/ConditionField.vue'
import IssueList from '@/vue/admin/model/components/IssueList.vue'
import RowActions from '@/vue/admin/model/components/RowActions.vue'

const props = defineProps({
  exclusion: { type: Object, required: true },
  index: { type: Number, required: true },
})
const $t = inject('$t')
const store = useModelStore()

const name = computed(() =>
  $t('Exclusion %exclusion%', { exclusion: props.index + 1 }),
)
const issues = computed(() =>
  store.issues.filter((issue) => issue.exclusion === itemKey(props.exclusion)),
)
const count = computed(() => store.countMatching(props.exclusion))

// The same object is kept: its card stays on the page, and the field in use keeps the focus.
const change = ({ groups }) => {
  props.exclusion.groups = groups
}
</script>

<template>
  <section class="kit-editor-option">
    <header>
      <h3>{{ name }}</h3>
      <RowActions
        :list="store.model.exclusions"
        :index="index"
        :name="name"
        :movable="false"
      />
    </header>

    <ConditionField
      :model-value="exclusion"
      :name="name"
      @update:model-value="change"
    />
    <div role="status">
      <small v-if="count === 0" class="text-warning">{{
        $t('This exclusion removes no combination.')
      }}</small>
      <small v-else-if="count !== null">{{
        $t('Combinations that this exclusion removes: %count% of %total%.', {
          count,
          total: store.combinations,
        })
      }}</small>
    </div>
    <IssueList :issues="issues" />
  </section>
</template>
