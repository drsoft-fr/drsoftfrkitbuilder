<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import OptionCard from '@/vue/admin/model/components/OptionCard.vue'

const $t = inject('$t')
const store = useModelStore()

const freeGroups = computed(() =>
  store.groups.filter(
    (group) =>
      !store.model.options.some(
        (option) => option.attributeGroupId === group.id,
      ),
  ),
)

const add = (attributeGroupId) => {
  store.model.options.push({
    attributeGroupId,
    defaultAttributeId: null,
    values: [],
  })
}
</script>

<template>
  <p>
    {{
      $t('Combinations before exclusions: %count% (%max% at most).', {
        count: store.combinations,
        max: store.maxCombinations,
      })
    }}
    {{
      $t('Values are in the order shown here; the code is used in the references.')
    }}
  </p>

  <OptionCard
    v-for="(option, index) in store.model.options"
    :key="option.attributeGroupId"
    :option="option"
    :index="index"
  />

  <Select
    v-if="freeGroups.length"
    :model-value="null"
    :options="freeGroups"
    option-label="name"
    option-value="id"
    :placeholder="$t('Add an option')"
    :aria-label="$t('Add an option')"
    filter
    @update:model-value="add"
  />
</template>
