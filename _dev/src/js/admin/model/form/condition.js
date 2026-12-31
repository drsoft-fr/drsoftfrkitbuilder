import { choices, countRows, valuesOf } from './table.js'

/**
 * Condition of a line, or exclusion: groups of tests on the options of the kit. It is true when all
 * the tests of at least one group pass, like Condition.php. A line without condition is always used.
 *
 * A test without value is not finished: the server does not accept it (see readFields in the store).
 */

const passes = ({ attributeGroupId, operator, attributeIds }, choice) =>
  attributeIds.includes(choice[attributeGroupId]) !==
  (operator === 'not_equals')

const matches = ({ groups }, choice) =>
  groups.some((tests) => tests.every((test) => passes(test, choice)))

const hasValue = (test) => test.attributeIds.length > 0

export const isFinished = ({ groups }) => groups.flat().every(hasValue)

/**
 * Whether the kit has all the options and values that the condition reads.
 */
export const isInKit = ({ groups }, options) =>
  groups
    .flat()
    .every(
      ({ attributeGroupId, attributeIds }) =>
        options.some(
          (option) => option.attributeGroupId === attributeGroupId,
        ) &&
        attributeIds.every((id) =>
          valuesOf(options, attributeGroupId).includes(id),
        ),
    )

/**
 * Whether the condition can be true for a combination of these options. The options do not depend on
 * each other: a group can pass when each option has a value that passes its own tests. A test that is
 * not finished says nothing yet.
 */
const canMatch = ({ groups }, options) =>
  groups.some((tests) =>
    tests.every(({ attributeGroupId }) => {
      const own = tests.filter(
        (test) => test.attributeGroupId === attributeGroupId && hasValue(test),
      )

      return (
        !own.length ||
        valuesOf(options, attributeGroupId).some((id) =>
          own.every((test) => passes(test, { [attributeGroupId]: id })),
        )
      )
    }),
  )

/**
 * A new test, on the first option that these tests do not use yet.
 */
export const newTest = (options, tests = []) => ({
  attributeGroupId: (
    options.find(
      (option) =>
        !tests.some(
          (test) => test.attributeGroupId === option.attributeGroupId,
        ),
    ) ?? options[0]
  ).attributeGroupId,
  operator: 'equals',
  attributeIds: [],
})

/**
 * The test with another operator. Only "in" takes several values: one of them is not chosen at random.
 */
export const changeOperator = (test, operator) => ({
  ...test,
  operator,
  attributeIds:
    operator === 'in' || test.attributeIds.length === 1
      ? test.attributeIds
      : [],
})

/**
 * The options that the condition reads and that the kit has.
 */
function readOptions({ groups }, options) {
  const used = new Set(groups.flat().map((test) => test.attributeGroupId))

  return options
    .map((option) => option.attributeGroupId)
    .filter((id) => used.has(id))
}

/**
 * Part of the combinations of the kit for which the condition is true, from 0 to 1. Only the options
 * that the condition reads are combined: the others do not change this part.
 */
export function matchingPart(condition, options) {
  const cases = choices(readOptions(condition, options), options)

  return (
    cases.filter((choice) => matches(condition, choice)).length / cases.length
  )
}

/**
 * What a test becomes: itself, with fewer values, or true or false when its answer is always the same.
 */
function changeTest(test, before, after) {
  const find = (options) =>
    options.find((option) => option.attributeGroupId === test.attributeGroupId)
  const old = find(before)
  const option = find(after)

  // Already unknown before this change, or not finished: the page shows it, the person decides.
  if (!old || !hasValue(test)) {
    return test
  }

  // The combinations that stay are those of the default value (specification §7.3).
  if (!option?.values.length) {
    return passes(test, { [old.attributeGroupId]: old.defaultAttributeId })
  }

  const has = ({ values }, id) =>
    values.some((value) => value.attributeId === id)
  const attributeIds = test.attributeIds.filter(
    (id) => has(option, id) || !has(old, id),
  )

  if (attributeIds.length === test.attributeIds.length) {
    return test
  }

  return attributeIds.length
    ? { ...test, attributeIds }
    : test.operator === 'not_equals'
}

/**
 * The condition when the options of the model change: one of them, or one of their values, is deleted.
 *
 * @return {Object|boolean} True or false when its answer is now the same for every combination
 */
export function changeCondition(condition, before, after) {
  const groups = condition.groups
    .map((tests) => tests.map((test) => changeTest(test, before, after)))
    .filter((tests) => !tests.includes(false))
    .map((tests) => tests.filter((test) => test !== true))

  if (!groups.length) {
    return false
  }

  if (groups.some((tests) => !tests.length)) {
    return true
  }

  // "Is not A" can no longer be true once A is the only value left, and does not name the deleted one.
  return canMatch(condition, before) && !canMatch({ groups }, after)
    ? false
    : { ...condition, groups }
}

/**
 * What the conditions of the lines become when the options change. Only the lines that change.
 *
 * - `effect`: "changed", "always" (the condition is not needed any more), or "never": the line is
 *   disabled and keeps its condition. Without it, the line would be in every kit.
 *
 * @return {{line: Object, effect: string, condition: Object|null, active: boolean}[]}
 */
export const changeConditions = (lines, before, after) =>
  lines
    .filter((line) => line.condition)
    .map((line) => {
      const { active } = line
      const condition = changeCondition(line.condition, before, after)

      if (condition === false) {
        return {
          line,
          effect: 'never',
          condition: line.condition,
          active: false,
        }
      }

      return condition === true
        ? { line, effect: 'always', condition: null, active }
        : { line, effect: 'changed', condition, active }
    })
    .filter(
      ({ line, condition, active }) =>
        active !== line.active ||
        JSON.stringify(condition) !== JSON.stringify(line.condition),
    )

/**
 * One exclusion that removes what any of these removes.
 */
export const joinConditions = (conditions) => ({
  groups: conditions.flatMap(({ groups }) => groups),
})

/**
 * A finished condition that is never true, or null when no option has a value.
 */
export function neverTrue(options) {
  const option = options.find(({ values }) => values.length > 0)

  if (!option) {
    return null
  }

  const test = {
    attributeGroupId: option.attributeGroupId,
    attributeIds: [option.values[0].attributeId],
  }

  return {
    groups: [
      [
        { ...test, operator: 'equals' },
        { ...test, operator: 'not_equals' },
      ],
    ],
  }
}

/**
 * What the exclusions become when the options change. Only those that change.
 *
 * @param {number} limit Most combinations of a kit: above it, the server refuses the options
 *
 * @return {{exclusion: Object, number: number, condition: Object|null}[]} `number`: from 1, as shown.
 *   `condition` is null when the exclusion would now remove nothing, or everything: it is deleted.
 */
export function changeExclusions(exclusions, before, after, limit) {
  const removesAll = (condition, options) =>
    isFinished(condition) &&
    countRows(readOptions(condition, options), options) <= limit &&
    matchingPart(condition, options) === 1

  return exclusions
    .map((exclusion, index) => {
      const condition = changeCondition(exclusion, before, after)
      const useless =
        typeof condition === 'boolean' ||
        (removesAll(condition, after) && !removesAll(exclusion, before))

      return {
        exclusion,
        number: index + 1,
        condition: useless ? null : condition,
      }
    })
    .filter(
      ({ exclusion, condition }) =>
        JSON.stringify(condition) !== JSON.stringify(exclusion),
    )
}
