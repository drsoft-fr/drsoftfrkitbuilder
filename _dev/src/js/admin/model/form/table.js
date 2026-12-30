/**
 * Table of a line: the product chosen by the values of one or more options. A row without product is
 * not in `cells`. A table without options has one row at most, like a product that is always the same.
 */

const valuesOf = (options, groupId) =>
  options
    .find((option) => option.attributeGroupId === groupId)
    ?.values.map((value) => value.attributeId) ?? []

const key = (attributeIds, groupIds) =>
  groupIds.map((id) => attributeIds[id]).join('-')

const targetOf = ({ productId, combinationId }) => ({
  productId,
  combinationId,
})

const sameTarget = (one, other) =>
  one.productId === other.productId && one.combinationId === other.combinationId

/**
 * Every choice of one value for each of these options: { option: value }.
 */
const choices = (groupIds, options) =>
  groupIds.reduce(
    (rows, id) =>
      rows.flatMap((row) =>
        valuesOf(options, id).map((value) => ({ ...row, [id]: value })),
      ),
    [{}],
  )

export const countRows = (groupIds, options) =>
  groupIds.reduce((count, id) => count * valuesOf(options, id).length, 1)

/**
 * The rows to show, with their product or null.
 */
export function readRows(table, options) {
  const groupIds = table.attributeGroupIds
  const cells = new Map(
    table.cells.map((cell) => [key(cell.attributeIds, groupIds), cell]),
  )

  return choices(groupIds, options).map((attributeIds) => {
    const id = key(attributeIds, groupIds)
    const cell = cells.get(id)

    return { id, attributeIds, target: cell ? targetOf(cell) : null }
  })
}

/**
 * Gives a product to these rows, or none.
 */
export function fillRows(table, rows, target) {
  const groupIds = table.attributeGroupIds
  const filled = new Set(rows.map((row) => row.id))
  const cells = table.cells.filter(
    (cell) => !filled.has(key(cell.attributeIds, groupIds)),
  )

  return {
    ...table,
    cells: target
      ? [
          ...cells,
          ...rows.map(({ attributeIds }) => ({ attributeIds, ...target })),
        ]
      : cells,
  }
}

/**
 * The table for other options, or for options that lost a value. A product is copied to each value of
 * an added option. The rows that a removed option told apart become one, which keeps its product when
 * they all had the same one.
 *
 * @return {{table: Object, lost: number}} `lost`: rows whose product is not kept
 */
export function changeTable(table, groupIds, options) {
  // In the order of the options of the model.
  const next = options
    .map((option) => option.attributeGroupId)
    .filter((id) => groupIds.includes(id))
  const kept = next.filter((id) => table.attributeGroupIds.includes(id))
  const added = next.filter((id) => !kept.includes(id))
  const merged = new Map()
  let lost = 0

  table.cells.forEach((cell) => {
    if (
      kept.some((id) => !valuesOf(options, id).includes(cell.attributeIds[id]))
    ) {
      lost++
      return
    }

    const id = key(cell.attributeIds, kept)

    merged.set(id, [...(merged.get(id) ?? []), cell])
  })

  const cells = [...merged.values()].flatMap((same) => {
    if (!same.every((cell) => sameTarget(cell, same[0]))) {
      lost += same.length
      return []
    }

    const common = Object.fromEntries(
      kept.map((id) => [id, same[0].attributeIds[id]]),
    )

    return choices(added, options).map((others) => ({
      attributeIds: { ...common, ...others },
      ...targetOf(same[0]),
    }))
  })

  return { table: { type: 'table', attributeGroupIds: next, cells }, lost }
}

export const toTable = (resolver) => ({
  type: 'table',
  attributeGroupIds: [],
  cells:
    resolver.type === 'fixed'
      ? [{ attributeIds: {}, ...targetOf(resolver) }]
      : [],
})

/**
 * The resolver of a table that has no option left.
 */
export const toFixed = ({ cells }) =>
  cells.length ? { type: 'fixed', ...targetOf(cells[0]) } : { type: 'none' }
