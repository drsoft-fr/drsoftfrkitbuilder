# drSoft.fr Kit Builder — Roadmap

Companion of [SPECIFICATION.md](SPECIFICATION.md). Each phase ends with its checks passed on a
local shop with a copy of real kit products, before the next one starts. Nothing touches a
production shop before phase 8.

Status legend: `todo`, `in progress`, `done`.

| Phase | Content | Status |
|---|---|---|
| 0 | Technical checks (spike) | done — 8.2.7 and 9.0 to 9.2 read; 8.1 and performance moved to phase 1 |
| 1 | Module skeleton | done — tested on 8.1.7, 8.2.7 and 9.2.2 |
| 2 | Domain: rules, formulas, composition | done — unit-tested, no page uses it yet |
| 3 | Model editor (back office) | done — used on 8.1.7, 8.2.7 and 9.2.2, JSON export and import included |
| 4 | Kits, adoption and preview (dry run) | todo |
| 5 | Publish, in-place sync, history and rollback | todo |
| 6 | Automatic resync and stock of kits | todo |
| 7 | Orders: composition, component stock, preparation | todo |
| 8 | Migration of existing kits and go-live | todo |
| 9 | v2 candidates | — |

## Phase 0 — Technical checks

Goal: remove the unknowns before writing the module. Throw-away code allowed.

Answers: [PHASE-0-TECHNICAL-CHECKS.md](PHASE-0-TECHNICAL-CHECKS.md). Read in 8.2.7, 9.0.3, 9.1.5
and 9.2.0-rc.1.

- [x] List every path that changes a kit combination's stock in an order context and check which
      ones fire `actionUpdateQuantity` with `delta_quantity`. *(Every write fires it with a delta
      but without the order; design changed to buffer / claim, spec §6.3.)*
- [x] Check which hooks fire when a component price or weight is changed from the new product
      page (product and combination).
- [x] Check the combination CQRS commands and how to add one attribute to an existing
      combination (§7.3 of the specification).
- [x] Check the admin controller base class, service and Twig conventions that work on both
      Symfony 4.4 (8.x) and 6.4 (9.x). *(`FrameworkBundleAdminController` with constructor
      injection; PHP 8.1, DBAL and Twig constraints in the note §6.)*
- [ ] ~~Measure 300 combinations~~ moved to phase 1 (needs a running shop).
- [ ] ~~Check 8.1.x~~ moved to phase 1 (no source at hand).

Done when: a short note in `docs/` records each answer and the chosen way for each path; the
specification is updated where an assumption was wrong.

## Phase 1 — Module skeleton

- [x] `drsoftfrkitbuilder.php`, `composer.json` (PSR-4 `DrSoftFr\Module\KitBuilder\`), `config/`
      services and routes, installer (tables, tab Catalogue › Kit Builder, hooks), uninstaller.
      Hooks are registered by the phases that use them.
- [x] `_dev` Vite build for the admin editors (Vue 3, Pinia, Reka UI), output in `views/`.
      One shared entry for now; the editors add theirs.
- [x] `Makefile`: `assets`, `build`, `check`, `test`, `package` (archive without `_dev`, tests,
      docs, hidden files).
- [x] French translations scaffold; README.
- [x] Install and run one admin controller on 8.1, 8.2 and 9.x (phase 0 decision, note §4).
      *(8.1.7, 8.2.7 and 9.2.2 done 2026-12-26: 3 pages, diagnostics all OK, uninstall and install
      without error; on 8.1.7 and 9.2.2, installed from the archive and dropped tables checked.
      9.0 and 9.1: code read, module not run.)*
- [x] Measure: generate then update 300 combinations on one product through the CQRS commands
      (time, memory); record the result in the phase 0 note §5. *(8.2.7: 35 s to generate, 16 s to
      update, 48 MB. 8.1.7: 36 s, 20 s, 34 MB.
      9.2.2: 44 s, 34 s, 32 MB.)*

Done when: the module installs, uninstalls and reinstalls cleanly on 8.1, 8.2 and 9.x; the empty
back office pages open; `make package` builds an installable archive.

Review fixes (after the skeleton commit):

- [x] No `autoconfigure` on controllers (8.x crash), translator injected; version bound 9.99.99.
- [x] Install rolled back when it fails half-way; uninstall unregisters before dropping tables.
- [x] Schema: unique value codes, one default value per option, unique order snapshot rows,
      optimistic lock columns, sync log kept as audit trail with a run status, drift computed.
- [x] Benchmark: post/redirect/get, one run at a time, journal and cleanup of interrupted runs,
      logged with the employee.
- [x] Specification: no transaction over a publish (impossible with the core); locks, kit
      statuses, idempotence and stock concurrency written down (§4, §6.3, §7.2, §7.6 to §7.8).

## Phase 2 — Domain

Plain PHP, no PrestaShop calls, unit-tested.

- [x] Model value objects: options, values, parameters, lines, resolvers, attribute mapping,
      conditions, exclusions, settings.
- [x] Formula engine (§5.5): tokenizer, parser, evaluator, `line()` dependency graph and cycle
      detection, clear error messages with position. *(Exact fractions, no float.)*
- [x] Option-set generator: cartesian product minus exclusions, signatures.
- [x] Composition resolver: per option set, lines → condition → resolver → component combination
      (§5.4) → quantity; errors and warnings per option set.
- [x] Calculator: price, weight, reference, kit quantity, dimensions from component data passed in.
      *(5,000 combinations of 10 lines: 2.1 s, 28 MB on PHP 8.3.)*
- [x] Kit aggregate with its status transitions (§7.7), no free status setter.

Done when: tests cover the example of §3 of the specification (120 option sets, expected
compositions and totals) and every error case listed in §5.

Review fixes (after the first commit):

- [x] No uncaught overflow on huge quantities or parameters; quantity limit also after adding lines.
- [x] A line without component blocks the publish; zero parameter warning; negative totals refused.
- [x] Kit lock version, kept with the kit; same parameters saved again do not ask for a resync.
- [x] `signature` in ascii (MySQL 5.6 index limit), default option value NOT NULL.
- [x] Domain exceptions only, no duplicated formula errors.

Entry points for the next phases: `ModelValidator::validate()` (phase 3, all the problems of a
model at once) and `KitCalculator::calculate()` (phase 4). Every problem has a code
(`IssueCode`, `FormulaError`), to be translated by the back office. Reading and writing a model
as JSON comes with phase 3.

## Phase 3 — Model editor

- [x] Models grid (§9.1), duplicate, delete guard. *(The edit, create and import buttons come with
      their pages. Used in the back office of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-28.)*
- [ ] Rest of the editor, in four parts. Each one is tested on 8.1.7, 8.2.7 and 9.2.2, then committed.
  - [x] **4a. Simple lines**: Lines tab (add, order with buttons, enable, delete), fixed product found
        by a search in the shop, with its combination if needed; quantity by three guided forms
        (fixed number, other line × n + m, parameter ÷ parameter rounded up) or a free formula; live
        check by the server, without saving; products must exist in the shop (missing: save refused,
        disabled: warning). *(Used in the back office of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-29. The
        products of a disabled line are not checked: it can be saved unfinished. A line with a table,
        a mapping or a condition keeps them, with a message, until 4c and 4d.)*
  - [x] Review fixes of 4a: a product chosen just before a save, or before another one, is no longer
        lost; correcting an invalid line code repairs the formulas; a search by ID or by reference
        shows the exact product first; the keyboard focus follows a moved or deleted row; JavaScript
        tests (`npm test`); no file of an older build in the archive; zod removed (never used).
  - [x] **4b. Creation**: "Create" button, a creation sent twice must not create two models; expired
        session: once signed in again, opening the model in another tab unlocks the first one. *(Used in
        the back office of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-30, with real sign-outs. The tab must be
        opened by the button of the message. After signing in, 9.2.2 comes back to the page; 8.x shows
        its home page, and the user opens the model again.)*
  - [x] **4c-1. Component tables**: product chosen by the values of one or more options, one row for
        each case (500 at most on the page); a question before a deleted option or value removes
        products; changing the code of a parameter updates the formulas and the reference pattern.
        *(Used in the back office of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-30.)*
  - [x] Review fixes of 4c-1: exchanging the codes of two lines no longer mixes the formulas (lines and
        parameters share `codes.js`); the guided forms offer only codes that a formula can read; the
        same table with its cells in another order makes no new revision; the columns of a table follow
        the order of the options.
  - [x] **4c-2. Mapping**: choice of the component combination, for each attribute of the products of
        the line: same value as the kit, always the same value, or a matching with the values of a kit
        option, filled in when the names are the same. The deletion of an option or a value cleans the
        mapping too, after a confirmation. *(Used in the back office of 8.1.7 and 9.2.2 on 2026-12-30;
        read only, without a save, on 8.2.7.)*
  - [x] Review fixes of 4c-2: the missing combinations are found row by row; the reason why a choice is
        not used is given; the attributes of the components must exist in the shop, like the products;
        the editor shows the public names of the attributes.
  - [x] **4d-1. Condition of a line**: always used, or only if tests on the options of the kit pass (and,
        or), with the number of combinations concerned. The deletion of an option or a value corrects the
        conditions, after a confirmation (specification §5.6). *(Used in the back office of 8.1.7, 8.2.7
        and 9.2.2 on 2026-12-31; the deletion of a whole option on 8.2.7 only, without a save.)*
  - [x] Review fixes of 4d-1: a line is also disabled when the values left can no longer pass its condition
        ("is not A" once A is the only value); a test that is not finished no longer disables a line; a
        condition put aside does not come back with a value that the kit lost; the text of the
        confirmation has its own file, `loss.js`. *(Used in the back office of 8.1.7, 8.2.7 and 9.2.2
        on 2026-12-31; saved on 8.1.7 only.)*
  - [x] **4d-2. Exclusions**: tab with one card for each rule, same fields, number of combinations
        removed and left; problems shown on their rule; same correction after a deletion. *(Used
        and saved in the back office of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-31; a deletion that corrects an
        exclusion saved on 8.1.7 and 9.2.2 only; the deletion of a whole option asked on 8.1.7 only, then
        cancelled.)*
  - [x] Review fixes of 4d-2: a problem follows its exclusion when another one is deleted; the
        confirmation says "Exclusion 2", not "2", which looked like a count; no check is sent during a
        save. *(Used and saved in the back office of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-31.)*
- [x] Give `KitModel` its identity (id, name, active, revision, lock version) and its repository.
      *(`make test-database SHOP=…` runs it on SQLite with the Doctrine DBAL of a shop, 2.13 and 3.x.)*
- [x] One JSON form for the editor, the database, the revisions and the export
      (`KitModelNormalizer`); save command: validation, revision, optimistic lock, one transaction.
      *(Refused when multistore is enabled; nothing written when nothing changed.)*
- [x] Editor tabs Options, Parameters, Settings, for an existing model: page, save request, problems
      shown by tab, read-only page without the right to update. *(Used in the back office of
      8.1.7, 8.2.7 and 9.2.2 on 2026-12-29; the read-only page on 8.2.7 only.)*
- [x] Menu entry for employees who are not super administrators: PrestaShop copies a parent tab as
      `…_MTR` when it gets its first child, and its menu cannot read permissions of a name with an
      underscore. *(The three tabs are now side by side, two of them hidden. No copy after a new
      installation on 8.1.7, 8.2.7 and 9.2.2; entry seen with a read-only employee on 8.2.7.)*
- [x] Replace PrimeVue, no longer open source from version 5, with Reka UI. *(Used in the back office
      of 8.1.7, 8.2.7 and 9.2.2 on 2026-12-29.)*
- [x] Editor requests: size limit (2 MB), attributes must exist in the shop.
- [x] Save from the editor with structure validation and revision, in one short transaction with the optimistic
      lock (§7.6).
- [x] JSON export and import of one model (§9.6); all the models at once: with the full backup of phase 7.
      *(Used in the back office of 8.1.7, 8.2.7 and 9.2.2 on 2027-01-01: identical after a round trip,
      refusals, same file sent twice, save refused from a second tab. A file of 8.1.7 was imported in
      9.2.2, also with all its IDs changed. Example of §3 built, exported and reimported, cycle and
      invalid formulas refused: on 8.2.7.)*
- [x] Review fixes of the export and import: a file sent again after its model was changed gets a clear
      message, then can make another model; an attribute under the wrong group is always reported by the
      export; names are compared as texts. *(Used in the back office of 8.1.7, 8.2.7 and 9.2.2 on
      2027-01-01.)*

Done when: the example model of §3 can be built in the back office without typing any JSON, saved,
exported, reimported identical, and an invalid formula or a cycle is refused with a clear message;
saving from two tabs opened on the same model refuses the second save.

## Phase 4 — Kits, adoption and preview

- [x] Kits grid (§9.3); attach a product to a model with parameter values. *(Used in the back office
      of 8.1.7, 8.2.7 and 9.2.2 on 2027-01-01. Also there: change the parameters, detach. A pack or a
      virtual product is refused.)*
- [x] Saving a model marks its published kits "to resync" (§7.7), in the same transaction.
      *(Checked by the database tests only: no kit can be published before phase 5.)*
- [ ] Adoption analysis: match current combinations to option sets by signature; list create /
      update / delete / unmatched.
- [ ] Preview table (§7.1): composition, price, weight, reference, quantity, errors, differences
      with the shop; filters; CSV export.
- [ ] Product page block (§9.5), read-only.

Done when: on a copy of a real kit product, the preview shows every combination with its
composition and the difference with the current prices, and **nothing in the shop has changed**
(checked by comparing the product's combinations before and after).

## Phase 5 — Publish, sync, history, rollback

- [ ] Publish (§7.2) in resumable batches with a progress bar, through CQRS commands, under the
      per-kit lock (§7.6), journaled in `sync_log` (add the plan, progress, model revision and last
      activity columns); in-place update by signature; creation; obsolete combinations deleted only when
      ticked. Every write refuses to run when multistore is enabled.
      A product without combinations is a "standard" product: PrestaShop refuses to create
      combinations until its type is changed to "combinations".
- [ ] Detaching a kit is refused while a publish of this kit is running.
- [ ] Adding and removing an option on an existing kit (§7.3), keeping combination IDs.
- [ ] End of a publish without lost change (§7.6): kit loaded, compared, then saved with its lock
      version; component and model changes always save the kit.
- [ ] Manual drift detection (§7.4).
- [ ] Sync log with previous values and restore (§7.5); model revisions restore.

Done when: on the local copy, publish then restore brings every combination back to its previous
price, weight, reference and quantity; combination IDs and product URLs are unchanged after
publish; adding an option keeps the existing IDs; a publish killed half-way then run again ends
with the same combinations as an uninterrupted one; a publish whose page was closed can be
resumed; a component changed during the last step of a publish leaves the kit "to resync"; two
simultaneous publishes of one kit run one after the other or the second is refused.

## Phase 6 — Automatic resync and kit stock

- [ ] `component_index` maintained at each publish.
- [ ] Component price or weight change → kit marked "to resync", nothing published while saving.
- [ ] Measure `UpdateCombinationStockAvailableCommand` and settle Q8 before writing the stock part.
- [ ] Component stock change → kit combination quantities recomputed (§6.1); native "when out of
      stock" setting respected (§6.2).
- [ ] Component deleted or disabled → kit flagged, quantities 0.
- [ ] Command-line resync for cron: kits "to resync" whose model allows it, or all kits.

Done when: changing a component price in the product page flags the kits that use it, and the cron
resync updates them; setting a component stock to 0 makes the matching kit combinations unavailable when the
product denies out-of-stock orders, and still orderable when it allows them.

## Phase 7 — Orders

- [ ] Order composition stored at order creation (§8).
- [ ] Component stock mirrored on every order path found in phase 0 (§6.3); guard against
      double application.
- [ ] Back office order block "Components to prepare"; delivery slip option.
- [ ] Full backup export and import (§9.6).

Done when, on local test orders (offline payment): ordering 2 kits decreases each component by
2 × its quantity; cancelling gives it back; editing the order quantity moves the difference; a
return with restock gives it back; the order block and the delivery slip list the right
components; changing the model afterwards does not change the past order's list.

## Phase 8 — Migration and go-live

- [ ] On a copy of the production database: build the models, adopt the existing kit products,
      export the preview CSV (old price → new price per combination) for the shop owner to check.
- [ ] Fix rules until the owner accepts the prices; decide what to do with combinations whose
      option set no longer exists.
- [ ] Production: database dump and file archive first, install, adopt, publish one kit, check
      product page, cart, shipping cost and a test order; then the other kits.
- [ ] Rollback plan: sync log restore, then uninstall (combinations stay as last written).

Done when: all kits are in sync in production, their combination IDs and URLs are unchanged, and a
real order shows its components to prepare.

## Phase 9 — v2 candidates

- Combination images by option value.
- "What's in the kit" block on the product page (template only, no global CSS).
- Multistore.
- Generated EAN/UPC from a shop-provided range.
- Kit components on the invoice.
