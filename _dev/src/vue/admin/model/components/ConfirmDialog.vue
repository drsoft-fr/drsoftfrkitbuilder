<script setup>
import { inject } from 'vue'
import {
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogOverlay,
  AlertDialogPortal,
  AlertDialogRoot,
  AlertDialogTitle,
} from 'reka-ui'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

// Asks the question of the store before a change that removes work.
const $t = inject('$t')
const store = useModelStore()
</script>

<template>
  <AlertDialogRoot
    :open="store.question !== null"
    @update:open="(open) => open || store.answer(false)"
  >
    <AlertDialogPortal>
      <AlertDialogOverlay class="kit-editor-overlay" />
      <AlertDialogContent class="kit-editor-dialog">
        <AlertDialogTitle as="h3">{{
          $t('Remove these products?')
        }}</AlertDialogTitle>
        <AlertDialogDescription>{{ store.question }}</AlertDialogDescription>
        <div class="kit-editor-dialog-actions">
          <AlertDialogCancel class="btn btn-outline-secondary">{{
            $t('Cancel')
          }}</AlertDialogCancel>
          <!-- Not AlertDialogAction: it closes the dialog first, which means "no" here. -->
          <button
            type="button"
            class="btn btn-danger"
            @click="store.answer(true)"
          >
            {{ $t('Remove') }}
          </button>
        </div>
      </AlertDialogContent>
    </AlertDialogPortal>
  </AlertDialogRoot>
</template>
