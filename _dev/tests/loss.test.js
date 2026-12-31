import assert from 'node:assert/strict'
import { test } from 'node:test'
import { describeLoss } from '../src/js/admin/model/form/loss.js'

const posts = { code: 'posts', label: 'Posts' }
const plates = { code: 'plates', label: 'Plates' }
const all = [posts, plates]
const $t = (text, values) =>
  Object.entries(values).reduce(
    (result, [name, value]) => result.replace(`%${name}%`, value),
    text,
  )

test('nothing is asked when nothing is lost', () => {
  assert.equal(describeLoss({}, all, $t), '')
  assert.equal(
    describeLoss({ tables: [{ line: posts, lost: 0 }] }, all, $t),
    '',
  )
})

test('one sentence for each kind of loss, and each line once', () => {
  assert.equal(
    describeLoss(
      {
        tables: [
          { line: posts, lost: 2 },
          { line: plates, lost: 0 },
        ],
        mappings: [{ line: posts, lost: 1 }],
        conditions: [{ line: plates, effect: 'never' }],
        exclusions: [
          { number: 1, condition: null },
          { number: 2, condition: { groups: [] } },
          { number: 3, condition: null },
        ],
      },
      all,
      $t,
    ),
    [
      'Table rows whose product will be removed: 2.',
      'Matching values that will be removed: 1.',
      'Lines: Posts.',
      'Lines that will be disabled, because their condition can no longer be true: Plates.',
      'Exclusions that will be deleted, because they would remove no combination, or all of them: Exclusion 1, Exclusion 3.',
      'Exclusions that will lose a test or a value: Exclusion 2.',
    ].join('\n'),
  )
})
