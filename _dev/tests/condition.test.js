import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  changeCondition,
  changeConditions,
  changeExclusions,
  changeOperator,
  isFinished,
  isInKit,
  joinConditions,
  matchingPart,
  neverTrue,
  newTest,
} from '../src/js/admin/model/form/condition.js'

const option = (attributeGroupId, defaultAttributeId, ...ids) => ({
  attributeGroupId,
  defaultAttributeId,
  values: ids.map((attributeId) => ({ attributeId })),
})
const height = option(1, 11, 11, 12, 13)
const fixing = option(2, 21, 21, 22)
const slats = option(3, 31, 31, 32, 33, 34)
const options = [height, fixing, slats]

const check = (operator, attributeGroupId, ...attributeIds) => ({
  attributeGroupId,
  operator,
  attributeIds,
})
const is = (group, id) => check('equals', group, id)
const isNot = (group, id) => check('not_equals', group, id)
const isIn = (group, ...ids) => check('in', group, ...ids)
const when = (...groups) => ({ groups })
const change = (condition, ...after) =>
  changeCondition(condition, options, after)

test('part of the combinations', () => {
  assert.equal(matchingPart(when([is(2, 22)]), options), 1 / 2)
  assert.equal(matchingPart(when([isNot(3, 31)]), options), 3 / 4)
  assert.equal(matchingPart(when([isIn(1, 11, 13)]), options), 2 / 3)
  assert.equal(matchingPart(when([is(2, 22), isNot(3, 31)]), options), 3 / 8)
  assert.equal(matchingPart(when([is(2, 22)], [is(2, 21)]), options), 1)
  assert.equal(matchingPart(when([is(2, 22), is(2, 21)]), options), 0)
})

test('an option or a value that the kit does not have is never matched', () => {
  assert.equal(matchingPart(when([is(9, 91)]), options), 0)
  assert.equal(matchingPart(when([is(1, 19)]), options), 0)
})

test('a condition that reads something the kit does not have', () => {
  assert.equal(isInKit(when([is(1, 11), isIn(2, 21, 22)]), options), true)
  assert.equal(isInKit(when([is(1, 11)], [isIn(2, 21, 29)]), options), false)
  assert.equal(isInKit(when([check('equals', 9)]), options), false)
})

test('a new test uses a free option and is not finished', () => {
  assert.deepEqual(newTest(options), check('equals', 1))
  assert.deepEqual(newTest(options, [is(1, 11)]), check('equals', 2))
  assert.deepEqual(newTest([height], [is(1, 11)]), check('equals', 1))
  assert.equal(isFinished(when([is(1, 11)], [newTest(options)])), false)
  assert.equal(isFinished(when([is(1, 11)])), true)
})

test('another operator keeps the value when there is one', () => {
  assert.deepEqual(changeOperator(is(1, 11), 'not_equals'), isNot(1, 11))
  assert.deepEqual(changeOperator(is(1, 11), 'in'), isIn(1, 11))
  assert.deepEqual(changeOperator(isIn(1, 11), 'equals'), is(1, 11))
  assert.deepEqual(
    changeOperator(isIn(1, 11, 12), 'equals'),
    check('equals', 1),
  )
})

test('a deleted value leaves the condition', () => {
  const withoutBase = option(2, 21, 21)
  const withoutNone = option(3, 31, 32, 33, 34)

  assert.equal(change(when([is(2, 22)]), height, withoutBase, slats), false)
  assert.equal(change(when([isNot(3, 31)]), height, fixing, withoutNone), true)
  assert.deepEqual(
    change(when([isIn(3, 31, 32)]), height, fixing, withoutNone),
    when([isIn(3, 32)]),
  )
  // The other group, or the other test, stays.
  assert.deepEqual(
    change(
      when([is(2, 22), is(1, 11)], [is(1, 12)]),
      height,
      withoutBase,
      slats,
    ),
    when([is(1, 12)]),
  )
  assert.deepEqual(
    change(when([isNot(3, 31), is(1, 11)]), height, fixing, withoutNone),
    when([is(1, 11)]),
  )
})

test('a deleted option is read with its default value', () => {
  assert.equal(change(when([isNot(3, 31)]), height, fixing), false)
  assert.equal(change(when([is(3, 31)]), height, fixing), true)
  assert.deepEqual(
    change(when([is(3, 31), is(1, 12)]), height, fixing),
    when([is(1, 12)]),
  )
  // Deleting the last value of an option is the same.
  assert.equal(
    changeCondition(when([isNot(3, 31)]), [option(3, 31, 31)], [option(3, 31)]),
    false,
  )
})

test('a condition that no value left can pass is never true', () => {
  const withoutPlates = option(2, 21, 21)
  const small = option(1, 11, 11, 12)

  // "Is not on the ground" says the same as "is on plates".
  assert.equal(
    change(when([isNot(2, 21)]), height, withoutPlates, slats),
    false,
  )
  assert.equal(
    change(when([isNot(1, 11), isNot(1, 12)]), small, fixing, slats),
    false,
  )
  // Another case can still be true.
  assert.deepEqual(
    change(when([isNot(2, 21)], [is(1, 12)]), height, withoutPlates, slats),
    when([isNot(2, 21)], [is(1, 12)]),
  )
  // Never true before: the page says it already, the deletion changes nothing.
  assert.deepEqual(
    change(when([is(1, 11), is(1, 12)]), height, withoutPlates, slats),
    when([is(1, 11), is(1, 12)]),
  )
})

test('a test that is not finished has no answer yet', () => {
  const condition = when([is(1, 11), check('equals', 3)])

  assert.deepEqual(change(condition, height, fixing), condition)
  assert.deepEqual(
    change(when([check('not_equals', 3)]), height, fixing),
    when([check('not_equals', 3)]),
  )
})

test('only the lines that change are given', () => {
  const line = (condition, active = true) => ({ condition, active })
  const always = line(null)
  const other = line(when([is(1, 11)]))
  const plates = line(when([is(2, 22)]))
  const ground = line(when([is(2, 21)]))
  const disabled = line(when([is(2, 22)]), false)

  assert.deepEqual(
    changeConditions([always, other, plates, ground, disabled], options, [
      height,
      slats,
    ]),
    [
      // The condition stays: enabled again, the line must not be in every kit.
      {
        line: plates,
        effect: 'never',
        condition: plates.condition,
        active: false,
      },
      { line: ground, effect: 'always', condition: null, active: true },
    ],
  )
})

test('a test that was already unknown is left as it is', () => {
  const condition = when([is(9, 91), isIn(1, 12, 19)])

  assert.deepEqual(change(condition, option(1, 11, 11, 13), fixing, slats), {
    groups: [[is(9, 91), isIn(1, 19)]],
  })
})

test('the exclusions follow a deleted option or value', () => {
  const exclusions = [
    when([is(2, 22), is(3, 31)]),
    when([is(2, 22)]),
    when([is(2, 21), is(1, 13)]),
    when([isIn(3, 32, 33)]),
  ]
  const result = (...after) =>
    changeExclusions(exclusions, options, after, 5000).map(
      ({ number, condition }) => [number, condition],
    )

  assert.deepEqual(result(height, option(2, 21, 21), slats), [
    [1, null],
    [2, null],
  ])
  // Fixing is read with its default value, 21.
  assert.deepEqual(result(height, slats), [
    [1, null],
    [2, null],
    [3, when([is(1, 13)])],
  ])
  assert.deepEqual(result(height, fixing, option(3, 31, 31, 33, 34)), [
    [4, when([isIn(3, 33)])],
  ])
  assert.deepEqual(result(height, fixing, slats), [])
})

test('an exclusion that would remove everything is deleted', () => {
  const ground = when([is(2, 21)])
  const onlyGround = option(2, 21, 21)
  const change = (exclusion, limit = 5000) =>
    changeExclusions([exclusion], [height, fixing], [height, onlyGround], limit)

  assert.deepEqual(change(ground), [
    { exclusion: ground, number: 1, condition: null },
  ])
  assert.deepEqual(change(when([is(2, 21), is(1, 11)])), [])
  // Too many combinations to count them, or a test that is not finished.
  assert.deepEqual(change(ground, 0), [])
  assert.deepEqual(change(when([check('not_equals', 2)])), [])
})

test('joined exclusions count a combination once', () => {
  const joined = joinConditions([when([is(2, 22)]), when([is(1, 11)])])

  assert.equal(matchingPart(joined, options), 4 / 6)
  assert.equal(matchingPart(joinConditions([]), options), 0)
})

test('a condition that is never true', () => {
  assert.equal(matchingPart(neverTrue(options), options), 0)
  assert.equal(isFinished(neverTrue(options)), true)
  assert.equal(neverTrue([option(1, null)]), null)
})
