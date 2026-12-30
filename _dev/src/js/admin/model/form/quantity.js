// Relative path: the tests run without Vite and its aliases.
import { readDecimal } from './utils.js'

const FIXED = /^\s*(\d+)\s*$/
// The code can be a wrong one that is being corrected: the form must stay the same meanwhile.
const LINE =
  /^\s*line\s*\(\s*([^()]+?)\s*\)(?:\s*\*\s*(\d+(?:\.\d+)?))?(?:\s*([+-])\s*(\d+(?:\.\d+)?))?\s*$/
const RATIO = /^\s*ceil\s*\(\s*([A-Za-z_]\w*)\s*\/\s*([A-Za-z_]\w*)\s*\)\s*$/

/**
 * The guided form that can show a formula, with its values. Any other formula is "free".
 *
 * @param {string} formula
 */
export function readQuantity(formula) {
  let match = FIXED.exec(formula)

  if (match) {
    return { form: 'fixed', number: match[1] }
  }

  match = LINE.exec(formula)

  if (match) {
    return {
      form: 'line',
      line: match[1],
      factor: match[2] ?? '1',
      extra: (match[3] === '-' ? '-' : '') + (match[4] ?? '0'),
    }
  }

  match = RATIO.exec(formula)

  return match
    ? { form: 'ratio', dividend: match[1], divisor: match[2] }
    : { form: 'free', text: formula }
}

/**
 * The formula of a guided form. Empty while a value is missing or badly typed: the server then
 * says that the quantity is incomplete.
 */
export function writeQuantity({
  form,
  number,
  line,
  factor,
  extra,
  dividend,
  divisor,
  text,
}) {
  if (form === 'fixed') {
    return /^\d+$/.test(number.trim()) ? number.trim() : ''
  }

  if (form === 'line') {
    const times = readDecimal(factor)
    const plus = readDecimal(extra)

    if (!line || times === null || plus === null || times.startsWith('-')) {
      return ''
    }

    const product =
      Number(times) === 1
        ? `line(${line})`
        : `line(${line}) * ${times.replace('+', '')}`

    return Number(plus) === 0
      ? product
      : `${product} ${plus.startsWith('-') ? '-' : '+'} ${plus.replace(/^[+-]/, '')}`
  }

  if (form === 'ratio') {
    return dividend && divisor ? `ceil(${dividend} / ${divisor})` : ''
  }

  return text
}

/**
 * Formula that reads a line under its new code. The old code is searched as it is, even when it is not
 * a valid one: correcting it must repair the formulas.
 */
export function renameLine(formula, from, to) {
  const code = from.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

  return formula.replace(
    new RegExp(`\\bline\\s*\\(\\s*${code}\\s*\\)`, 'g'),
    () => `line(${to})`,
  )
}
