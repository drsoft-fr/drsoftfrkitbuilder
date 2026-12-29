import { defineStore } from 'pinia'
import { readDecimal } from '@/js/admin/model/form/utils.js'

/**
 * `model` has the JSON form of KitModelNormalizer (PHP) and is sent back whole, with the parts that
 * no tab edits. The rules are checked by the server only.
 */
export const useModelStore = defineStore('model', {
  state: () => ({
    id: null,
    revision: 0,
    lockVersion: 0,
    model: null,
    // Text of the last saved version, to know whether something changed.
    saved: '',
    groups: [],
    maxCombinations: 0,
    urls: {},
    readOnly: true,
    saving: false,
    // { severity, text } of the last save.
    message: null,
    // { tab, place, message } of each problem.
    issues: [],
  }),

  getters: {
    changed: (state) => JSON.stringify(state.model) !== state.saved,

    combinations: (state) =>
      state.model.options.reduce(
        (count, option) => count * option.values.length,
        state.model.options.length > 0 ? 1 : 0,
      ),

    group: (state) => (id) => state.groups.find((group) => group.id === id),

    issueCount: (state) => (tab) =>
      state.issues.filter((issue) => issue.tab === tab).length,
  },

  actions: {
    open(data) {
      this.load(data)
      this.groups = data.groups
      this.maxCombinations = data.maxCombinations
      this.urls = data.urls
      this.readOnly = data.readOnly
    },

    load({ id, revision, lockVersion, model }) {
      Object.assign(this, { id, revision, lockVersion, model })
      this.saved = JSON.stringify(model)
    },

    groupName(id) {
      return this.group(id)?.name ?? `#${id}`
    },

    attributeName(groupId, id) {
      const attributes = this.group(groupId)?.attributes ?? []

      return (
        attributes.find((attribute) => attribute.id === id)?.name ?? `#${id}`
      )
    },

    /**
     * Fields that the JSON form cannot hold when they are badly typed. Corrects what it can.
     */
    readFields($t) {
      const issues = []
      const settings = this.model.settings

      this.model.parameters.forEach((parameter) => {
        const value = readDecimal(parameter.defaultValue)

        if (value === null) {
          issues.push({
            tab: 'parameters',
            place: $t('Parameter %code%', { code: parameter.code }),
            message: $t('Decimal number, for example 2.5.'),
          })
        } else {
          parameter.defaultValue = value
        }

        parameter.unit = parameter.unit?.trim() || null
      })

      if (settings.priceRoundingStep !== null) {
        const step = readDecimal(settings.priceRoundingStep)

        if (step === null || !(Number(step) > 0)) {
          issues.push({
            tab: 'settings',
            place: $t('Rounding step'),
            message: $t('Positive decimal number, for example 0.05.'),
          })
        } else {
          settings.priceRoundingStep = step
        }
      }

      const quantity = String(settings.untrackedStockQuantity).trim()

      if (/^\d{1,15}$/.test(quantity)) {
        settings.untrackedStockQuantity = Number(quantity)
      } else {
        issues.push({
          tab: 'settings',
          place: $t('Kit quantity when no component tracks its stock'),
          message: $t('Whole number, 0 or more.'),
        })
      }

      return issues
    },

    async save($t) {
      if (this.saving || this.readOnly) {
        return
      }

      this.message = null
      this.issues = this.readFields($t)

      if (this.issues.length > 0) {
        return
      }

      this.saving = true

      try {
        const response = await fetch(this.urls.save, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            // PrestaShop answers a missing permission in JSON, not with a redirection.
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({
            lockVersion: this.lockVersion,
            model: this.model,
          }),
        })
        const data = await response.json()

        if (data.success) {
          this.load(data)
        } else {
          this.issues = data.issues ?? []
        }

        this.message = {
          severity: data.success ? 'success' : 'error',
          text: data.message,
        }
      } catch {
        // Network failure, or the HTML of the login page.
        this.message = {
          severity: 'error',
          text: $t(
            'The server did not answer as expected and nothing confirms the save. Your session may have expired: keep this page open to copy your changes, then open the kit model again in another tab.',
          ),
        }
      } finally {
        this.saving = false
      }
    },
  },
})
