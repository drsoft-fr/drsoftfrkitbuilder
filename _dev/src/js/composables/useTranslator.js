/**
 * Texts are translated by the server: $t gives the translation and fills in the %values%.
 */
export function useTranslator(texts) {
  return (text, values = {}) =>
    Object.entries(values).reduce(
      (result, [name, value]) => result.replaceAll(`%${name}%`, () => value),
      texts[text] ?? text,
    )
}
