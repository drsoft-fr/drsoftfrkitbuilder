import { toRaw } from 'vue'

/**
 * Codes of the lines and of the parameters, which the formulas read. While a new code is not valid or
 * is used twice, the formulas keep the old one: they still say what they read.
 *
 * `read` (WeakMap) holds these old codes, by item.
 */

// Parser::reservedNames() (PHP): "MAX" is a valid code, "max" is not.
const FUNCTIONS = ['ceil', 'floor', 'round', 'min', 'max', 'line']

export const isLineCode = (code) => /^[A-Za-z_]\w*$/.test(code)

export const isParameterCode = (code) =>
  isLineCode(code) && !FUNCTIONS.includes(code)

const same = (one, other) => one.toLowerCase() === other.toLowerCase()
const others = (items, item) =>
  items.filter((other) => toRaw(other) !== toRaw(item))

/**
 * The code under which the formulas read an item. Null when they cannot: nobody could tell what a
 * formula reads.
 */
export function formulaCode(items, item, read, isValid) {
  // Always read: Vue follows this code, but not `read`.
  const { code } = item
  const old = read.get(toRaw(item))

  if (old !== undefined) {
    return old
  }

  return isValid(code) &&
    !others(items, item).some((other) =>
      same(read.get(toRaw(other)) ?? other.code, code),
    )
    ? code
    : null
}

/**
 * Changes the code of an item. The formulas follow with settleCodes().
 */
export function changeCode(items, item, code, read, isValid) {
  const old = formulaCode(items, item, read, isValid)

  if (old !== null) {
    read.set(toRaw(item), old)
  }

  item.code = code
}

/**
 * The codes to replace in the formulas, all at once: old => new. To call after each change of a code,
 * and after a deletion: it may have freed the code that another item waits for.
 *
 * @return {Map<string, string>}
 */
export function settleCodes(items, read, isValid) {
  let ready = items.filter(
    (item) =>
      read.has(toRaw(item)) &&
      isValid(item.code) &&
      !others(items, item).some((other) => same(other.code, item.code)),
  )
  let count

  // A code that the formulas still read for an item that waits is not free.
  do {
    count = ready.length
    ready = ready.filter(
      (item) =>
        !others(items, item).some(
          (other) =>
            !ready.includes(other) &&
            read.has(toRaw(other)) &&
            same(read.get(toRaw(other)), item.code),
        ),
    )
  } while (ready.length < count)

  const codes = new Map(ready.map((item) => [read.get(toRaw(item)), item.code]))

  ready.forEach((item) => read.delete(toRaw(item)))

  return codes
}

/**
 * @param {string} formula
 * @param {Map<string, string>} lines Codes to replace
 * @param {Map<string, string>} parameters Codes to replace
 */
export const renameInFormula = (formula, lines, parameters) =>
  // A line and a parameter can have the same code: line() tells them apart.
  formula.replace(
    /\bline\s*\(\s*([^()]*?)\s*\)|[A-Za-z_]\w*/g,
    (found, line) =>
      line === undefined
        ? (parameters.get(found) ?? found)
        : lines.has(line)
          ? `line(${lines.get(line)})`
          : found,
  )

/**
 * @param {string} pattern Reference pattern
 * @param {Map<string, string>} parameters Codes to replace
 */
export const renameInReference = (pattern, parameters) =>
  pattern.replace(/\{param:([^{}]*)\}/g, (token, code) =>
    parameters.has(code) ? `{param:${parameters.get(code)}}` : token,
  )
