import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  changeCode,
  formulaCode,
  isLineCode,
  isParameterCode,
  renameInFormula,
  renameInReference,
  settleCodes,
} from '../src/js/admin/model/form/codes.js'

const NONE = new Map()

/**
 * Changes the codes one after the other, and gives the formula at the end. A change without code is a
 * deletion.
 */
const change = (isValid, codes, formula, ...changes) => {
  const all = codes.map((code) => ({ code }))
  const read = new WeakMap()
  let items = all

  return changes.reduce((text, [index, code]) => {
    if (code === undefined) {
      items = items.filter((item) => item !== all[index])
    } else {
      changeCode(items, all[index], code, read, isValid)
    }

    const settled = settleCodes(items, read, isValid)

    return isValid === isLineCode
      ? renameInFormula(text, settled, NONE)
      : renameInFormula(text, NONE, settled)
  }, formula)
}
const parameters = (...values) => change(isParameterCode, ...values)
const lines = (...values) => change(isLineCode, ...values)

test('the formulas follow the new code of a parameter', () => {
  assert.equal(
    parameters(['LENGTH', 'W'], 'ceil(LENGTH / W) + LENGTH_2', [0, 'L']),
    'ceil(L / W) + LENGTH_2',
  )
  // The case of a code counts in a formula.
  assert.equal(parameters(['MAX'], 'max(MAX, 2)', [0, 'Max']), 'max(Max, 2)')
})

test('the formulas follow the new code of a line', () => {
  assert.equal(
    lines(['posts'], 'line(posts) + line ( posts ) * 2', [0, 'poles']),
    'line(poles) + line(poles) * 2',
  )
  assert.equal(
    lines(['posts'], 'line(posts_2) + posts + inline(posts)', [0, 'poles']),
    'line(posts_2) + posts + inline(posts)',
  )
})

test('a line and a parameter can have the same code', () => {
  assert.equal(
    parameters(['a'], 'line(a) + line ( a ) * a', [0, 'b']),
    'line(a) + line ( a ) * b',
  )
  assert.equal(lines(['a'], 'line(a) * a', [0, 'b']), 'line(b) * a')
})

test('the formulas wait until a wrong code is corrected', () => {
  for (const wrong of ['2', 'a-b', 'été', 'my L', 'a)b', '$&', 'W', 'w']) {
    assert.equal(parameters(['L', 'W'], 'L / W', [0, wrong]), 'L / W')
    assert.equal(
      parameters(['L', 'W'], 'L / W', [0, wrong], [0, 'X']),
      'X / W',
    )
    assert.equal(
      lines(['L', 'W'], 'line(L) + line(W)', [0, wrong], [0, 'X']),
      'line(X) + line(W)',
    )
  }

  // The name of a function: refused for a parameter, accepted for a line.
  assert.equal(parameters(['L'], 'L', [0, 'max']), 'L')
  assert.equal(lines(['L'], 'line(L)', [0, 'max']), 'line(max)')
})

test('a new item does not take the formulas of another one', () => {
  assert.equal(parameters(['L', ''], 'L', [1, 'L'], [1, 'X']), 'L')
  assert.equal(lines(['L', ''], 'line(L)', [1, 'L'], [1, 'X']), 'line(L)')
  // The formulas still read "L" for the first one, which waits for a valid code.
  assert.equal(
    parameters(['L', ''], 'L', [0, '2'], [1, 'L'], [1, 'N'], [0, 'X']),
    'X',
  )
  assert.equal(parameters(['a', 'b', ''], 'a-b', [2, 'a-b'], [2, 'X']), 'a-b')
})

test('two items can exchange their codes', () => {
  assert.equal(parameters(['A', 'B'], 'A - B', [0, 'B'], [1, 'A']), 'B - A')
  assert.equal(parameters(['A', 'B'], 'A - B', [0, 'B'], [1, 'C']), 'B - C')
  assert.equal(
    parameters(['A', 'B'], 'A - B', [0, '2'], [1, 'A'], [0, 'C']),
    'C - A',
  )
  assert.equal(
    lines(['a', 'b'], 'line(a) + line(b) * 2', [0, 'b'], [1, 'a']),
    'line(b) + line(a) * 2',
  )
})

test('deleting the item that had the code ends the change', () => {
  assert.equal(parameters(['A', 'B'], 'A / 2', [0, 'B'], [1]), 'B / 2')
  assert.equal(lines(['a', 'b'], 'line(a)', [0, 'b'], [1]), 'line(b)')
})

test('the lists offer the code that the formulas read', () => {
  const items = [{ code: 'L' }, { code: 'W' }, { code: '' }]
  const read = new WeakMap()
  const offered = () =>
    items.map((item) => formulaCode(items, item, read, isParameterCode))

  assert.deepEqual(offered(), ['L', 'W', null])
  changeCode(items, items[0], '2', read, isParameterCode)
  assert.deepEqual(offered(), ['L', 'W', null])
  changeCode(items, items[2], 'max', read, isParameterCode)
  assert.deepEqual(offered(), ['L', 'W', null])
})

test('the reference pattern follows too', () => {
  assert.equal(
    renameInReference('{option:1}-{param:L}-{param:L2}', new Map([['L', 'X']])),
    '{option:1}-{param:X}-{param:L2}',
  )
})
