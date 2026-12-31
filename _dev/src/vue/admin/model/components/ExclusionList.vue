<script setup>
import { computed, inject } from 'vue'
import {
  isFinished,
  joinConditions,
  newTest,
} from '@/js/admin/model/form/condition.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { itemKey } from '@/js/admin/model/form/utils.js'
import ExclusionCard from '@/vue/admin/model/components/ExclusionCard.vue'

const $t = inject('$t')
const store = useModelStore()

// Two exclusions can remove the same combination: it is counted once.
const left = computed(() => {
  const removed = store.countMatching(
    joinConditions(store.model.exclusions.filter(isFinished)),
  )

  return removed === null ? null : store.combinations - removed
})

const add = () => {
  store.model.exclusions.push({ groups: [[newTest(store.model.options)]] })
}
</script>

<template>
  <p>
    {{
      $t(
        'An exclusion removes combinations that are not sold, such as a colour that does not exist in one size.',
      )
    }}
  </p>
  <p v-if="!store.model.options.length">
    {{ $t('Add the options in the Options tab first.') }}
  </p>
  <div role="status">
    <p v-if="left === 0" class="text-danger">
      {{ $t('The exclusions leave no combination to sell.') }}
    </p>
    <p v-else-if="left !== null">
      {{
        $t('Combinations to sell: %count% of %total%.', {
          count: left,
          total: store.combinations,
        })
      }}
    </p>
  </div>

  <ExclusionCard
    v-for="(exclusion, index) in store.model.exclusions"
    :key="itemKey(exclusion)"
    :exclusion="exclusion"
    :index="index"
  />

  <button
    type="button"
    class="btn btn-outline-secondary"
    :disabled="!store.model.options.length"
    @click="add"
  >
    {{ $t('Add an exclusion') }}
  </button>
</template>
