<script setup>
import { inject, reactive, watch } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { readQuantity, writeQuantity } from '@/js/admin/model/form/quantity.js'

// Quantity formula of a line: three guided forms for the common cases, or the formula itself.
const props = defineProps({
  id: { type: String, required: true },
  lineCode: { type: String, required: true },
})
const formula = defineModel({ type: String, required: true })
const $t = inject('$t')
const store = useModelStore()

const forms = [
  { key: 'fixed', label: $t('Fixed number') },
  { key: 'line', label: $t('From the quantity of another line') },
  { key: 'ratio', label: $t('Parameter ÷ parameter, rounded up') },
  { key: 'free', label: $t('Free formula') },
]
const draft = reactive({
  number: '1',
  line: '',
  factor: '1',
  extra: '0',
  dividend: '',
  divisor: '',
  text: '',
  ...readQuantity(formula.value),
})
let written = formula.value

const write = () => {
  written = writeQuantity(draft)
  formula.value = written
}

// Once a guided form is edited, the free formula left before is out of date.
const editGuided = () => {
  draft.text = ''
  write()
}

const changeForm = () => {
  // The free formula starts from the guided one. A free formula left by mistake comes back.
  if (draft.form === 'free' && draft.text.trim() === '') {
    draft.text = written
  }

  write()
}

// Changed from outside: a line got another code.
watch(formula, (value) => {
  if (value !== written) {
    written = value
    Object.assign(
      draft,
      draft.form === 'free' ? { text: value } : readQuantity(value),
    )
  }
})

const lines = () =>
  store.formulaLines.filter(
    ({ code }, index) =>
      code !== null && store.model.lines[index].code !== props.lineCode,
  )
const parameters = () =>
  store.formulaParameters.filter(({ code }) => code !== null)
</script>

<template>
  <fieldset class="form-group">
    <legend>{{ $t('Quantity') }}</legend>
    <div class="kit-editor-add">
      <select
        v-model="draft.form"
        class="custom-select"
        :aria-label="$t('How the quantity is computed')"
        @change="changeForm"
      >
        <option v-for="item in forms" :key="item.key" :value="item.key">
          {{ item.label }}
        </option>
      </select>

      <input
        v-if="draft.form === 'fixed'"
        v-model="draft.number"
        type="text"
        inputmode="numeric"
        class="form-control kit-editor-short"
        :aria-label="$t('Quantity')"
        @input="editGuided"
      />

      <template v-else-if="draft.form === 'line'">
        <select
          v-model="draft.line"
          class="custom-select"
          :aria-label="$t('Line')"
          @change="editGuided"
        >
          <option value="" disabled>{{ $t('Choose a line') }}</option>
          <option v-for="line in lines()" :key="line.code" :value="line.code">
            {{ line.label }}
          </option>
        </select>
        <span aria-hidden="true">×</span>
        <input
          v-model="draft.factor"
          type="text"
          inputmode="decimal"
          class="form-control kit-editor-short"
          :aria-label="$t('Multiplied by')"
          @input="editGuided"
        />
        <span aria-hidden="true">+</span>
        <input
          v-model="draft.extra"
          type="text"
          class="form-control kit-editor-short"
          :aria-label="$t('Plus')"
          @input="editGuided"
        />
      </template>

      <template v-else-if="draft.form === 'ratio'">
        <template v-for="part in ['dividend', 'divisor']" :key="part">
          <span v-if="part === 'divisor'" aria-hidden="true">÷</span>
          <select
            v-model="draft[part]"
            class="custom-select"
            :aria-label="
              part === 'dividend' ? $t('Parameter') : $t('Divided by')
            "
            @change="editGuided"
          >
            <option value="" disabled>{{ $t('Choose a parameter') }}</option>
            <option
              v-for="parameter in parameters()"
              :key="parameter.code"
              :value="parameter.code"
            >
              {{ parameter.label }}
            </option>
          </select>
        </template>
      </template>
    </div>

    <template v-if="draft.form === 'free'">
      <input
        :id="id"
        v-model="draft.text"
        type="text"
        class="form-control kit-editor-code"
        spellcheck="false"
        maxlength="1000"
        :aria-label="$t('Free formula')"
        :aria-describedby="`${id}-help`"
        @input="write"
      />
      <small :id="`${id}-help`">{{
        $t(
          'Numbers, + - * / and parentheses, codes of the parameters, line(code) for the quantity of another line, and the functions ceil, floor, round, min, max.',
        )
      }}</small>
    </template>
    <small v-else-if="draft.form === 'ratio' && !parameters().length">{{
      $t('Add the parameters in the Parameters tab first.')
    }}</small>
  </fieldset>
</template>
