<script setup>
import { computed, inject, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import ToggleField from '@/vue/admin/model/components/ToggleField.vue'

const CENT = '0.01'

const $t = inject('$t')
const store = useModelStore()
const settings = computed(() => store.model.settings)

const modes = [
  { key: 'none', label: $t('No rounding') },
  { key: 'cent', label: $t('To the cent') },
  { key: 'step', label: $t('To a step') },
]
const step = settings.value.priceRoundingStep
const mode = ref(step === null ? 'none' : step === CENT ? 'cent' : 'step')

const changeMode = () => {
  settings.value.priceRoundingStep = { none: null, cent: CENT, step: '' }[
    mode.value
  ]
}

// What the pattern can contain, with an example of each value.
const tokens = computed(() => [
  {
    code: '{product.reference}',
    label: $t('Product reference'),
    example: 'REF',
  },
  ...store.model.options.map((option) => ({
    code: `{option:${option.attributeGroupId}}`,
    label: store.groupName(option.attributeGroupId),
    example:
      option.values.find(
        (value) => value.attributeId === option.defaultAttributeId,
      )?.code ?? '',
  })),
  ...store.model.parameters
    .filter((parameter) => parameter.code !== '')
    .map((parameter) => ({
      code: `{param:${parameter.code}}`,
      label: parameter.label || parameter.code,
      example: parameter.defaultValue,
    })),
])

const example = computed(() =>
  tokens.value.reduce(
    (text, token) => text.replaceAll(token.code, () => token.example),
    settings.value.referencePattern,
  ),
)
</script>

<template>
  <div class="form-group">
    <label for="kit-reference-pattern">{{ $t('Reference pattern') }}</label>
    <input
      id="kit-reference-pattern"
      v-model="settings.referencePattern"
      type="text"
      class="form-control"
      aria-describedby="kit-reference-help"
    />
    <div class="kit-editor-add">
      {{ $t('Insert:') }}
      <button
        v-for="token in tokens"
        :key="token.code"
        type="button"
        class="btn btn-sm btn-outline-secondary"
        @click="settings.referencePattern += token.code"
      >
        {{ token.label }}
      </button>
    </div>
    <small id="kit-reference-help">{{
      settings.referencePattern === ''
        ? $t('Leave the pattern empty to keep the references as they are.')
        : $t('Example with the default values: %reference%', {
            reference: example,
          })
    }}</small>
  </div>

  <div class="form-group">
    <label for="kit-rounding">{{
      $t('Rounding of the kit price (tax excluded)')
    }}</label>
    <div class="kit-editor-add">
      <select
        id="kit-rounding"
        v-model="mode"
        class="custom-select"
        @change="changeMode"
      >
        <option v-for="item in modes" :key="item.key" :value="item.key">
          {{ item.label }}
        </option>
      </select>
      <input
        v-if="mode === 'step'"
        v-model="settings.priceRoundingStep"
        type="text"
        class="form-control"
        inputmode="decimal"
        :placeholder="$t('Positive decimal number, for example 0.05.')"
        :aria-label="$t('Rounding step')"
      />
    </div>
  </div>

  <div class="form-group">
    <label for="kit-untracked-stock">{{
      $t('Kit quantity when no component tracks its stock')
    }}</label>
    <input
      id="kit-untracked-stock"
      v-model="settings.untrackedStockQuantity"
      type="text"
      class="form-control kit-editor-number"
      inputmode="numeric"
    />
  </div>

  <ToggleField
    id="kit-update-dimensions"
    v-model="settings.updateDimensions"
    :label="$t('Give the kit product the largest dimensions of its components')"
  />
  <ToggleField
    id="kit-resync-cron"
    v-model="settings.resyncByCron"
    :label="
      $t(
        'Update the kits by the scheduled task (cron) when a component changes',
      )
    "
  />
  <ToggleField
    id="kit-delivery-slip"
    v-model="settings.showOnDeliverySlip"
    :label="$t('List the components on the delivery slip')"
  />
</template>
