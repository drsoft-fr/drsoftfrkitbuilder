<script setup>
import { inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import CombinationField from '@/vue/admin/model/components/CombinationField.vue'
import ProductPicker from '@/vue/admin/model/components/ProductPicker.vue'

// Product of a line, always the same, with its combination when one is imposed.
defineProps({
  // Read by screen readers, to tell the lines apart.
  name: { type: String, required: true },
})
const resolver = defineModel({ type: Object, required: true })
const $t = inject('$t')
const store = useModelStore()
</script>

<template>
  <div class="form-group">
    <template v-if="resolver.type === 'fixed'">
      <div class="kit-editor-add">
        <strong>{{ store.productName(resolver.productId, $t) }}</strong>
        <button
          type="button"
          class="btn btn-sm btn-outline-secondary"
          :aria-label="`${$t('Remove the product')} – ${name}`"
          @click="resolver = { type: 'none' }"
        >
          {{ $t('Remove the product') }}
        </button>
      </div>
      <div class="kit-editor-add">
        <CombinationField
          v-model="resolver.combinationId"
          :product-id="resolver.productId"
          :label="`${$t('Combination')} – ${name}`"
        />
      </div>
    </template>
    <small v-else>{{
      $t(
        'No product yet: the quantity is computed, but a kit that needs this line cannot be published.',
      )
    }}</small>

    <div class="kit-editor-add">
      <ProductPicker
        :placeholder="
          resolver.type === 'fixed'
            ? $t('Choose another product')
            : $t('Choose a product')
        "
        :label="`${$t('Choose a product')} – ${name}`"
        @picked="(target) => (resolver = { type: 'fixed', ...target })"
      />
    </div>
  </div>
</template>
