<script setup>
import { computed, inject } from 'vue'
import {
  isFinished,
  isInKit,
  matchingPart,
  newTest,
} from '@/js/admin/model/form/condition.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import ConditionField from '@/vue/admin/model/components/ConditionField.vue'

// When a line is used: always, or only for the combinations that match its condition.
defineProps({
  name: { type: String, required: true },
  // Prefix of the IDs of the fields.
  id: { type: String, required: true },
})
const condition = defineModel({ type: Object, default: null })
const $t = inject('$t')
const store = useModelStore()

// A condition left by mistake comes back, unless the kit lost one of its values since.
let left = null

const changeForm = (event) => {
  if (event.target.value === 'always') {
    left = condition.value
    condition.value = null
  } else {
    const { options } = store.model

    condition.value =
      left && isInKit(left, options) ? left : { groups: [[newTest(options)]] }
  }
}

// Null when it cannot be computed yet. Above the limit, the server refuses the options.
const count = computed(() =>
  condition.value &&
  isFinished(condition.value) &&
  store.combinations > 0 &&
  store.combinations <= store.maxCombinations
    ? Math.round(
        matchingPart(condition.value, store.model.options) * store.combinations,
      )
    : null,
)
</script>

<template>
  <fieldset class="form-group">
    <legend>{{ $t('When the kit needs this line') }}</legend>
    <div class="kit-editor-add">
      <select
        :id="`${id}-condition`"
        class="custom-select"
        :value="condition ? 'condition' : 'always'"
        :aria-label="`${$t('When the kit needs this line')} – ${name}`"
        @change="changeForm"
      >
        <option value="always">{{ $t('Always') }}</option>
        <option
          value="condition"
          :disabled="!condition && !store.model.options.length"
        >
          {{ $t('Only if…') }}
        </option>
      </select>
    </div>
    <ConditionField v-if="condition" v-model="condition" :name="name" />
    <div role="status">
      <small v-if="count === 0" class="text-warning">{{
        $t('No combination uses this line: its condition is never true.')
      }}</small>
      <small v-else-if="count !== null">{{
        $t(
          'Combinations that use this line, before exclusions: %count% of %total%.',
          { count, total: store.combinations },
        )
      }}</small>
    </div>
  </fieldset>
</template>
