<script setup>
import { computed, inject, nextTick, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import {
  changeTable,
  countRows,
  fillRows,
  readRows,
  tableGroups,
} from '@/js/admin/model/form/table.js'
import CombinationField from '@/vue/admin/model/components/CombinationField.vue'
import ProductPicker from '@/vue/admin/model/components/ProductPicker.vue'

// Product of a line, chosen by the values of the ticked options: one row for each case.
const props = defineProps({
  line: { type: Object, required: true },
  // Read by screen readers, to tell the lines apart.
  name: { type: String, required: true },
})
const $t = inject('$t')
const store = useModelStore()

// Nobody fills in more rows by hand, and a page with thousands of fields does not answer any more.
const MAX_ROWS = 500

const table = computed(() => props.line.resolver)
const groupIds = computed(() => tableGroups(table.value, store.model.options))
const count = computed(() => countRows(groupIds.value, store.model.options))
const rows = computed(() =>
  groupIds.value.length && count.value <= MAX_ROWS
    ? readRows(table.value, store.model.options)
    : [],
)
const emptyRows = computed(() => rows.value.filter((row) => !row.target))

const rowName = (row) =>
  groupIds.value
    .map((id) => store.attributeName(id, row.attributeIds[id]))
    .join(', ')

const body = ref(null)

const fill = (list, target) => {
  props.line.resolver = fillRows(table.value, list, target)
}

// The field or button just used is replaced: with the keyboard, everything would start again from the
// top of the page. The row gets the focus, not its first button: holding Enter must do nothing.
const fillFrom = async (index, list, target) => {
  fill(list, target)
  await nextTick()
  body.value.rows[index].focus()
}

// Without values, an option would give no row, and the products would be lost.
const canToggle = ({ attributeGroupId, values }) =>
  groupIds.value.includes(attributeGroupId) ||
  (values.length > 0 && count.value * values.length <= MAX_ROWS)

const toggle = async (event) => {
  const id = Number(event.target.value)
  const { line } = props
  const { table: changed, lost } = changeTable(
    line.resolver,
    event.target.checked
      ? [...line.resolver.attributeGroupIds, id]
      : line.resolver.attributeGroupIds.filter((other) => other !== id),
    store.model.options,
  )

  if (await store.confirmLoss({ tables: [{ line, lost }] }, $t)) {
    line.resolver = changed
  } else {
    event.target.checked = !event.target.checked
  }
}
</script>

<template>
  <div class="form-group">
    <fieldset>
      <legend>{{ $t('Options that change the product') }}</legend>
      <div class="kit-editor-add">
        <label
          v-for="option in store.model.options"
          :key="option.attributeGroupId"
          class="kit-editor-check"
        >
          <input
            type="checkbox"
            :value="option.attributeGroupId"
            :checked="groupIds.includes(option.attributeGroupId)"
            :disabled="!canToggle(option)"
            @change="toggle"
          />
          {{ store.groupName(option.attributeGroupId) }}
        </label>
      </div>
    </fieldset>

    <p v-if="!groupIds.length">
      {{
        store.model.options.length
          ? $t('Tick at least one option.')
          : $t('Add the options in the Options tab first.')
      }}
    </p>
    <p v-else-if="count > MAX_ROWS">
      {{
        $t(
          'These options give %count% rows, and this page shows %max% at most: untick an option.',
          { count, max: MAX_ROWS },
        )
      }}
    </p>
    <template v-else>
      <div class="table-responsive">
        <table class="table kit-editor-table">
          <thead>
            <tr>
              <th v-for="groupId in groupIds" :key="groupId" scope="col">
                {{ store.groupName(groupId) }}
              </th>
              <th scope="col">{{ $t('Product') }}</th>
              <th scope="col">{{ $t('Combination') }}</th>
              <th></th>
            </tr>
          </thead>
          <tbody ref="body">
            <tr v-for="(row, index) in rows" :key="row.id" tabindex="-1">
              <td v-for="groupId in groupIds" :key="groupId">
                {{ store.attributeName(groupId, row.attributeIds[groupId]) }}
              </td>
              <template v-if="row.target">
                <td>{{ store.productName(row.target.productId, $t) }}</td>
                <td>
                  <CombinationField
                    :model-value="row.target.combinationId"
                    :product-id="row.target.productId"
                    :label="`${$t('Combination')} – ${name}, ${rowName(row)}`"
                    @update:model-value="
                      (combinationId) =>
                        fill([row], { ...row.target, combinationId })
                    "
                  />
                </td>
                <td>
                  <div class="kit-editor-actions">
                    <button
                      v-if="emptyRows.length"
                      type="button"
                      class="btn btn-link"
                      :title="$t('Copy to the empty rows')"
                      :aria-label="`${$t('Copy to the empty rows')} – ${name}, ${rowName(row)}`"
                      @click="fillFrom(index, emptyRows, row.target)"
                    >
                      <i class="material-icons" aria-hidden="true"
                        >content_copy</i
                      >
                    </button>
                    <button
                      type="button"
                      class="btn btn-link text-danger"
                      :title="$t('Remove the product')"
                      :aria-label="`${$t('Remove the product')} – ${name}, ${rowName(row)}`"
                      @click="fillFrom(index, [row], null)"
                    >
                      <i class="material-icons" aria-hidden="true">close</i>
                    </button>
                  </div>
                </td>
              </template>
              <td v-else colspan="3">
                <ProductPicker
                  :placeholder="$t('Choose a product')"
                  :label="`${$t('Choose a product')} – ${name}, ${rowName(row)}`"
                  @picked="(target) => fillFrom(index, [row], target)"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <small v-if="rows.length" role="status">{{
        emptyRows.length
          ? $t(
              'Rows without product: %empty% of %count%. A row can stay empty only when the kit does not need this line in that case.',
              { empty: emptyRows.length, count },
            )
          : $t('Every row has a product.')
      }}</small>
    </template>
  </div>
</template>
