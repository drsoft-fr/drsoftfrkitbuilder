<script setup>
import { computed, inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { suggestCode } from '@/js/admin/model/form/utils.js'
import ItemPicker from '@/vue/admin/model/components/ItemPicker.vue'
import RowActions from '@/vue/admin/model/components/RowActions.vue'

const props = defineProps({
  option: { type: Object, required: true },
  index: { type: Number, required: true },
})
const $t = inject('$t')
const store = useModelStore()

const name = computed(() => store.groupName(props.option.attributeGroupId))
const freeAttributes = computed(() =>
  (store.group(props.option.attributeGroupId)?.attributes ?? []).filter(
    (attribute) =>
      !props.option.values.some((value) => value.attributeId === attribute.id),
  ),
)

const attributeName = (value) =>
  store.attributeName(props.option.attributeGroupId, value.attributeId)

// The option always has a default value while it has values.
const keepDefault = () => {
  const { option } = props

  if (
    !option.values.some(
      (value) => value.attributeId === option.defaultAttributeId,
    )
  ) {
    option.defaultAttributeId = option.values[0]?.attributeId ?? null
  }
}

// The lines and the exclusions lose the table rows, the matching values and the tests of what is
// deleted.
const beforeDelete = () =>
  store.prepareRules(
    store.model.options.filter((option) => option !== props.option),
    $t,
  )

const beforeDeleteValue = (value) =>
  store.prepareRules(
    store.model.options.map((option) =>
      option === props.option
        ? { ...option, values: option.values.filter((one) => one !== value) }
        : option,
    ),
    $t,
  )

const add = (attributes) => {
  attributes.forEach((attribute) => {
    props.option.values.push({
      attributeId: attribute.id,
      code: suggestCode(
        attribute.name,
        props.option.values.map((value) => value.code),
      ),
    })
  })
  keepDefault()
}
</script>

<template>
  <section class="kit-editor-option">
    <header>
      <h3>{{ name }}</h3>
      <RowActions
        :list="store.model.options"
        :index="index"
        :name="name"
        :before-delete="beforeDelete"
      />
    </header>

    <div v-if="option.values.length" class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">{{ $t('Value') }}</th>
            <th scope="col">{{ $t('Code') }}</th>
            <th scope="col">{{ $t('Default') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(value, row) in option.values" :key="value.attributeId">
            <td>{{ attributeName(value) }}</td>
            <td>
              <input
                v-model.trim="value.code"
                type="text"
                class="form-control"
                maxlength="32"
                :aria-label="`${$t('Code')} – ${attributeName(value)}`"
              />
            </td>
            <td>
              <input
                v-model="option.defaultAttributeId"
                type="radio"
                :name="`kit-option-${option.attributeGroupId}-default`"
                :value="value.attributeId"
                :aria-label="`${$t('Default')} – ${attributeName(value)}`"
              />
            </td>
            <td>
              <RowActions
                :list="option.values"
                :index="row"
                :name="attributeName(value)"
                :before-delete="() => beforeDeleteValue(value)"
                @deleted="keepDefault"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="freeAttributes.length" class="kit-editor-add">
      <ItemPicker
        :items="freeAttributes"
        :placeholder="$t('Add a value')"
        :label="`${$t('Add a value')} – ${name}`"
        @picked="(attribute) => add([attribute])"
      />
      <button
        type="button"
        class="btn btn-outline-secondary"
        @click="add(freeAttributes)"
      >
        {{ $t('Add all the values') }}
      </button>
    </div>
  </section>
</template>
