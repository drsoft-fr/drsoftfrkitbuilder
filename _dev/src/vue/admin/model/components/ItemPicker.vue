<script setup>
import { inject } from 'vue'
import {
  ComboboxAnchor,
  ComboboxContent,
  ComboboxEmpty,
  ComboboxInput,
  ComboboxItem,
  ComboboxPortal,
  ComboboxRoot,
  ComboboxTrigger,
  ComboboxViewport,
} from 'reka-ui'

// List with a search field, to add an item: it never keeps a selected value.
defineProps({
  // { id, name }
  items: { type: Array, required: true },
  placeholder: { type: String, required: true },
  // Read by screen readers, to tell the lists apart.
  label: { type: String, required: true },
  // The parent searches (event "search") and gives the items to show.
  remote: { type: Boolean, default: false },
  emptyText: { type: String, default: '' },
  // Shown after the items.
  note: { type: String, default: '' },
})
const emit = defineEmits(['picked', 'search'])
const $t = inject('$t')
</script>

<template>
  <ComboboxRoot
    :model-value="null"
    open-on-click
    :ignore-filter="remote"
    @update:model-value="(item) => item && emit('picked', item)"
  >
    <ComboboxAnchor class="kit-editor-picker">
      <!-- Enter chooses an item: it must not send the form. -->
      <ComboboxInput
        class="form-control"
        :placeholder="placeholder"
        :aria-label="label"
        @keydown.enter.prevent
        @update:model-value="(text) => emit('search', text)"
      />
      <ComboboxTrigger class="btn btn-link" :aria-label="label">
        <i class="material-icons" aria-hidden="true">expand_more</i>
      </ComboboxTrigger>
    </ComboboxAnchor>

    <ComboboxPortal>
      <ComboboxContent
        class="kit-editor-choices"
        position="popper"
        align="start"
        :side-offset="2"
      >
        <ComboboxViewport>
          <ComboboxEmpty class="kit-editor-choice">{{
            emptyText || $t('No result')
          }}</ComboboxEmpty>
          <ComboboxItem
            v-for="item in items"
            :key="item.id"
            class="kit-editor-choice"
            :value="item"
            :text-value="item.name"
            >{{ item.name }}</ComboboxItem
          >
          <p v-if="note" class="kit-editor-note">{{ note }}</p>
        </ComboboxViewport>
      </ComboboxContent>
    </ComboboxPortal>
  </ComboboxRoot>
</template>
