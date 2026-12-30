import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  readQuantity,
  writeQuantity,
} from '../src/js/admin/model/form/quantity.js'
import {
  readDecimal,
  suggestCode,
  suggestLineCode,
} from '../src/js/admin/model/form/utils.js'

test('the guided forms read what they write', () => {
  for (const formula of [
    '12',
    'line(posts)',
    'line(posts) * 2 + 1',
    'line(posts) * 0.5 - 3',
    'ceil(LENGTH / WIDTH)',
  ]) {
    const quantity = readQuantity(formula)

    assert.notEqual(quantity.form, 'free')
    assert.equal(writeQuantity(quantity), formula)
  }
})

test('any other formula is free', () => {
  for (const formula of [
    '',
    'max(line(a), 2)',
    'line(a) + line(b)',
    'ceil(LENGTH / 2.5)',
    '2 * line(a)',
    'line(my posts)',
  ]) {
    assert.deepEqual(readQuantity(formula), { form: 'free', text: formula })
  }
})

test('an incomplete guided form gives an empty formula', () => {
  assert.equal(writeQuantity({ form: 'fixed', number: '1.5' }), '')
  assert.equal(
    writeQuantity({ form: 'line', line: '', factor: '1', extra: '0' }),
    '',
  )
  assert.equal(
    writeQuantity({ form: 'line', line: 'a', factor: '-1', extra: '0' }),
    '',
  )
  assert.equal(
    writeQuantity({ form: 'ratio', dividend: 'LENGTH', divisor: '' }),
    '',
  )
})

test('numbers typed on a French keyboard', () => {
  assert.equal(readDecimal(' 2,5 '), '2.5')
  assert.equal(readDecimal('2,5,1'), null)
  assert.equal(
    writeQuantity({ form: 'line', line: 'a', factor: '0,5', extra: '-1' }),
    'line(a) * 0.5 - 1',
  )
})

test('suggested codes are free, whatever the case', () => {
  assert.equal(suggestCode('Gris clair', []), 'GRISCLAI')
  assert.equal(suggestCode('Gris', ['gris', 'GRIS-2']), 'GRIS-3')
  assert.equal(suggestLineCode("Poteaux d'angle", []), 'poteaux_d_angle')
  assert.equal(suggestLineCode('Poteaux', ['POTEAUX']), 'poteaux_2')
  assert.equal(suggestLineCode('25', []), 'line')
})
