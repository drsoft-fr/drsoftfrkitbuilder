# drSoft.fr Kit Builder

PrestaShop module that builds and maintains **kit products** from rules. A kit is a regular product
whose combinations are generated from a kit model: options, components, quantity formulas,
prices, weights, references and component stock.

> Status: early development (module skeleton and calculation engine done, back office editors next). Nothing is usable in production yet.
> See [docs/ROADMAP.md](docs/ROADMAP.md).

## Documentation

- [Specification](docs/SPECIFICATION.md)
- [Roadmap](docs/ROADMAP.md)
- [Phase 0 technical checks](docs/PHASE-0-TECHNICAL-CHECKS.md)

## Requirements

- PrestaShop 8.1, 8.2 or 9.x, single shop (multistore is refused at install)
- PHP 8.1 or later
- To build: Composer 2, Node.js 20 or later, `make`, `zip`

## Build

```sh
make assets    # JavaScript tests, then back office assets (_dev → views/)
make test      # composer install, syntax checks, tests
make package   # dist/drsoftfrkitbuilder-<version>.zip
```

Install the archive from the module manager, then open **Catalogue › Kit Builder**.

## Development

- PHP sources in `src/`, namespace `DrSoftFr\Module\KitBuilder\`, layers Domain, Application,
  Infrastructure, UI and Shared.
- `src/Domain/` is plain PHP without any PrestaShop call. Its tests are in `tests/php/cases/`.
- Back office pages are Symfony controllers that extend `FrameworkBundleAdminController`, the base
  class present in 8.x and 9.x (see the phase 0 note §4).
- `make assets` builds into `views/`; the module reads `views/.vite/manifest.json`.
- The **Diagnostics** page shows environment checks and, in debug mode only, a combination
  benchmark that creates and deletes a temporary product.

## License

[MIT](LICENSE)
