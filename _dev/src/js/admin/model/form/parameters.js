import { toRaw } from 'vue'

// Parser::reservedNames() (PHP): "MAX" is a valid code, "max" is not.
const FUNCTIONS = ['ceil', 'floor', 'round', 'min', 'max', 'line']

const isValid = (code) =>
  /^[A-Za-z_]\w*$/.test(code) && !FUNCTIONS.includes(code)

const same = (one, other) => one.toLowerCase() === other.toLowerCase()

/**
 * Changes the code of a parameter. While the new code is not valid or is used twice, the formulas
 * keep the old one, so that they still say which parameter they read.
 *
 * @param {Object[]} parameters
 * @param {Object} parameter One of them
 * @param {string} code
 * @param {WeakMap<Object, string>} read Codes that the formulas read instead of the current ones
 *
 * @return {Map<string, string>} Codes to replace in the formulas, all at once: old => new
 */
export function changeParameterCode(parameters, parameter, code, read) {
  const others = (one) => parameters.filter((other) => other !== one)
  const old = parameter.code

  if (
    !read.has(toRaw(parameter)) &&
    isValid(old) &&
    !others(parameter).some(
      (other) => !read.has(toRaw(other)) && same(other.code, old),
    )
  ) {
    read.set(toRaw(parameter), old)
  }

  parameter.code = code

  // The other parameters too: this change may have freed the code they wait for.
  let ready = parameters.filter(
    (one) =>
      read.has(toRaw(one)) &&
      isValid(one.code) &&
      !others(one).some((other) => same(other.code, one.code)),
  )
  let count

  // A code that the formulas still read for a parameter that waits is not free.
  do {
    count = ready.length
    ready = ready.filter(
      (one) =>
        !others(one).some(
          (other) =>
            !ready.includes(other) &&
            read.has(toRaw(other)) &&
            same(read.get(toRaw(other)), one.code),
        ),
    )
  } while (ready.length < count)

  const codes = new Map(ready.map((one) => [read.get(toRaw(one)), one.code]))

  ready.forEach((one) => read.delete(toRaw(one)))

  return codes
}

/**
 * @param {string} formula
 * @param {Map<string, string>} codes
 */
export const renameInFormula = (formula, codes) =>
  // A line can have the same code: what line() contains is left as it is.
  formula.replace(
    /\bline\s*\([^()]*\)|[A-Za-z_]\w*/g,
    (found) => codes.get(found) ?? found,
  )

/**
 * @param {string} pattern Reference pattern
 * @param {Map<string, string>} codes
 */
export const renameInReference = (pattern, codes) =>
  pattern.replace(/\{param:([^{}]*)\}/g, (token, code) =>
    codes.has(code) ? `{param:${codes.get(code)}}` : token,
  )
