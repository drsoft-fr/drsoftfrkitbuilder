<script setup>
import { computed, inject, ref } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'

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
  { code: '{product.reference}', label: $t('Product reference'), example: 'REF' },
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
    <InputText
      id="kit-reference-pattern"
      v-model="settings.referencePattern"
      aria-describedby="kit-reference-help"
      fluid
    />
    <div class="kit-editor-add">
      {{ $t('Insert:') }}
      <Button
        v-for="token in tokens"
        :key="token.code"
        type="button"
        severity="secondary"
        size="small"
        :label="token.label"
        @click="settings.referencePattern += token.code"
      />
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
    <label id="kit-rounding">{{
      $t('Rounding of the kit price (tax excluded)')
    }}</label>
    <div class="kit-editor-add">
      <Select
        v-model="mode"
        :options="modes"
        option-label="label"
        option-value="key"
        aria-labelledby="kit-rounding"
        @change="changeMode"
      />
      <InputText
        v-if="mode === 'step'"
        v-model="settings.priceRoundingStep"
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
    <div>
      <InputText
        id="kit-untracked-stock"
        v-model="settings.untrackedStockQuantity"
        inputmode="numeric"
      />
    </div>
  </div>

  <div class="kit-editor-switch">
    <ToggleSwitch
      v-model="settings.updateDimensions"
      input-id="kit-update-dimensions"
    />
    <label for="kit-update-dimensions">{{
      $t('Give the kit product the largest dimensions of its components')
    }}</label>
  </div>
  <div class="kit-editor-switch">
    <ToggleSwitch v-model="settings.resyncByCron" input-id="kit-resync-cron" />
    <label for="kit-resync-cron">{{
      $t('Update the kits by the scheduled task (cron) when a component changes')
    }}</label>
  </div>
  <div class="kit-editor-switch">
    <ToggleSwitch
      v-model="settings.showOnDeliverySlip"
      input-id="kit-delivery-slip"
    />
    <label for="kit-delivery-slip">{{
      $t('List the components on the delivery slip')
    }}</label>
  </div>
</template>
