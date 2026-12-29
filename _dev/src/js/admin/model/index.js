import '../common/index.js'

// PrestaShop's own grid scripts, already loaded by the back office. They are set when the DOM is ready.
window.$(() => {
  const { Grid, GridExtensions } = window.prestashop.component
  const grid = new Grid('drsoft_fr_kit_builder_model')

  grid.addExtension(new GridExtensions.SortingExtension())
  grid.addExtension(new GridExtensions.FiltersResetExtension())
  grid.addExtension(new GridExtensions.FiltersSubmitButtonEnablerExtension())
  grid.addExtension(new GridExtensions.LinkRowActionExtension())
  grid.addExtension(new GridExtensions.SubmitRowActionExtension())
})
