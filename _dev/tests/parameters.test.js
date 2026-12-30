import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  changeParameterCode,
  renameInFormula,
  renameInReference,
} from '../src/js/admin/model/form/parameters.js'

/**
 * Changes the codes one after the other, and gives the formula at the end.
 */
const change = (codes, formula, ...changes) => {
  const parameters = codes.map((code) => ({ code }))
  const read = new WeakMap()

  return changes.reduce(
    (text, [index, code]) =>
      renameInFormula(
        text,
        changeParameterCode(parameters, parameters[index], code, read),
      ),
    formula,
  )
}

test('the formulas follow the new code', () => {
  assert.equal(
    change(['LENGTH', 'W'], 'ceil(LENGTH / W) + LENGTH_2', [0, 'L']),
    'ceil(L / W) + LENGTH_2',
  )
  // The case of a code counts in a formula.
  assert.equal(change(['MAX'], 'max(MAX, 2)', [0, 'Max']), 'max(Max, 2)')
})

test('a line that has the same code is not renamed', () => {
  assert.equal(change(['a'], 'line(a) + line ( a ) * a', [0, 'b']), 'line(a) + line ( a ) * b')
})

test('a code that is not valid leaves the formulas as they are until it is corrected', () => {
  for (const wrong of ['2', 'a-b', 'été', 'max', 'W', 'w']) {
    assert.equal(change(['L', 'W'], 'L / W', [0, wrong]), 'L / W', wrong)
    assert.equal(change(['L', 'W'], 'L / W', [0, wrong], [0, 'X']), 'X / W', wrong)
  }
})

test('a new parameter does not take the formulas of another one', () => {
  assert.equal(change(['L', ''], 'L', [1, 'L'], [1, 'X']), 'L')
  assert.equal(change(['a', 'b', ''], 'a-b', [2, 'a-b'], [2, 'X']), 'a-b')
})

test('two parameters can exchange their codes', () => {
  assert.equal(change(['A', 'B'], 'A - B', [0, 'B'], [1, 'A']), 'B - A')
  assert.equal(change(['A', 'B'], 'A - B', [0, 'B'], [1, 'C']), 'B - C')
  assert.equal(change(['A', 'B'], 'A - B', [0, '2'], [1, 'A'], [0, 'C']), 'C - A')
})

test('the reference pattern follows too', () => {
  assert.equal(
    renameInReference('{option:1}-{param:L}-{param:L2}', new Map([['L', 'X']])),
    '{option:1}-{param:X}-{param:L2}',
  )
})
