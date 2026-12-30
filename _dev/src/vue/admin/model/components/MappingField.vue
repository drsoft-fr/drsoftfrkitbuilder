<script setup>
import { computed, inject, nextTick, ref } from 'vue'
import {
  changeRule,
  matchValues,
  readMapping,
} from '@/js/admin/model/form/mapping.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

// How to find the combination of the products of a line: the value to take for each attribute.
const props = defineProps({
  line: { type: Object, required: true },
  // Read by screen readers, to tell the lines apart.
  name: { type: String, required: true },
  // Prefix of the IDs of the fields.
  id: { type: String, required: true },
})
const $t = inject('$t')
const store = useModelStore()

const named = (groupId, attributeIds) =>
  attributeIds.map((id) => ({ id, name: store.attributeName(groupId, id) }))

const valuesOf = (option) =>
  named(
    option.attributeGroupId,
    option.values.map((value) => value.attributeId),
  )

const optionOf = (groupId) =>
  store.model.options.find((option) => option.attributeGroupId === groupId)

const rows = computed(() =>
  readMapping(
    props.line,
    store.products,
    store.groups,
    store.model.options,
  ).map((row) => {
    const { groupId, rule, attributeIds } = row
    const option =
      rule?.type === 'option' ? optionOf(rule.optionGroupId) : undefined

    return {
      ...row,
      name: store.groupName(groupId),
      values: named(groupId, attributeIds),
      inKit: optionOf(groupId) !== undefined,
      choice:
        rule === null
          ? 'auto'
          : `${rule.type}:${rule.type === 'fixed' ? rule.attributeId : rule.optionGroupId}`,
      matches: option
        ? valuesOf(option).map((value) => ({
            ...value,
            attributeId: rule.attributeIds[value.id] ?? null,
          }))
        : [],
    }
  }),
)

// What the person must know about an attribute, or an empty text.
const hint = (row) => {
  const { state, rule, missingValues, missingProducts } = row

  if (state === 'unread') {
    return $t(
      'A product of this line could not be read: this choice cannot be checked.',
    )
  }

  if (state === 'imposed') {
    return $t(
      'This choice is not used: the combinations of this line are imposed.',
    )
  }

  if (state === 'unused') {
    return $t('The products of this line do not use this attribute.')
  }

  if (missingProducts.length) {
    return $t('Products that do not have this value: %products%.', {
      products: missingProducts
        .map((id) => store.productName(id, $t))
        .join(', '),
    })
  }

  if (missingValues.length) {
    const optionId = rule?.optionGroupId ?? row.groupId

    return $t('Kit values for which a product has no combination: %values%.', {
      values: missingValues
        .map((id) => store.attributeName(optionId, id))
        .join(', '),
    })
  }

  return !rule && !row.inKit && row.ambiguous
    ? $t(
        'The kit has no option for this attribute and a product has several values: without a choice, its combination may not be found.',
      )
    : ''
}

const withoutMatch = (row) =>
  row.matches.filter((match) => match.attributeId === null).length

// A value already chosen stays in the list, even when the products do not have it any more.
const choices = (row, chosen) =>
  chosen === null || row.attributeIds.includes(chosen)
    ? row.values
    : [
        ...row.values,
        {
          id: chosen,
          name:
            row.state === 'used'
              ? $t('%value% (not in the products)', {
                  value: store.attributeName(row.groupId, chosen),
                })
              : store.attributeName(row.groupId, chosen),
        },
      ]

const change = ({ groupId }, rule) => {
  props.line.mapping = changeRule(
    props.line.mapping,
    groupId,
    rule && { componentGroupId: groupId, ...rule },
  )
}

const root = ref(null)

const choose = async (row, select) => {
  const [type, id] = select.value.split(':')

  if (type === 'auto') {
    change(row, null)
  } else if (type === 'fixed') {
    change(row, { type, attributeId: Number(id) })
  } else {
    const optionGroupId = Number(id)

    change(row, {
      type,
      optionGroupId,
      attributeIds: matchValues(valuesOf(optionOf(optionGroupId)), row.values),
    })
  }

  // An attribute that no product uses leaves the page with its rule: with the keyboard, everything
  // would start again from the top.
  await nextTick()

  if (!select.isConnected) {
    root.value.focus()
  }
}

const match = (row, optionValueId, text) => {
  const attributeIds = { ...row.rule.attributeIds }

  if (text === '') {
    delete attributeIds[optionValueId]
  } else {
    attributeIds[optionValueId] = Number(text)
  }

  change(row, {
    type: 'option',
    optionGroupId: row.rule.optionGroupId,
    attributeIds,
  })
}
</script>

<template>
  <div ref="root" tabindex="-1">
    <fieldset v-if="rows.length" class="form-group">
      <legend>{{ $t('Attributes of the combination') }}</legend>
      <div v-for="row in rows" :key="row.groupId">
        <div class="kit-editor-add">
          <label :for="`${id}-attribute-${row.groupId}`">{{ row.name }}</label>
          <select
            :id="`${id}-attribute-${row.groupId}`"
            class="custom-select"
            :value="row.choice"
            @change="(event) => choose(row, event.target)"
          >
            <option value="auto">
              {{ row.inKit ? $t('Same value as the kit') : $t('Not chosen') }}
            </option>
            <optgroup :label="$t('Always the same value')">
              <option
                v-for="value in choices(
                  row,
                  row.rule?.type === 'fixed' ? row.rule.attributeId : null,
                )"
                :key="value.id"
                :value="`fixed:${value.id}`"
              >
                {{ value.name }}
              </option>
            </optgroup>
            <optgroup
              v-if="store.model.options.length"
              :label="$t('By an option of the kit')"
            >
              <option
                v-for="option in store.model.options"
                :key="option.attributeGroupId"
                :value="`option:${option.attributeGroupId}`"
              >
                {{
                  $t('By the option %option%', {
                    option: store.groupName(option.attributeGroupId),
                  })
                }}
              </option>
            </optgroup>
          </select>
        </div>

        <small v-if="hint(row)">{{ hint(row) }}</small>

        <template v-if="row.state === 'used' && row.matches.length">
          <div class="table-responsive">
            <table class="table kit-editor-table">
              <thead>
                <tr>
                  <th scope="col">{{ $t('Value of the kit') }}</th>
                  <th scope="col">{{ $t('Value of the product') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="value in row.matches" :key="value.id">
                  <td>{{ value.name }}</td>
                  <td>
                    <select
                      class="custom-select"
                      :value="value.attributeId ?? ''"
                      :aria-label="`${$t('Value of the product')} – ${name}, ${row.name}, ${value.name}`"
                      @change="
                        (event) => match(row, value.id, event.target.value)
                      "
                    >
                      <option value="">{{ $t('No value') }}</option>
                      <option
                        v-for="choice in choices(row, value.attributeId)"
                        :key="choice.id"
                        :value="choice.id"
                      >
                        {{ choice.name }}
                      </option>
                    </select>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <small role="status">{{
            withoutMatch(row)
              ? $t(
                  'Kit values without a match: %empty% of %count%. A match can be missing only when the kit does not need this line in that case.',
                  { empty: withoutMatch(row), count: row.matches.length },
                )
              : $t('Every kit value has a match.')
          }}</small>
        </template>
      </div>
    </fieldset>
  </div>
</template>
