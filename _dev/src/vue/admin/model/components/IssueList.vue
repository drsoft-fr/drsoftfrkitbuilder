<script setup>
// Problems of one card, up to date with what is typed.
defineProps({
  issues: { type: Array, required: true },
})
</script>

<template>
  <ul class="kit-editor-issues" aria-live="polite">
    <li
      v-for="(issue, row) in issues"
      :key="row"
      :class="issue.severity === 'error' ? 'text-danger' : 'text-warning'"
    >
      {{ issue.message }}
    </li>
  </ul>
</template>
