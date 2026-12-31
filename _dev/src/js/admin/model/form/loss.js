import { lineNames } from './utils.js'

const count = (changes) => changes.reduce((sum, change) => sum + change.lost, 0)

/**
 * What a change removes from the lines, one sentence for each kind of loss. Empty when nothing is lost.
 *
 * @param {Object} changes
 * @param {{line: Object, lost: number}[]} [changes.tables]
 * @param {{line: Object, lost: number}[]} [changes.mappings]
 * @param {{line: Object, effect: string}[]} [changes.conditions]
 * @param {Object[]} all Lines of the model
 * @param {Function} $t
 */
export function describeLoss(
  { tables = [], mappings = [], conditions = [] },
  all,
  $t,
) {
  const products = count(tables)
  const values = count(mappings)
  const namesOf = (changes) => ({
    lines: lineNames([...new Set(changes.map(({ line }) => line))], all).join(
      ', ',
    ),
  })
  const losing = [...tables, ...mappings].filter(({ lost }) => lost > 0)
  const withEffect = (name) =>
    conditions.filter(({ effect }) => effect === name)
  const never = withEffect('never')
  const always = withEffect('always')
  const changed = withEffect('changed')

  return [
    products &&
      $t('Table rows whose product will be removed: %count%.', {
        count: products,
      }),
    values &&
      $t('Matching values that will be removed: %count%.', { count: values }),
    losing.length && $t('Lines: %lines%.', namesOf(losing)),
    never.length &&
      $t(
        'Lines that will be disabled, because their condition can no longer be true: %lines%.',
        namesOf(never),
      ),
    always.length &&
      $t(
        'Lines that every combination will use, because their condition will always be true: %lines%.',
        namesOf(always),
      ),
    changed.length &&
      $t(
        'Lines whose condition will lose a test or a value: %lines%.',
        namesOf(changed),
      ),
  ]
    .filter(Boolean)
    .join('\n')
}
