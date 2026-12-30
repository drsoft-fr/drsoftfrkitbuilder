import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  changeTable,
  changeTables,
  countRows,
  fillRows,
  readRows,
  toFixed,
  toTable,
} from '../src/js/admin/model/form/table.js'

const option = (attributeGroupId, ...ids) => ({
  attributeGroupId,
  values: ids.map((attributeId) => ({ attributeId })),
})
const options = [option(2, 21, 22), option(1, 11, 12)]
const cell = (attributeIds, productId, combinationId = null) => ({
  attributeIds,
  productId,
  combinationId,
})
const table = (attributeGroupIds, ...cells) => ({
  type: 'table',
  attributeGroupIds,
  cells,
})

test('the rows follow the order of the options, empty ones included', () => {
  const rows = readRows(table([2, 1], cell({ 1: 12, 2: 21 }, 100)), options)

  assert.equal(countRows([2, 1], options), 4)
  assert.deepEqual(
    rows.map((row) => [row.id, row.target?.productId ?? null]),
    [
      ['21-11', null],
      ['21-12', 100],
      ['22-11', null],
      ['22-12', null],
    ],
  )
})

test('rows are filled, replaced and emptied', () => {
  let one = table([2], cell({ 2: 21 }, 100))
  const rows = readRows(one, options)

  one = fillRows(one, rows, { productId: 200, combinationId: 7 })
  assert.deepEqual(one.cells, [
    cell({ 2: 21 }, 200, 7),
    cell({ 2: 22 }, 200, 7),
  ])
  assert.deepEqual(fillRows(one, [rows[0]], null).cells, [
    cell({ 2: 22 }, 200, 7),
  ])
})

test('an added option keeps the products', () => {
  const { table: next, lost } = changeTable(
    table([1], cell({ 1: 11 }, 100, 7)),
    [1, 2],
    options,
  )

  assert.equal(lost, 0)
  assert.deepEqual(next, {
    type: 'table',
    attributeGroupIds: [2, 1],
    cells: [cell({ 1: 11, 2: 21 }, 100, 7), cell({ 1: 11, 2: 22 }, 100, 7)],
  })
})

test('a removed option keeps only the products that agree', () => {
  const { table: next, lost } = changeTable(
    table(
      [2, 1],
      cell({ 2: 21, 1: 11 }, 100),
      cell({ 2: 21, 1: 12 }, 100),
      cell({ 2: 22, 1: 11 }, 100),
      cell({ 2: 22, 1: 12 }, 100, 7),
    ),
    [2],
    options,
  )

  assert.equal(lost, 2)
  assert.deepEqual(next, table([2], cell({ 2: 21 }, 100)))
})

test('a row without product does not remove the product of the others', () => {
  const { table: next, lost } = changeTable(
    table([2, 1], cell({ 2: 21, 1: 11 }, 100)),
    [2],
    options,
  )

  assert.equal(lost, 0)
  assert.deepEqual(next, table([2], cell({ 2: 21 }, 100)))
})

test('a value deleted from an option takes its rows with it', () => {
  const { table: next, lost } = changeTable(
    table([2], cell({ 2: 21 }, 100), cell({ 2: 22 }, 200)),
    [2],
    [option(2, 22), option(1, 11, 12)],
  )

  assert.equal(lost, 1)
  assert.deepEqual(next, table([2], cell({ 2: 22 }, 200)))
})

test('the columns follow the options when their order changes', () => {
  const one = table([2, 1], cell({ 2: 21, 1: 12 }, 100))
  const rows = readRows(one, [...options].reverse())

  assert.deepEqual(
    rows.map((row) => row.id),
    ['11-21', '11-22', '12-21', '12-22'],
  )
  assert.equal(rows[2].target.productId, 100)
  assert.deepEqual(fillRows(one, [rows[2]], null).cells, [])
})

test('the tables of all the lines follow the options of the model', () => {
  const lines = [
    { resolver: { type: 'none' } },
    { resolver: { type: 'fixed', productId: 1, combinationId: null } },
    { resolver: table([]) },
    { resolver: table([1], cell({ 1: 11 }, 100), cell({ 1: 12 }, 200)) },
    { resolver: table([1], cell({ 1: 11 }, 100), cell({ 1: 12 }, 100)) },
    { resolver: table([2, 1], cell({ 2: 21, 1: 11 }, 100)) },
  ]
  const changes = changeTables(lines, [options[0]])

  assert.deepEqual(
    changes.map(({ line, resolver, lost }) => [
      lines.indexOf(line),
      resolver,
      lost,
    ]),
    [
      [3, { type: 'none' }, 2],
      [4, { type: 'fixed', productId: 100, combinationId: null }, 0],
      [5, table([2], cell({ 2: 21 }, 100)), 0],
    ],
  )
})

test('a product always the same becomes a table, and comes back', () => {
  const fixed = { type: 'fixed', productId: 100, combinationId: 7 }
  const { table: filled } = changeTable(toTable(fixed), [1], options)

  assert.equal(filled.cells.length, 2)
  assert.deepEqual(toFixed(changeTable(filled, [], options).table), fixed)
  assert.deepEqual(toFixed(toTable({ type: 'none' })), { type: 'none' })
})
