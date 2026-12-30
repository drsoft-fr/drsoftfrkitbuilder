<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { changeTable, toFixed, toTable } from '@/js/admin/model/form/table.js'
import MappingField from '@/vue/admin/model/components/MappingField.vue'
import ProductField from '@/vue/admin/model/components/ProductField.vue'
import QuantityField from '@/vue/admin/model/components/QuantityField.vue'
import RowActions from '@/vue/admin/model/components/RowActions.vue'
import TableField from '@/vue/admin/model/components/TableField.vue'
import ToggleField from '@/vue/admin/model/components/ToggleField.vue'

const props = defineProps({
  line: { type: Object, required: true },
  index: { type: Number, required: true },
  // Prefix of the IDs of the fields.
  id: { type: String, required: true },
})
const $t = inject('$t')
const store = useModelStore()

const name = computed(() => props.line.label || props.line.code)
const issues = computed(() =>
  store.issues.filter((issue) => issue.line === props.line.code),
)

// A product already chosen goes to every row of the table; back from the table, it stays when every row
// has the same one.
const changeForm = async (event) => {
  const { line } = props

  if (event.target.value === 'table') {
    line.resolver = toTable(line.resolver)
    return
  }

  const { table, lost } = changeTable(line.resolver, [], store.model.options)

  if (await store.confirmLoss([{ line, lost }], $t)) {
    line.resolver = toFixed(table)
  } else {
    event.target.value = 'table'
  }
}

const changeCode = (event) => {
  const code = event.target.value.trim()

  if (code !== '') {
    store.renameLine(props.line, code)
  }

  // An empty code is not accepted: the field shows the old one again.
  event.target.value = props.line.code
}
</script>

<template>
  <section class="kit-editor-option">
    <header>
      <h3>{{ name }}</h3>
      <RowActions
        :list="store.model.lines"
        :index="index"
        :name="name"
        @deleted="store.updateFormulas()"
      />
    </header>

    <div class="row">
      <div class="form-group col-md-6">
        <label :for="`${id}-label`">{{ $t('Label') }}</label>
        <input
          :id="`${id}-label`"
          v-model="line.label"
          type="text"
          class="form-control"
          maxlength="255"
        />
      </div>
      <div class="form-group col-md-6">
        <label :for="`${id}-code`">{{ $t('Code used in the formulas') }}</label>
        <input
          :id="`${id}-code`"
          :value="line.code"
          type="text"
          class="form-control"
          maxlength="64"
          @change="changeCode"
        />
      </div>
    </div>

    <ToggleField
      :id="`${id}-active`"
      v-model="line.active"
      :label="$t('Active')"
    />
    <div class="form-group kit-editor-add">
      <label :for="`${id}-form`">{{ $t('Product') }}</label>
      <select
        :id="`${id}-form`"
        class="custom-select"
        :value="line.resolver.type === 'table' ? 'table' : 'fixed'"
        @change="changeForm"
      >
        <option value="fixed">{{ $t('Always the same product') }}</option>
        <option value="table">{{ $t('By the options of the kit') }}</option>
      </select>
    </div>
    <TableField
      v-if="line.resolver.type === 'table'"
      :line="line"
      :name="name"
    />
    <ProductField v-else v-model="line.resolver" :name="name" />
    <MappingField :id="id" :line="line" :name="name" />
    <QuantityField
      :id="`${id}-formula`"
      v-model="line.quantityFormula"
      :line-code="line.code"
    />

    <!-- Until conditions have their own fields. -->
    <p v-if="line.condition" class="text-muted">
      {{
        $t(
          'This line has a condition that this page does not show yet. It is kept as it is.',
        )
      }}
    </p>

    <ul class="kit-editor-issues" aria-live="polite">
      <li
        v-for="(issue, row) in issues"
        :key="row"
        :class="issue.severity === 'error' ? 'text-danger' : 'text-warning'"
      >
        {{ issue.message }}
      </li>
    </ul>
  </section>
</template>
