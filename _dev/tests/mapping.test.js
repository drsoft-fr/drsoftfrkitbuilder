import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  changeMappings,
  changeRule,
  matchValues,
  readMapping,
} from '../src/js/admin/model/form/mapping.js'

const groups = [
  { id: 2, attributes: [{ id: 22 }, { id: 21 }] },
  { id: 1, attributes: [{ id: 11 }, { id: 12 }] },
  { id: 5, attributes: [{ id: 51 }] },
]
const combination = (id, attributeIds) => ({ id, name: `#${id}`, attributeIds })
const products = {
  100: {
    combinations: [
      combination(1, { 1: 11, 2: 21 }),
      combination(2, { 1: 11, 2: 22 }),
    ],
  },
  200: { combinations: [combination(3, { 1: 12 })] },
  // PHP gives an empty list for a combination without attribute.
  300: { combinations: [combination(4, [])] },
}
const fixed = (productId, combinationId = null) => ({
  type: 'fixed',
  productId,
  combinationId,
})
const read = (resolver, mapping = []) =>
  readMapping({ resolver, mapping }, products, groups)
const always = (componentGroupId, attributeId) => ({
  componentGroupId,
  type: 'fixed',
  attributeId,
})
const byOption = (componentGroupId, optionGroupId, attributeIds) => ({
  componentGroupId,
  type: 'option',
  optionGroupId,
  attributeIds,
})

test('the attributes of a product, in the order of the shop', () => {
  assert.deepEqual(read(fixed(100)), [
    { groupId: 2, rule: null, attributeIds: [22, 21], ambiguous: true },
    { groupId: 1, rule: null, attributeIds: [11], ambiguous: false },
  ])
})

test('nothing to choose without attribute, or with an imposed combination', () => {
  assert.deepEqual(read({ type: 'none' }), [])
  assert.deepEqual(read(fixed(100, 1)), [])
  assert.deepEqual(read(fixed(300)), [])
  assert.deepEqual(read(fixed(999)), [])
})

test('the products of a table are read together', () => {
  const cell = (productId, combinationId = null) => ({
    attributeIds: {},
    productId,
    combinationId,
  })
  const table = (...cells) => ({ type: 'table', attributeGroupIds: [], cells })

  assert.deepEqual(read(table(cell(200), cell(100), cell(100))), [
    { groupId: 2, rule: null, attributeIds: [22, 21], ambiguous: true },
    // Two values, but each product has only one.
    { groupId: 1, rule: null, attributeIds: [11, 12], ambiguous: false },
  ])
  assert.deepEqual(
    read(table(cell(200), cell(100, 1))).map((row) => row.groupId),
    [1],
  )
})

test('a rule that the products no longer use stays visible', () => {
  const rule = always(5, 51)

  assert.deepEqual(read(fixed(200), [rule]), [
    { groupId: 1, rule: null, attributeIds: [12], ambiguous: false },
    { groupId: 5, rule, attributeIds: [], ambiguous: false },
  ])
  // An attribute deleted from the shop comes last.
  assert.deepEqual(
    read(fixed(200), [always(9, 91)]).map((row) => row.groupId),
    [1, 9],
  )
})

test('a rule is added, replaced in its place and removed', () => {
  const mapping = [always(1, 11), always(2, 21)]

  assert.deepEqual(changeRule(mapping, 5, always(5, 51)), [
    ...mapping,
    always(5, 51),
  ])
  assert.deepEqual(changeRule(mapping, 1, byOption(1, 2, {})), [
    byOption(1, 2, {}),
    always(2, 21),
  ])
  assert.deepEqual(changeRule(mapping, 1, null), [always(2, 21)])
  assert.deepEqual(changeRule(mapping, 5, null), mapping)
})

test('the values with the same name are matched', () => {
  assert.deepEqual(
    matchValues(
      [
        { id: 1, name: 'Gris' },
        { id: 2, name: 'Vert ' },
        { id: 3, name: 'Noir' },
        { id: 4, name: 'Bleu' },
      ],
      [
        { id: 12, name: 'vert' },
        { id: 11, name: 'Gris' },
        // The same value comes before the same name.
        { id: 14, name: 'Bleu' },
        { id: 4, name: 'Bleu' },
      ],
    ),
    { 1: 11, 2: 12, 4: 4 },
  )
})

test('the mappings follow a deleted option or value', () => {
  const option = (attributeGroupId, ...ids) => ({
    attributeGroupId,
    values: ids.map((attributeId) => ({ attributeId })),
  })
  const lines = [
    { mapping: [] },
    { mapping: [always(5, 51)] },
    { mapping: [always(5, 51), byOption(6, 2, { 21: 61, 22: 62 })] },
    { mapping: [byOption(6, 1, { 11: 61 })] },
  ]
  const change = (...options) =>
    changeMappings(lines, options).map(({ line, mapping, lost }) => [
      lines.indexOf(line),
      mapping,
      lost,
    ])

  assert.deepEqual(change(option(2, 22), option(1, 11)), [
    [2, [always(5, 51), byOption(6, 2, { 22: 62 })], 1],
    [3, lines[3].mapping, 0],
  ])
  assert.deepEqual(change(option(1, 11)), [
    [2, [always(5, 51)], 2],
    [3, lines[3].mapping, 0],
  ])
})
