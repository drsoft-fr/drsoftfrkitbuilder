<script setup>
import { SwitchRoot, SwitchThumb } from 'reka-ui'

defineProps({
  id: { type: String, required: true },
  label: { type: String, required: true },
})
const checked = defineModel({ type: Boolean, required: true })
</script>

<template>
  <div class="kit-editor-switch">
    <SwitchRoot :id="id" v-model="checked" class="kit-editor-toggle">
      <SwitchThumb class="kit-editor-toggle-thumb" />
    </SwitchRoot>
    <label :for="id">{{ label }}</label>
  </div>
</template>
