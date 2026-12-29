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
  const taken = new Set(used.map((code) => code.toUpperCase()))
  let code = base

  for (let number = 2; taken.has(code); number++) {
    code = `${base}-${number}`
  }

  return code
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
