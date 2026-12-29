<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import ItemPicker from '@/vue/admin/model/components/ItemPicker.vue'
import OptionCard from '@/vue/admin/model/components/OptionCard.vue'

const $t = inject('$t')
const store = useModelStore()

// A group without values cannot be an option.
const freeGroups = computed(() =>
  store.groups.filter(
    (group) =>
      group.attributes.length > 0 &&
      !store.model.options.some(
        (option) => option.attributeGroupId === group.id,
      ),
  ),
)

const add = ({ id: attributeGroupId }) => {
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
      $t(
        'Values are in the order shown here; the code is used in the references.',
      )
    }}
  </p>

  <OptionCard
    v-for="(option, index) in store.model.options"
    :key="option.attributeGroupId"
    :option="option"
    :index="index"
  />

  <ItemPicker
    v-if="freeGroups.length"
    :items="freeGroups"
    :placeholder="$t('Add an option')"
    :label="$t('Add an option')"
    @picked="add"
  />
</template>
