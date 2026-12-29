<script setup>
import { inject } from 'vue'
import { move } from '@/js/admin/model/form/utils.js'

// Order and deletion of one row, with buttons: usable with the keyboard, unlike drag and drop.
const props = defineProps({
  list: { type: Array, required: true },
  index: { type: Number, required: true },
  // Read by screen readers, to tell the rows apart.
  name: { type: String, required: true },
})
const emit = defineEmits(['deleted'])
const $t = inject('$t')

const remove = () => {
  props.list.splice(props.index, 1)
  emit('deleted')
}
</script>

<template>
  <div class="kit-editor-actions">
    <Button
      type="button"
      severity="secondary"
      text
      :disabled="index === 0"
      :title="$t('Move up')"
      :aria-label="`${$t('Move up')} – ${name}`"
      @click="move(list, index, -1)"
      ><i class="material-icons" aria-hidden="true">arrow_upward</i></Button
    >
    <Button
      type="button"
      severity="secondary"
      text
      :disabled="index === list.length - 1"
      :title="$t('Move down')"
      :aria-label="`${$t('Move down')} – ${name}`"
      @click="move(list, index, 1)"
      ><i class="material-icons" aria-hidden="true">arrow_downward</i></Button
    >
    <Button
      type="button"
      severity="danger"
      text
      :title="$t('Delete')"
      :aria-label="`${$t('Delete')} – ${name}`"
      @click="remove"
      ><i class="material-icons" aria-hidden="true">delete</i></Button
    >
  </div>
</template>
