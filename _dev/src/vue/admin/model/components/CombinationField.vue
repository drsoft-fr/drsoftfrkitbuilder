<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

// Combination of a component: found from the options of the kit, or always the same one.
const props = defineProps({
  productId: { type: Number, required: true },
  // Read by screen readers, to tell the lists apart.
  label: { type: String, required: true },
})
const combinationId = defineModel({ type: Number, default: null })
const $t = inject('$t')
const store = useModelStore()

const product = computed(() => store.products[props.productId])
</script>

<template>
  <select
    v-if="product?.combinations.length || combinationId !== null"
    v-model="combinationId"
    class="custom-select"
    :aria-label="label"
  >
    <option :value="null">
      {{ $t('Same options as the kit (for example the same colour)') }}
    </option>
    <option
      v-for="combination in product?.combinations ?? []"
      :key="combination.id"
      :value="combination.id"
    >
      {{ combination.name }}
    </option>
  </select>
  <span v-if="product?.failed" class="text-danger" role="alert">{{
    $t(
      'The combinations of the product could not be read: choose the product again.',
    )
  }}</span>
</template>
