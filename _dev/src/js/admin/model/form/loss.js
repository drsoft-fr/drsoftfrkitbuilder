import { lineNames } from './utils.js'

const count = (changes) => changes.reduce((sum, change) => sum + change.lost, 0)

/**
 * What a change removes from the lines and the exclusions, one sentence for each kind of loss. Empty
 * when nothing is lost.
 *
 * @param {Object} changes
 * @param {{line: Object, lost: number}[]} [changes.tables]
 * @param {{line: Object, lost: number}[]} [changes.mappings]
 * @param {{line: Object, effect: string}[]} [changes.conditions]
 * @param {{number: number, condition: Object|null}[]} [changes.exclusions]
 * @param {Object[]} all Lines of the model
 * @param {Function} $t
 */
export function describeLoss(
  { tables = [], mappings = [], conditions = [], exclusions = [] },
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
  const deleted = exclusions.filter(({ condition }) => condition === null)
  const corrected = exclusions.filter(({ condition }) => condition !== null)
  // With the word, like their cards: a number alone would look like a count.
  const exclusionsOf = (changes) => ({
    exclusions: changes
      .map(({ number }) => $t('Exclusion %exclusion%', { exclusion: number }))
      .join(', '),
  })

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
    deleted.length &&
      $t(
        'Exclusions that will be deleted, because they would remove no combination, or all of them: %exclusions%.',
        exclusionsOf(deleted),
      ),
    corrected.length &&
      $t(
        'Exclusions that will lose a test or a value: %exclusions%.',
        exclusionsOf(corrected),
      ),
  ]
    .filter(Boolean)
    .join('\n')
}
