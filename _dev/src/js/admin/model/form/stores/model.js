import { nextTick } from 'vue'
import { defineStore } from 'pinia'
import {
  changeCode,
  formulaCode,
  isLineCode,
  isParameterCode,
  renameInFormula,
  renameInReference,
  settleCodes,
} from '@/js/admin/model/form/codes.js'
import {
  changeConditions,
  changeExclusions,
  isFinished,
  matchingPart,
  neverTrue,
} from '@/js/admin/model/form/condition.js'
import {
  followExclusions,
  isError,
  issueId,
} from '@/js/admin/model/form/issues.js'
import { describeLoss } from '@/js/admin/model/form/loss.js'
import { changeMappings } from '@/js/admin/model/form/mapping.js'
import { changeTables } from '@/js/admin/model/form/table.js'
import {
  describeProduct,
  itemKey,
  readDecimal,
} from '@/js/admin/model/form/utils.js'

// Not crypto.randomUUID(): it does not exist on a shop without HTTPS.
const randomKey = () =>
  Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
    byte.toString(16).padStart(2, '0'),
  ).join('')

const send = (url, body) =>
  fetch(url, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      // PrestaShop answers a missing permission in JSON, not with a redirection.
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: JSON.stringify(body),
  })

// Codes that the formulas read, for the items whose current code cannot be used yet (codes.js).
const readLines = new WeakMap()
const readParameters = new WeakMap()
let answerQuestion = null

/**
 * `model` has the JSON form of KitModelNormalizer (PHP) and is sent back whole, with the parts that
 * no tab edits. The rules are checked by the server only.
 */
export const useModelStore = defineStore('model', {
  state: () => ({
    // Null until the first save of a new model.
    id: null,
    // Names the creation: sent twice, it makes one model. Each opening of the page has its own.
    creationKey: randomKey(),
    revision: 0,
    lockVersion: 0,
    model: null,
    // Text of the last saved version, to know whether something changed.
    saved: '',
    groups: [],
    // Products used by the lines, by ID, with their combinations.
    products: {},
    maxCombinations: 0,
    // Most products that a search gives.
    searchLimit: 0,
    urls: {},
    readOnly: true,
    saving: false,
    // { severity, text } of the last save. `signIn` when the session may have expired.
    message: null,
    // { severity, tab, line, exclusion, place, message } of each problem, up to date with what is typed.
    // `line` is a code, `exclusion` a key (itemKey).
    issues: [],
    // Those listed at the top of the page: found when the page opens or when the model is saved. The
    // corrected ones leave the list; new ones do not enter it, the page would move while typing.
    listed: [],
    listNext: true,
    // Text of the question that ConfirmDialog asks, null when there is none.
    question: null,
    // Number of the last check asked: an older one can answer later.
    checks: 0,
  }),

  getters: {
    changed: (state) => JSON.stringify(state.model) !== state.saved,

    combinations: (state) =>
      state.model.options.reduce(
        (count, option) => count * option.values.length,
        state.model.options.length > 0 ? 1 : 0,
      ),

    /**
     * Combinations for which a condition is true, before exclusions. Null when it cannot be computed
     * yet. Above the limit, the server refuses the options.
     */
    countMatching() {
      const { combinations, maxCombinations, model } = this

      return (condition) =>
        isFinished(condition) &&
        combinations > 0 &&
        combinations <= maxCombinations
          ? Math.round(matchingPart(condition, model.options) * combinations)
          : null
    },

    group: (state) => (id) => state.groups.find((group) => group.id === id),

    /**
     * What the formulas can read: { code, label }.
     */
    formulaLines: (state) =>
      state.model.lines.map((line) => ({
        code: formulaCode(state.model.lines, line, readLines, isLineCode),
        label: line.label || line.code,
      })),

    formulaParameters: (state) =>
      state.model.parameters.map((parameter) => ({
        code: formulaCode(
          state.model.parameters,
          parameter,
          readParameters,
          isParameterCode,
        ),
        label: parameter.label || parameter.code,
      })),

    issueCount: (state) => (tab) =>
      state.issues.filter((issue) => issue.tab === tab && isError(issue))
        .length,
  },

  actions: {
    open(data) {
      this.load(data)
      this.groups = data.groups
      this.products = Object.fromEntries(
        data.products.map((product) => [product.id, product]),
      )
      this.maxCombinations = data.maxCombinations
      this.searchLimit = data.searchLimit
      this.urls = data.urls
      this.readOnly = data.readOnly
      // The problems of a new model are only what is not filled in yet: they are listed by a save.
      this.listNext = data.id !== null
    },

    /**
     * Goes on with the addresses of the same page, opened again in another tab: those of this page
     * hold a token that ended with the session.
     */
    resume({ id, urls }, $t) {
      if (id !== this.id) {
        return
      }

      this.urls = urls

      if (this.message?.signIn) {
        this.message = {
          severity: 'info',
          text: $t('Your session is active again: you can save.'),
        }
      }

      this.check($t)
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

    productName(id, $t) {
      return this.products[id]
        ? describeProduct(this.products[id], $t)
        : `#${id}`
    },

    /**
     * @param {{search?: string, id?: number}} query
     *
     * @return {Promise<Array|null>} Null when the server did not answer as expected
     */
    async readProducts(query) {
      const url = new URL(this.urls.products, window.location.href)

      Object.entries(query).forEach(([name, value]) =>
        url.searchParams.set(name, value),
      )

      try {
        const response = await fetch(url, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })

        return (await response.json()).products ?? null
      } catch {
        return null
      }
    },

    /**
     * Reads the combinations of a product that a search found. The product is known at once, so that
     * its name can be shown; `failed` says that its combinations could not be read.
     */
    async loadProduct(found) {
      const { id } = found

      if (!this.products[id] || this.products[id].failed) {
        this.products[id] = { ...found, combinations: [], failed: false }
      }

      const product = (await this.readProducts({ id }))?.[0]

      if (product) {
        this.products[id] = product
      } else if (this.products[id].failed === false) {
        this.products[id].failed = true
      }
    },

    renameLine(line, code) {
      changeCode(this.model.lines, line, code, readLines, isLineCode)
      this.updateFormulas()
    },

    renameParameter(parameter, code) {
      changeCode(
        this.model.parameters,
        parameter,
        code,
        readParameters,
        isParameterCode,
      )
      this.updateFormulas()
    },

    /**
     * Carries the new codes into the formulas and the references, once they can be used. Also called
     * when a line or a parameter is deleted: its code is free.
     */
    updateFormulas() {
      const { lines, parameters, settings } = this.model
      const newLines = settleCodes(lines, readLines, isLineCode)
      const newParameters = settleCodes(
        parameters,
        readParameters,
        isParameterCode,
      )

      lines.forEach((line) => {
        line.quantityFormula = renameInFormula(
          line.quantityFormula,
          newLines,
          newParameters,
        )
      })
      settings.referencePattern = renameInReference(
        settings.referencePattern,
        newParameters,
      )
    },

    /**
     * Prepares the lines and the exclusions for the options that the model is about to have: an option
     * or a value is deleted. Asks first when products or matching values would be lost, or when a
     * condition or an exclusion changes.
     *
     * @return {Promise<boolean>} False when the user cancels: nothing has changed
     */
    async prepareRules(options, $t) {
      const tables = changeTables(this.model.lines, options)
      const mappings = changeMappings(this.model.lines, options)
      const conditions = changeConditions(
        this.model.lines,
        this.model.options,
        options,
      )

      const exclusions = changeExclusions(
        this.model.exclusions,
        this.model.options,
        options,
        this.maxCombinations,
      )
      const changes = { tables, mappings, conditions, exclusions }

      if (!(await this.confirmLoss(changes, $t))) {
        return false
      }

      tables.forEach(({ line, resolver }) => {
        line.resolver = resolver
      })
      mappings.forEach(({ line, mapping }) => {
        line.mapping = mapping
      })
      conditions.forEach(({ line, condition, active }) => {
        Object.assign(line, { condition, active })
      })
      exclusions.forEach(({ exclusion, condition }) => {
        if (condition) {
          exclusion.groups = condition.groups
        } else {
          this.model.exclusions.splice(
            this.model.exclusions.indexOf(exclusion),
            1,
          )
        }
      })

      return true
    },

    /**
     * Asks before a change that removes work, see describeLoss().
     *
     * @return {Promise<boolean>} True at once when nothing is lost
     */
    async confirmLoss(changes, $t) {
      const question = describeLoss(changes, this.model.lines, $t)

      if (question === '') {
        return true
      }

      this.question = question

      const confirmed = await new Promise((resolve) => {
        answerQuestion = resolve
      })

      // Once the dialog is closed, the focus can move again.
      await nextTick()

      return confirmed
    },

    answer(confirmed) {
      this.question = null
      answerQuestion?.(confirmed)
      answerQuestion = null
    },

    /**
     * The model to send, and the fields that its JSON form cannot hold: badly typed or not finished.
     * These fields get a valid value, so that the server can still check everything else.
     *
     * @return {{model: Object, issues: Object[], keys: number[]}} `keys`: of the exclusions sent
     */
    readFields($t) {
      const issues = []
      const keys = []
      const add = (issue) =>
        issues.push({
          severity: 'error',
          line: null,
          exclusion: null,
          ...issue,
        })
      const model = JSON.parse(JSON.stringify(this.model))
      const settings = model.settings

      model.parameters.forEach((parameter) => {
        const value = readDecimal(parameter.defaultValue)

        if (value === null) {
          add({
            tab: 'parameters',
            place: $t('Parameter %code%', { code: parameter.code }),
            message: $t('Decimal number, for example 2.5.'),
          })
        }

        parameter.defaultValue = value ?? '1'
        parameter.unit = parameter.unit?.trim() || null
      })

      model.lines.forEach((line) => {
        if (line.condition && !isFinished(line.condition)) {
          line.condition = null
          add({
            tab: 'lines',
            line: line.code,
            place: $t('Line %line%', { line: line.label || line.code }),
            message: $t('Choose a value for each test.'),
          })
        }
      })

      model.exclusions = model.exclusions.flatMap((exclusion, index) => {
        const key = itemKey(this.model.exclusions[index])
        const finished = isFinished(exclusion)

        if (!finished) {
          add({
            tab: 'exclusions',
            exclusion: key,
            place: $t('Exclusion %exclusion%', { exclusion: index + 1 }),
            message: $t('Choose a value for each test.'),
          })
        }

        // Replaced rather than left out: the server gives the number of the exclusions in its answer.
        const sent = finished ? exclusion : neverTrue(model.options)

        if (!sent) {
          return []
        }

        keys.push(key)

        return [sent]
      })

      if (settings.priceRoundingStep !== null) {
        const step = readDecimal(settings.priceRoundingStep)

        if (step === null || !(Number(step) > 0)) {
          settings.priceRoundingStep = null
          add({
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
        settings.untrackedStockQuantity = 0
        add({
          tab: 'settings',
          place: $t('Kit quantity when no component tracks its stock'),
          message: $t('Whole number, 0 or more.'),
        })
      }

      return { model, issues, keys }
    },

    /**
     * Checks what is typed, without saving. Silent when it fails: saving checks everything again.
     */
    async check($t) {
      const number = ++this.checks
      const { model, issues, keys } = this.readFields($t)
      let data = null

      try {
        const response = await send(this.urls.check, { model })

        data = await response.json()
      } catch {
        // Network failure, or the HTML of the login page.
      }

      if (number !== this.checks || !data?.success) {
        return
      }

      this.issues = [...issues, ...followExclusions(data.issues, keys)]
      this.listed = this.listNext
        ? this.issues
        : this.issues.filter((issue) =>
            this.listed.some((old) => issueId(old) === issueId(issue)),
          )
      this.listNext = false

      if (this.message?.refused && !this.listed.some(isError)) {
        this.message = null
      }
    },

    async save($t) {
      if (this.saving || this.readOnly) {
        return
      }

      const { model, issues, keys } = this.readFields($t)

      this.message = null
      // The answer of a check that is still running would be out of date.
      this.checks++

      if (issues.length > 0) {
        this.issues = this.listed = issues
        this.listNext = true
        this.check($t)
        return
      }

      this.saving = true

      try {
        const response = await send(
          this.urls.save,
          this.id === null
            ? { creationKey: this.creationKey, model }
            : { lockVersion: this.lockVersion, model },
        )
        const data = await response.json()

        if (data.success) {
          this.load(data)
          // After a creation: the page is now the editor of the model.
          this.urls = data.urls ?? this.urls
          this.readOnly = data.readOnly ?? this.readOnly
          this.issues = this.listed = []
          // The page checks the saved model again: it lists the warnings.
          this.listNext = true
        } else {
          this.issues = this.listed = followExclusions(data.issues ?? [], keys)
        }

        this.message = {
          severity: data.success ? 'success' : 'error',
          text: data.message,
          refused: Boolean(data.issues),
        }
      } catch {
        // Network failure, or the HTML of the login page.
        this.message = {
          severity: 'error',
          signIn: true,
          text: $t(
            'The server did not answer as expected and nothing confirms the save. Keep this page open: your changes are still here. Try to save again, or sign in again if your session has expired.',
          ),
        }
        // The save stopped the check that was running: the problems shown may be corrected already.
        this.check($t)
      } finally {
        this.saving = false
      }
    },
  },
})
