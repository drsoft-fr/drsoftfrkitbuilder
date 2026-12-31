<script setup>
import { inject, nextTick, ref } from 'vue'
import { move } from '@/js/admin/model/form/utils.js'

// Order and deletion of one row, with buttons: usable with the keyboard, unlike drag and drop.
const props = defineProps({
  list: { type: Array, required: true },
  index: { type: Number, required: true },
  // Read by screen readers, to tell the rows apart.
  name: { type: String, required: true },
  // False when the order means nothing: the row can only be deleted.
  movable: { type: Boolean, default: true },
  // Can refuse the deletion.
  beforeDelete: { type: Function, default: () => true },
})
const emit = defineEmits(['deleted'])
const $t = inject('$t')

const root = ref(null)
const up = ref(null)
const down = ref(null)

// The page loses the focus when an element is moved or deleted: with the keyboard, everything would
// start again from the top.
const moveBy = async (step) => {
  move(props.list, props.index, step)
  await nextTick()

  const [same, other] =
    step < 0 ? [up.value, down.value] : [down.value, up.value]

  ;(same.disabled ? other : same).focus()
}

const remove = async () => {
  if (!(await props.beforeDelete())) {
    return
  }

  const row = root.value.closest('tr, .kit-editor-option')
  const panel = row.closest('[role=tabpanel]')
  const next = [row.nextElementSibling, row.previousElementSibling].find(
    (element) => element?.matches('tr, .kit-editor-option'),
  )

  props.list.splice(props.index, 1)
  emit('deleted')
  await nextTick()

  // Never the next delete button: holding Enter would delete every row.
  const target =
    next?.querySelector(
      '.kit-editor-actions button:not(:disabled):not(.text-danger)',
    ) ?? panel

  target?.focus()
}
</script>

<template>
  <div ref="root" class="kit-editor-actions">
    <button
      v-if="movable"
      ref="up"
      type="button"
      class="btn btn-link"
      :disabled="index === 0"
      :title="$t('Move up')"
      :aria-label="`${$t('Move up')} – ${name}`"
      @click="moveBy(-1)"
    >
      <i class="material-icons" aria-hidden="true">arrow_upward</i>
    </button>
    <button
      v-if="movable"
      ref="down"
      type="button"
      class="btn btn-link"
      :disabled="index === list.length - 1"
      :title="$t('Move down')"
      :aria-label="`${$t('Move down')} – ${name}`"
      @click="moveBy(1)"
    >
      <i class="material-icons" aria-hidden="true">arrow_downward</i>
    </button>
    <button
      type="button"
      class="btn btn-link text-danger"
      :title="$t('Delete')"
      :aria-label="`${$t('Delete')} – ${name}`"
      @click="remove"
    >
      <i class="material-icons" aria-hidden="true">delete</i>
    </button>
  </div>
</template>
