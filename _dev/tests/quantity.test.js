import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  readQuantity,
  renameLine,
  writeQuantity,
} from '../src/js/admin/model/form/quantity.js'
import {
  readDecimal,
  suggestCode,
  suggestLineCode,
} from '../src/js/admin/model/form/utils.js'

test('a renamed line is renamed in the formulas that read it', () => {
  assert.equal(
    renameLine('line(posts) + line( posts ) * 2', 'posts', 'poles'),
    'line(poles) + line(poles) * 2',
  )
  // The server accepts spaces before the parenthesis.
  assert.equal(
    renameLine('line (posts) + 1', 'posts', 'poles'),
    'line(poles) + 1',
  )
  assert.equal(
    renameLine('line(posts_2) + posts + inline(posts)', 'posts', 'poles'),
    'line(posts_2) + posts + inline(posts)',
  )
})

test('correcting an invalid code repairs the formulas', () => {
  for (const wrong of ['my posts', 'été', 'a-b', 'a.b', 'a)b', '$&']) {
    const broken = renameLine('line(posts) * 2', 'posts', wrong)

    assert.equal(broken, `line(${wrong}) * 2`)
    assert.equal(renameLine(broken, wrong, 'posts'), 'line(posts) * 2')
  }
})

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

test('a formula stays in its guided form while a line code is wrong', () => {
  assert.equal(readQuantity('line(my posts) + 1').form, 'line')
  assert.equal(readQuantity('line (posts)').line, 'posts')
})

test('any other formula is free', () => {
  for (const formula of [
    '',
    'max(line(a), 2)',
    'line(a) + line(b)',
    'ceil(LENGTH / 2.5)',
    '2 * line(a)',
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
