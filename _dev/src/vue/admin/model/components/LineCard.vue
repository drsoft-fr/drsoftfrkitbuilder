<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import ProductField from '@/vue/admin/model/components/ProductField.vue'
import QuantityField from '@/vue/admin/model/components/QuantityField.vue'
import RowActions from '@/vue/admin/model/components/RowActions.vue'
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

const changeCode = (event) => {
  store.renameLine(props.line, event.target.value.trim())
  // An empty code is not accepted: the field shows the old one again.
  event.target.value = props.line.code
}
</script>

<template>
  <section class="kit-editor-option">
    <header>
      <h3>{{ name }}</h3>
      <RowActions :list="store.model.lines" :index="index" :name="name" />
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
    <ProductField
      v-if="line.resolver.type !== 'table'"
      :id="`${id}-combination`"
      v-model="line.resolver"
      :name="name"
    />
    <QuantityField
      :id="`${id}-formula`"
      v-model="line.quantityFormula"
      :line-code="line.code"
    />

    <!-- Until these rules have their own fields. -->
    <p
      v-if="
        line.resolver.type === 'table' || line.condition || line.mapping.length
      "
      class="text-muted"
    >
      {{
        $t(
          'This line has other rules (component table, combination or condition) that this page does not show yet. They are kept as they are.',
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
