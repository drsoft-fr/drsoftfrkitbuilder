import assert from 'node:assert/strict'
import { test } from 'node:test'
import { lineNames } from '../src/js/admin/model/form/utils.js'

test('lines with the same label are told apart by their code', () => {
  const lines = [
    { label: 'Posts', code: 'posts' },
    { label: 'Posts', code: 'posts_2' },
    { label: 'Caps', code: 'caps' },
    { label: '', code: 'later' },
  ]

  assert.deepEqual(lineNames(lines, lines), [
    'Posts (posts)',
    'Posts (posts_2)',
    'Caps',
    'later',
  ])
  // The other line is not in the list, but it exists.
  assert.deepEqual(lineNames([lines[0]], lines), ['Posts (posts)'])
})
