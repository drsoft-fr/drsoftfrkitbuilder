import assert from 'node:assert/strict'
import { test } from 'node:test'
import { followExclusions, issueId } from '../src/js/admin/model/form/issues.js'

const issue = (number) => ({
  severity: 'error',
  tab: 'exclusions',
  line: null,
  exclusion: number,
  place: `Exclusion ${number}`,
  message: 'Unknown value',
})

test('a problem stays the same when its exclusion gets another number', () => {
  const [before] = followExclusions([issue(2)], [7, 8])
  const [after] = followExclusions([issue(1)], [8])

  assert.equal(before.exclusion, 8)
  assert.equal(issueId(before), issueId(after))
  assert.notEqual(
    issueId(before),
    issueId(followExclusions([issue(1)], [7, 8])[0]),
  )
})

test('the other problems do not change', () => {
  const other = { ...issue(null), tab: 'lines', line: 'posts' }

  assert.deepEqual(followExclusions([other], [7]), [other])
  assert.equal(issueId(other), issueId({ ...other, place: 'New label' }))
})
