<script setup>
import { inject } from 'vue'
import { useModelStore } from '@/js/admin/model/form/stores/model.js'
import { itemKey } from '@/js/admin/model/form/utils.js'
import RowActions from '@/vue/admin/model/components/RowActions.vue'

const $t = inject('$t')
const store = useModelStore()

const changeCode = (parameter, event) => {
  const code = event.target.value.trim()

  if (code !== '') {
    store.renameParameter(parameter, code)
  }

  // An empty code is not accepted: the field shows the old one again.
  event.target.value = parameter.code
}

const add = () => {
  store.model.parameters.push({
    code: '',
    label: '',
    unit: null,
    defaultValue: '',
  })
}
</script>

<template>
  <p v-if="!store.model.parameters.length">
    {{
      $t(
        'No parameter yet. A parameter is a number that each kit can change, such as a length.',
      )
    }}
  </p>

  <div v-else class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">{{ $t('Code') }}</th>
          <th scope="col">{{ $t('Label') }}</th>
          <th scope="col">{{ $t('Default value') }}</th>
          <th scope="col">{{ $t('Unit') }}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(parameter, index) in store.model.parameters"
          :key="itemKey(parameter)"
        >
          <td>
            <input
              :value="parameter.code"
              type="text"
              class="form-control"
              maxlength="64"
              :aria-label="$t('Code')"
              @change="changeCode(parameter, $event)"
            />
          </td>
          <td>
            <input
              v-model="parameter.label"
              type="text"
              class="form-control"
              maxlength="255"
              :aria-label="$t('Label')"
            />
          </td>
          <td>
            <input
              v-model="parameter.defaultValue"
              type="text"
              class="form-control"
              inputmode="decimal"
              :title="$t('Decimal number, for example 2.5.')"
              :aria-label="$t('Default value')"
            />
          </td>
          <td>
            <input
              v-model="parameter.unit"
              type="text"
              class="form-control"
              maxlength="32"
              :aria-label="$t('Unit')"
            />
          </td>
          <td>
            <RowActions
              :list="store.model.parameters"
              :index="index"
              :name="parameter.code"
              @deleted="store.updateFormulas()"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <button type="button" class="btn btn-outline-secondary" @click="add">
    {{ $t('Add a parameter') }}
  </button>
</template>
