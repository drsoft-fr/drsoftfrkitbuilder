/**
 * Problems of the model, found by the server or by the page.
 */
export const isError = (issue) => issue.severity === 'error'

/**
 * Tells whether two checks found the same problem. The place names the line by its label, or the
 * exclusion by its number: both can change while the problem stays.
 */
export const issueId = ({ tab, line, exclusion, place, message }) =>
  JSON.stringify([tab, line ?? exclusion ?? place, message])

/**
 * The server gives the number of an exclusion in the model it received. Its key (itemKey) replaces it:
 * the numbers change as soon as another exclusion is deleted.
 *
 * @param {Object[]} issues
 * @param {number[]} keys Of the exclusions that were sent, in the same order
 */
export const followExclusions = (issues, keys) =>
  issues.map((issue) =>
    issue.exclusion
      ? { ...issue, exclusion: keys[issue.exclusion - 1] ?? null }
      : issue,
  )
