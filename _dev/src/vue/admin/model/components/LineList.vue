<script setup>
import { inject, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { itemKey, suggestLineCode } from '@/js/admin/model/form/utils.js'
import LineCard from '@/vue/admin/model/components/LineCard.vue'

const $t = inject('$t')
const store = useModelStore()
const label = ref('')

const add = () => {
  const text = label.value.trim()

  if (text === '') {
    return
  }

  store.model.lines.push({
    code: suggestLineCode(
      text,
      store.model.lines.map((line) => line.code),
    ),
    label: text,
    active: true,
    resolver: { type: 'none' },
    quantityFormula: '1',
    condition: null,
    mapping: [],
  })
  label.value = ''
}
</script>

<template>
  <p v-if="!store.model.lines.length">
    {{
      $t(
        'No line yet. A line is a component of the kit, such as the posts, with its quantity.',
      )
    }}
  </p>

  <LineCard
    v-for="(line, index) in store.model.lines"
    :id="`kit-line-${itemKey(line)}`"
    :key="itemKey(line)"
    :line="line"
    :index="index"
  />

  <div class="kit-editor-add">
    <!-- Enter adds the line: it must not send the form. -->
    <input
      v-model="label"
      type="text"
      class="form-control"
      maxlength="255"
      :placeholder="$t('Name of the new line')"
      :aria-label="$t('Name of the new line')"
      @keydown.enter.prevent="add"
    />
    <button
      type="button"
      class="btn btn-outline-secondary"
      :disabled="label.trim() === ''"
      @click="add"
    >
      {{ $t('Add a line') }}
    </button>
  </div>
</template>
