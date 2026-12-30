import { toRaw } from 'vue'

/**
 * Moves an item of a list by one place, up (-1) or down (1).
 */
export function move(list, index, step) {
  const target = index + step

  if (target >= 0 && target < list.length) {
    list.splice(target, 0, ...list.splice(index, 1))
  }
}

/**
 * The code, with a number after it when it is already taken. Case does not matter.
 */
function freeCode(base, separator, used) {
  const taken = new Set(used.map((code) => code.toLowerCase()))
  let code = base

  for (let number = 2; taken.has(code.toLowerCase()); number++) {
    code = `${base}${separator}${number}`
  }

  return code
}

/**
 * Proposes a code for the references, e.g. "Gris clair" gives "GRISCLAI". The user can change it.
 *
 * @param {string} name
 * @param {string[]} used Codes already taken; case does not matter
 */
export function suggestCode(name, used) {
  const base =
    name
      .normalize('NFD')
      .replace(/[^A-Za-z0-9]/g, '')
      .toUpperCase()
      .slice(0, 8) || 'X'

  return freeCode(base, '-', used)
}

/**
 * "2,5" typed on a French keyboard is the number 2.5. Null when it is not a number.
 *
 * Numbers stay texts: the server computes with exact fractions, never with floats.
 */
export function readDecimal(text) {
  const number = String(text).trim().replace(',', '.')

  return /^[+-]?\d+(\.\d+)?$/.test(number) ? number : null
}

/**
 * Proposes the code of a line, e.g. "Poteaux d'angle" gives "poteaux_d_angle".
 *
 * @param {string} label
 * @param {string[]} used Codes already taken; case does not matter
 */
export function suggestLineCode(label, used) {
  const base =
    label
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '_')
      .replace(/^[_0-9]+/, '')
      .slice(0, 40)
      .replace(/_+$/, '') || 'line'

  return freeCode(base, '_', used)
}

/**
 * Message of an editor to the one that opened it, see index.js.
 */
export const SESSION_MESSAGE = 'drsoft-fr-kit-builder-session'

export const describeProduct = ({ name, reference, active }, $t) =>
  [name, reference && `(${reference})`, !active && `– ${$t('disabled')}`]
    .filter(Boolean)
    .join(' ')

const keys = new WeakMap()
let lastKey = 0

/**
 * Key of an item that has no ID, for v-for: it follows the item when the order changes.
 */
export function itemKey(item) {
  const raw = toRaw(item)

  if (!keys.has(raw)) {
    keys.set(raw, ++lastKey)
  }

  return keys.get(raw)
}

const lineName = (line) => line.label || line.code

/**
 * Names of these lines. The code is added when another line of the model has the same label.
 */
export const lineNames = (lines, all) =>
  lines.map((line) =>
    all.some((other) => other !== line && lineName(other) === lineName(line))
      ? `${lineName(line)} (${line.code})`
      : lineName(line),
  )
