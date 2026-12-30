/**
 * Mapping of a line: how to find the combination of its products. For each attribute of these
 * products, a rule gives the value to take. Without a rule, it is the value of the kit, when the kit
 * has an option on the same attribute.
 */

/**
 * The attributes to show, in the order of the shop: those of the products whose combination is not
 * imposed, and those that have a rule already.
 *
 * @param {Object} line
 * @param {Object} products Products of the store, by ID
 * @param {{id: number, attributes: {id: number}[]}[]} groups Attributes of the shop
 *
 * @return {{groupId: number, rule: Object|null, attributeIds: number[], ambiguous: boolean}[]}
 *   `attributeIds`: values that the products have. `ambiguous`: one product has several of them
 */
export function readMapping({ resolver, mapping }, products, groups) {
  const targets =
    resolver.type === 'fixed' ? [resolver] : (resolver.cells ?? [])
  const productIds = new Set(
    targets
      .filter((target) => target.combinationId === null)
      .map((target) => target.productId),
  )
  // Attribute => one set of values for each product.
  const found = new Map(mapping.map((rule) => [rule.componentGroupId, []]))

  productIds.forEach((productId) => {
    const values = new Map()

    products[productId]?.combinations.forEach(({ attributeIds }) => {
      Object.entries(attributeIds).forEach(([groupId, attributeId]) => {
        const id = Number(groupId)

        values.set(id, (values.get(id) ?? new Set()).add(attributeId))
      })
    })
    values.forEach((ids, id) => found.set(id, [...(found.get(id) ?? []), ids]))
  })

  const place = (list, id) => {
    const index = list.findIndex((item) => item.id === id)

    return index < 0 ? list.length : index
  }

  return [...found]
    .map(([groupId, sets]) => {
      const attributes =
        groups.find((group) => group.id === groupId)?.attributes ?? []

      return {
        groupId,
        rule: mapping.find((rule) => rule.componentGroupId === groupId) ?? null,
        attributeIds: [...new Set(sets.flatMap((ids) => [...ids]))].sort(
          (one, other) => place(attributes, one) - place(attributes, other),
        ),
        ambiguous: sets.some((ids) => ids.size > 1),
      }
    })
    .sort(
      (one, other) => place(groups, one.groupId) - place(groups, other.groupId),
    )
}

/**
 * The mapping with this rule for an attribute, or without any rule when it is null.
 */
export function changeRule(mapping, groupId, rule) {
  if (!mapping.some((one) => one.componentGroupId === groupId)) {
    return rule ? [...mapping, rule] : mapping
  }

  // At the same place: nothing has changed when the old rule comes back.
  return mapping.flatMap((one) =>
    one.componentGroupId === groupId ? (rule ?? []) : one,
  )
}

const simplify = (name) => name.normalize('NFC').trim().toLowerCase()

/**
 * Matches the values of a kit option with those of the products: the same value, else the same name.
 *
 * @param {{id: number, name: string}[]} optionValues
 * @param {{id: number, name: string}[]} componentValues
 *
 * @return {Object<number, number>} Without the values that match nothing
 */
export const matchValues = (optionValues, componentValues) =>
  Object.fromEntries(
    optionValues
      .map(({ id, name }) => [
        id,
        (
          componentValues.find((value) => value.id === id) ??
          componentValues.find(
            (value) => simplify(value.name) === simplify(name),
          )
        )?.id,
      ])
      .filter(([, match]) => match !== undefined),
  )

/**
 * What the mappings of the lines become when the model gets these options: one of them, or one of
 * their values, is deleted.
 *
 * @return {{line: Object, mapping: Object[], lost: number}[]} `lost`: matching values not kept
 */
export const changeMappings = (lines, options) =>
  lines
    .filter((line) => line.mapping.some((rule) => rule.type === 'option'))
    .map((line) => {
      let lost = 0

      const mapping = line.mapping.flatMap((rule) => {
        if (rule.type !== 'option') {
          return [rule]
        }

        const option = options.find(
          (one) => one.attributeGroupId === rule.optionGroupId,
        )
        const all = Object.entries(rule.attributeIds)
        const kept = all.filter(([id]) =>
          option?.values.some((value) => value.attributeId === Number(id)),
        )

        lost += all.length - kept.length

        return option
          ? [{ ...rule, attributeIds: Object.fromEntries(kept) }]
          : []
      })

      return { line, mapping, lost }
    })
