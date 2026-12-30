/**
 * Mapping of a line: how to find the combination of its products. For each attribute of these
 * products, a rule gives the value to take. Without a rule, it is the value of the kit, when the kit
 * has an option on the same attribute.
 */

/**
 * Attribute => values that the combinations of a product have.
 */
function valuesOfProduct(product) {
  const values = new Map()

  product?.combinations.forEach(({ attributeIds }) => {
    Object.entries(attributeIds).forEach(([groupId, attributeId]) => {
      const id = Number(groupId)

      values.set(id, (values.get(id) ?? new Set()).add(attributeId))
    })
  })

  return values
}

/**
 * Why no product gives a value for an attribute.
 */
function whyUnused(targets, searched, products) {
  const found = searched.map((target) => products[target.productId])

  if (found.some((product) => !product || product.failed)) {
    return 'unread'
  }

  // Only the products that are still being read have this key.
  if (found.some((product) => product.failed === false)) {
    return 'loading'
  }

  return targets.length > 0 && !searched.length ? 'imposed' : 'unused'
}

/**
 * The attributes to show, in the order of the shop: those of the products whose combination is not
 * imposed, and those that have a rule already.
 *
 * - `state`: "used" by a product, else the reason: "imposed" (every combination is), "unread" (a
 *   product could not be read), "loading" or "unused"
 * - `attributeIds`: values that the products have
 * - `ambiguous`: one product has several of them
 * - `missingValues`: values of the kit for which a product has no combination
 * - `missingProducts`: products that do not have the value that is always the same
 *
 * @param {Object} line
 * @param {Object} products Products of the store, by ID
 * @param {{id: number, attributes: {id: number}[]}[]} groups Attributes of the shop
 * @param {Object[]} options Options of the model
 */
export function readMapping({ resolver, mapping }, products, groups, options) {
  const targets =
    resolver.type === 'fixed' ? [resolver] : (resolver.cells ?? [])
  const searched = targets.filter((target) => target.combinationId === null)
  const valuesByProduct = new Map(
    searched.map(({ productId }) => [productId, null]),
  )

  valuesByProduct.forEach((_, id) =>
    valuesByProduct.set(id, valuesOfProduct(products[id])),
  )

  // Each row of a table is one case: its product is only used with the kit values of this row.
  const findMissing = (groupId, rule) => {
    const optionId = rule?.type === 'option' ? rule.optionGroupId : groupId
    const kitValues =
      options
        .find((option) => option.attributeGroupId === optionId)
        ?.values.map((value) => value.attributeId) ?? []
    const missingValues = new Set()
    const missingProducts = new Set()

    searched.forEach(({ productId, attributeIds }) => {
      const values = valuesByProduct.get(productId).get(groupId)

      if (!values) {
        return
      }

      if (rule?.type === 'fixed') {
        if (!values.has(rule.attributeId)) {
          missingProducts.add(productId)
        }

        return
      }

      const ofRow = attributeIds?.[optionId]
      const cases = ofRow === undefined ? kitValues : [ofRow]

      cases.forEach((id) => {
        const wanted = rule ? rule.attributeIds[id] : id

        // A value without a match is counted apart.
        if (wanted !== undefined && !values.has(wanted)) {
          missingValues.add(id)
        }
      })
    })

    return {
      missingValues: kitValues.filter((id) => missingValues.has(id)),
      missingProducts: [...missingProducts],
    }
  }

  const place = (list, id) => {
    const index = list.findIndex((item) => item.id === id)

    return index < 0 ? list.length : index
  }

  const groupIds = new Set([
    ...mapping.map((rule) => rule.componentGroupId),
    ...[...valuesByProduct.values()].flatMap((values) => [...values.keys()]),
  ])

  return [...groupIds]
    .map((groupId) => {
      const rule =
        mapping.find((one) => one.componentGroupId === groupId) ?? null
      const attributes =
        groups.find((group) => group.id === groupId)?.attributes ?? []
      const sets = [...valuesByProduct.values()]
        .map((values) => values.get(groupId))
        .filter(Boolean)

      return {
        groupId,
        rule,
        state: sets.length ? 'used' : whyUnused(targets, searched, products),
        attributeIds: [...new Set(sets.flatMap((ids) => [...ids]))].sort(
          (one, other) => place(attributes, one) - place(attributes, other),
        ),
        ambiguous: sets.some((ids) => ids.size > 1),
        ...findMissing(groupId, rule),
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
