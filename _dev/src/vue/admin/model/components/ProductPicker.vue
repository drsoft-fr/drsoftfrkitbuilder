<script setup>
import { computed, inject, onBeforeUnmount, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { describeProduct } from '@/js/admin/model/form/utils.js'
import ItemPicker from '@/vue/admin/model/components/ItemPicker.vue'

// Search of a product of the shop.
defineProps({
  placeholder: { type: String, required: true },
  // Read by screen readers, to tell the searches apart.
  label: { type: String, required: true },
})
const emit = defineEmits(['picked'])
const $t = inject('$t')
const store = useModelStore()

const found = ref([])
const message = ref('')
let timer = null
let request = 0

const items = computed(() =>
  found.value.map((item) => ({
    id: item.id,
    name: describeProduct(item, $t),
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
const choose = ({ id, product }) => {
  emit('picked', { productId: id, combinationId: null })
  store.loadProduct(product)
}

search('')
onBeforeUnmount(() => {
  clearTimeout(timer)
  request++
})
</script>

<template>
  <ItemPicker
    remote
    :items="items"
    :empty-text="message"
    :note="
      found.length >= store.searchLimit
        ? $t('Only the first %count% products are shown: type more letters.', {
            count: store.searchLimit,
          })
        : ''
    "
    :placeholder="placeholder"
    :label="label"
    @search="search"
    @picked="choose"
  />
</template>
