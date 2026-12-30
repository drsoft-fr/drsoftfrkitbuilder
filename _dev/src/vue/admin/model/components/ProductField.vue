<script setup>
import { computed, inject, onBeforeUnmount, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import ItemPicker from '@/vue/admin/model/components/ItemPicker.vue'

// Product of a line, always the same, with its combination when one is imposed.
const props = defineProps({
  id: { type: String, required: true },
  // Read by screen readers, to tell the lines apart.
  name: { type: String, required: true },
})
const resolver = defineModel({ type: Object, required: true })
const $t = inject('$t')
const store = useModelStore()

const product = computed(() => store.products[resolver.value.productId])
const found = ref([])
const message = ref('')
let timer = null
let request = 0

const describe = ({ name, reference, active }) =>
  [name, reference && `(${reference})`, !active && `– ${$t('disabled')}`]
    .filter(Boolean)
    .join(' ')

const items = computed(() =>
  found.value.map((item) => ({
    id: item.id,
    name: describe(item),
    product: item,
  })),
)

const search = (text) => {
  clearTimeout(timer)
  const current = ++request

  found.value = []

  if (text.trim() === '') {
    message.value = $t('Type a name, a reference or an ID.')
    return
  }

  message.value = $t('Searching…')
  timer = setTimeout(async () => {
    const products = await store.readProducts({ search: text.trim() })

    // An older search can answer after a newer one.
    if (current === request) {
      found.value = products ?? []
      message.value =
        products === null
          ? $t('The search failed: try again.')
          : $t('No result')
    }
  }, 300)
}

// The line gets the product at once: waiting for its combinations could lose the choice, if the model
// is saved or another product is chosen in the meantime.
const choose = ({ id, product: chosen }) => {
  resolver.value = { type: 'fixed', productId: id, combinationId: null }
  store.loadProduct(chosen)
}

search('')
onBeforeUnmount(() => {
  clearTimeout(timer)
  request++
})
</script>

<template>
  <div class="form-group">
    <template v-if="resolver.type === 'fixed'">
      <div class="kit-editor-add">
        <span>{{ $t('Product') }}</span>
        <strong>{{
          product ? describe(product) : `#${resolver.productId}`
        }}</strong>
        <button
          type="button"
          class="btn btn-sm btn-outline-secondary"
          :aria-label="`${$t('Remove the product')} – ${name}`"
          @click="resolver = { type: 'none' }"
        >
          {{ $t('Remove the product') }}
        </button>
      </div>
      <div
        v-if="product?.combinations.length || resolver.combinationId !== null"
        class="kit-editor-add"
      >
        <label :for="id">{{ $t('Combination') }}</label>
        <select :id="id" v-model="resolver.combinationId" class="custom-select">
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
      </div>
      <span v-if="product?.failed" class="text-danger" role="alert">{{
        $t(
          'The combinations of the product could not be read: choose the product again.',
        )
      }}</span>
    </template>
    <small v-else>{{
      $t(
        'No product yet: the quantity is computed, but a kit that needs this line cannot be published.',
      )
    }}</small>

    <div class="kit-editor-add">
      <ItemPicker
        remote
        :items="items"
        :empty-text="message"
        :note="
          found.length >= store.searchLimit
            ? $t(
                'Only the first %count% products are shown: type more letters.',
                {
                  count: store.searchLimit,
                },
              )
            : ''
        "
        :placeholder="
          resolver.type === 'fixed'
            ? $t('Choose another product')
            : $t('Choose a product')
        "
        :label="`${$t('Choose a product')} – ${name}`"
        @search="search"
        @picked="choose"
      />
    </div>
  </div>
</template>
