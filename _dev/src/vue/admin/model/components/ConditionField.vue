<script setup>
import { inject, nextTick, ref } from 'vue'
import { changeOperator, newTest } from '@/js/admin/model/form/condition.js'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

// Groups of tests on the options of the kit: all the tests of one group must pass.
const props = defineProps({
  // Read by screen readers, to tell the conditions apart.
  name: { type: String, required: true },
})
const condition = defineModel({ type: Object, required: true })
const $t = inject('$t')
const store = useModelStore()

const operators = [
  { key: 'equals', label: $t('is') },
  { key: 'not_equals', label: $t('is not') },
  { key: 'in', label: $t('is one of') },
]

const notInKit = (value) => $t('%value% (not in the kit)', { value })

// An option or a value that the kit lost stays in the lists, or the field would look empty.
const optionsOf = ({ attributeGroupId }) => {
  const list = store.model.options.map((option) => ({
    id: option.attributeGroupId,
    name: store.groupName(option.attributeGroupId),
  }))

  return list.some(({ id }) => id === attributeGroupId)
    ? list
    : [
        ...list,
        {
          id: attributeGroupId,
          name: notInKit(store.groupName(attributeGroupId)),
        },
      ]
}

const valuesOf = ({ attributeGroupId, attributeIds }) => {
  const ids =
    store.model.options
      .find((option) => option.attributeGroupId === attributeGroupId)
      ?.values.map((value) => value.attributeId) ?? []
  const nameOf = (id) => store.attributeName(attributeGroupId, id)

  return [
    ...ids.map((id) => ({ id, name: nameOf(id) })),
    ...attributeIds
      .filter((id) => !ids.includes(id))
      .map((id) => ({ id, name: notInKit(nameOf(id)) })),
  ]
}

const changeGroup = (index, tests) => {
  condition.value = {
    ...condition.value,
    // A group without test would always be true.
    groups: condition.value.groups.flatMap((group, row) =>
      row !== index ? [group] : tests.length ? [tests] : [],
    ),
  }
}

const changeTest = (index, row, test) =>
  changeGroup(
    index,
    condition.value.groups[index].map((other, place) =>
      place === row ? test : other,
    ),
  )

const toggleValue = (index, row, test, id, checked) =>
  changeTest(index, row, {
    ...test,
    // In the order of the kit: ticked again, a value comes back at the same place.
    attributeIds: valuesOf(test)
      .map((value) => value.id)
      .filter((other) =>
        other === id ? checked : test.attributeIds.includes(other),
      ),
  })

const addTest = (index) => {
  const tests = condition.value.groups[index]

  changeGroup(index, [...tests, newTest(store.model.options, tests)])
}

const addGroup = () => {
  condition.value = {
    ...condition.value,
    groups: [...condition.value.groups, [newTest(store.model.options)]],
  }
}

const root = ref(null)

// The button leaves the page: with the keyboard, everything would start again from the top.
const removeTest = async (index, row) => {
  changeGroup(
    index,
    condition.value.groups[index].filter((_, other) => other !== row),
  )
  await nextTick()
  root.value.focus()
}

const labelOf = (text, index, row) =>
  `${text} – ${props.name}, ${index + 1}.${row + 1}`
</script>

<template>
  <div ref="root" role="group" tabindex="-1" :aria-label="name">
    <template v-for="(tests, index) in condition.groups" :key="index">
      <p v-if="index > 0" class="kit-editor-or">{{ $t('or') }}</p>
      <div class="kit-editor-case">
        <div v-for="(test, row) in tests" :key="row" class="kit-editor-add">
          <span v-if="row > 0">{{ $t('and') }}</span>
          <select
            class="custom-select"
            :value="test.attributeGroupId"
            :aria-label="labelOf($t('Option of the kit'), index, row)"
            @change="
              (event) =>
                changeTest(index, row, {
                  ...test,
                  attributeGroupId: Number(event.target.value),
                  attributeIds: [],
                })
            "
          >
            <option
              v-for="option in optionsOf(test)"
              :key="option.id"
              :value="option.id"
            >
              {{ option.name }}
            </option>
          </select>
          <select
            class="custom-select"
            :value="test.operator"
            :aria-label="labelOf($t('Comparison'), index, row)"
            @change="
              (event) =>
                changeTest(index, row, changeOperator(test, event.target.value))
            "
          >
            <option
              v-for="operator in operators"
              :key="operator.key"
              :value="operator.key"
            >
              {{ operator.label }}
            </option>
          </select>

          <div
            v-if="test.operator === 'in'"
            role="group"
            class="kit-editor-values"
            :aria-label="labelOf($t('Value of the kit'), index, row)"
          >
            <label
              v-for="value in valuesOf(test)"
              :key="value.id"
              class="kit-editor-check"
            >
              <input
                type="checkbox"
                :checked="test.attributeIds.includes(value.id)"
                @change="
                  (event) =>
                    toggleValue(
                      index,
                      row,
                      test,
                      value.id,
                      event.target.checked,
                    )
                "
              />
              {{ value.name }}
            </label>
          </div>
          <select
            v-else
            class="custom-select"
            :value="test.attributeIds[0] ?? ''"
            :aria-label="labelOf($t('Value of the kit'), index, row)"
            @change="
              (event) =>
                changeTest(index, row, {
                  ...test,
                  attributeIds: [Number(event.target.value)],
                })
            "
          >
            <option value="" disabled>{{ $t('Choose a value') }}</option>
            <option
              v-for="value in valuesOf(test)"
              :key="value.id"
              :value="value.id"
            >
              {{ value.name }}
            </option>
          </select>

          <!-- Never the last one: without any test, the condition would mean nothing. -->
          <div
            v-if="condition.groups.length > 1 || tests.length > 1"
            class="kit-editor-actions"
          >
            <button
              type="button"
              class="btn btn-link text-danger"
              :title="$t('Delete')"
              :aria-label="labelOf($t('Delete'), index, row)"
              @click="removeTest(index, row)"
            >
              <i class="material-icons" aria-hidden="true">close</i>
            </button>
          </div>
        </div>
        <button
          type="button"
          class="btn btn-link"
          :disabled="!store.model.options.length"
          :aria-label="`${$t('And: add a test')} – ${name}, ${index + 1}`"
          @click="addTest(index)"
        >
          {{ $t('And: add a test') }}
        </button>
      </div>
    </template>
    <button
      type="button"
      class="btn btn-link"
      :disabled="!store.model.options.length"
      :aria-label="`${$t('Or: add another case')} – ${name}`"
      @click="addGroup"
    >
      {{ $t('Or: add another case') }}
    </button>
  </div>
</template>
