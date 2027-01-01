# drSoft.fr Kit Builder — Functional and technical specification

Status: in development, see [ROADMAP.md](ROADMAP.md). Version of this document: 0.2 (2026-12-29).

## 1. Purpose

Many shops sell **kits**: one product page whose options (colour, height, fixing type, optional
accessory…) each stand for a precise list of component products sold separately in the same
catalogue (panels, posts, fixings, slats…).

In PrestaShop such a kit is usually built by hand as a product with combinations. That does not
scale:

- every combination price is typed by hand, and drifts from the component prices;
- weights, references and stock are typed by hand too, or left empty or fake, so carriers
  charge wrong shipping costs and the order line does not say what to pick;
- selling a kit does not decrease the stock of its components;
- adding one option multiplies the number of combinations: all of them must be recreated;
- the people who maintain the catalogue need a developer to change anything.

Native PrestaShop packs do not solve it: since PrestaShop 8.1 a product of type pack has no
combinations tab (the Combinations and Stock tabs are replaced by the Pack tab), so one pack per
option set would be needed.

**drSoft.fr Kit Builder** lets a shop administrator describe a kit once, as rules ("this option
value means these components, in these quantities"), and generates and maintains the kit
product's native combinations from those rules: price, weight, reference, stock and the list of
components to prepare.

### 1.1 Goals

1. The administrator writes and changes the rules alone, in the back office, without a developer.
2. Nothing is published until the rules produce a valid result for every combination: a preview
   lists every combination and every error first.
3. Existing products are adopted as they are: product ID, URL, name, descriptions, images and
   existing combination IDs are kept.
4. Price, weight, reference and availability of each combination are computed from the
   components and stay in sync when a component changes.
5. Selling a kit moves the stock of its components; cancelling gives it back.
6. Each order line of a kit shows the list of components to prepare, as they were at order time.
7. The storefront stays 100 % native PrestaShop: product page, cart, checkout, carriers, feeds
   and themes see ordinary combinations. The module ships **no front-office asset**.

### 1.2 Non-goals

- A customer-side configurator where the buyer composes freely (that is a product wizard, a
  different tool).
- Replacing native packs for simple fixed bundles.
- Multistore in the first version (see §12).
- Selling a kit as several cart lines: the cart holds one line, the kit combination.

### 1.3 Vocabulary

| Term | Meaning |
|---|---|
| Kit product | The PrestaShop product the customer buys (one product page, with combinations) |
| Kit model | A reusable set of rules: options, parameters and component lines |
| Kit | The link between one kit product and one kit model, with the parameter values for that product |
| Option | An attribute group of the kit product (e.g. Colour, Height) and the values it uses |
| Option set | One combination of option values (= one kit combination) |
| Parameter | A named number set per kit (e.g. `LENGTH = 25`, `PANEL_WIDTH = 2.5`) |
| Component line | One kind of component in the kit, with how to choose it and how many |
| Composition | The resolved list of components (product, combination, quantity) for one option set |
| Sync | Writing the computed combinations into the kit product |

## 2. Requirements

| Item | Value |
|---|---|
| PrestaShop | 8.1, 8.2 and 9.x (one code base; compatibility points in §11) |
| PHP | 8.1 or later |
| Shops | Single shop in v1 |
| Product page | New (Symfony) product page only |
| Stock | Native stock (`stock_available`), no advanced stock management |

## 3. How it works — an example

Fictitious figures, for illustration only.

Kit product: "Rigid fence kit 25 m". Its options, as PrestaShop attribute groups:

| Option | Values |
|---|---|
| Colour | Grey, Green, White |
| Height | 1.03 m, 1.23 m, 1.53 m, 1.73 m, 1.93 m |
| Fixing | Set in the ground, On base plates |
| Slats | None, Grey, Bamboo, Green |

That is 3 × 5 × 2 × 4 = 120 combinations. The administrator writes **one kit model** instead of
120 prices:

| Line | Component | Quantity | Only if |
|---|---|---|---|
| Panels | by Height: 1.03 → "Panel 1.03 m", 1.23 → "Panel 1.23 m", … | `ceil(LENGTH / PANEL_WIDTH)` | — |
| Posts | by Height + Fixing: 1.03 + ground → "Post 1.60 m", 1.03 + plates → "Post 1.10 m", … | `line(panels) + 1` | — |
| Post caps | "Post cap" | `line(posts)` | — |
| Base plates | "Base plate" | `line(posts)` | Fixing = On base plates |
| Anchor bolts | "Anchor bolt" | `line(base_plates) * 4` | Fixing = On base plates |
| Slats | by Height + Slats: 1.03 + Bamboo → "Slat kit bamboo 1.03 m", … | `line(panels)` | Slats ≠ None |

Colour needs no rule: the components share the kit's Colour attribute group, so the module picks
each component's combination with the same Colour value (§5.4).

The same model serves the 50 m and 100 m kits: they only set `LENGTH = 50` or `100` in their own
kit settings. A second panel range (thicker wire) is either a second model or a parameter-driven
choice in the Panels line.

For each of the 120 option sets the module resolves the composition, then computes:

- price = sum of component prices (tax excluded) − kit product base price → combination price
  impact;
- weight = sum of component weights − kit product weight → combination weight impact;
- reference = pattern, e.g. `{product.reference}-{Colour}-{Height}-{Fixing}-{Slats}` with short
  codes per value → `KIT25-GR-173-GD-BA`;
- available quantity = how many complete kits the component stock allows.

The administrator checks the preview, then publishes. From then on, a change to a component's
price, weight or stock updates the kits that use it.

## 4. Data model

The module adds its own tables only. It writes PrestaShop data (combinations, stock) only through
PrestaShop's own services (§10). Table prefix: `drsoft_fr_kit_builder_`.

| Table | Content |
|---|---|
| `model` | id, name, description, settings (JSON: exclusion rules (§5.6), reference pattern, rounding, price source…), active, lock version (§7.6), creation key (unique: the same creation sent twice makes one model), dates |
| `model_option` | id_model, id_attribute_group, default attribute (one per option by construction), position |
| `model_option_value` | id_model_option, id_attribute, code (short code used in references, unique per option), position |
| `model_parameter` | id_model, code, label, default value, unit |
| `model_line` | id_model, code, label, position, resolver (JSON), quantity formula, condition (JSON), attribute mapping (JSON), active |
| `model_revision` | id_model, revision number, full JSON snapshot of the model, employee, date |
| `kit` | id_product, id_model, parameter values (JSON), settings overrides (JSON), status (§7.7), last sync date, last sync revision, lock version (§7.6) |
| `kit_combination` | id_kit, id_product_attribute, option-set signature, computed composition (JSON), computed price/weight/reference, computed date. Manual drift is not stored: it is found by comparing these values with the shop's (§7.4) |
| `component_index` | id_product, id_product_attribute (0 = any), id_kit: reverse lookup "which kits use this component" |
| `order_composition` | id_order, id_order_detail, component id_product, id_product_attribute, reference, name, quantity per kit, total quantity, component quantity moved so far (signed). One row per order line and component (unique), so storing a snapshot twice is impossible |
| `sync_log` | id_kit, id_product, start and end dates, employee or "system", trigger, model revision, publish plan (JSON) and progress (§7.2), last activity date, status (running, succeeded, failed), counts (created/updated/deleted/unchanged), errors, previous values (JSON, for rollback). No foreign key: the audit trail outlives the kit |

The option-set signature is the sorted list of attribute IDs of a combination (`ascii` column: in
utf8mb4 its unique key would exceed the 767 bytes MySQL 5.6 allows). It is how the module
finds an existing combination again without relying on its ID.

Constraints live in the database where MySQL can hold them: NOT NULL, UNIQUE keys (codes,
signatures, one kit per product, one combination per kit, one snapshot row per order line and
component) and foreign keys between the module's own tables. There are no foreign keys to
PrestaShop tables (the core has none and deletes rows without cascading): product and combination
deletions are handled by hooks (§10.2). No CHECK constraints: MySQL 5.6 and 5.7, still supported
by PrestaShop 8, parse and ignore them, and changing one later needs `ALTER TABLE … DROP CHECK`,
which 5.7 does not know. Enumerations (statuses) and JSON shapes are validated by the domain, and
the repositories refuse unknown values when reading.

## 5. Rules

### 5.1 Options

- An option is an attribute group that already exists in PrestaShop, with the subset of its values
  the kit uses. The module never creates attribute groups or values itself; it links to the
  native screens.
- Each value gets a short code (for references) and a position.
- One value per option is the default; it is used when an option is added to a kit that already
  has combinations (§7.3).
- The kit product's combinations are exactly the cartesian product of the selected option values,
  minus option sets excluded by an exclusion rule (§5.6).

### 5.2 Parameters

Named numbers declared on the model (code, label, unit, default value) and overridable per kit
(e.g. `LENGTH`, `PANEL_WIDTH`, `BOLTS_PER_PLATE`). They let one model serve several products.

### 5.3 Component lines and resolvers

A line says which component to use. Resolver types:

| Type | Use |
|---|---|
| Fixed | Always the same product (and optionally a fixed combination) |
| Table | A table keyed by the values of one or more options (e.g. Height, or Height + Fixing) → product (and optionally combination). The editor shows one row for each case, empty ones included. Deleting an option or a value from the model removes its rows, after a confirmation that counts the products lost; rows that become the same one keep their product when they agree |
| None | Placeholder line (lets an administrator prepare a line before its products exist): its quantity is computed, so other formulas can read it, but it has no component, so it blocks the publish wherever its quantity is not 0. To prepare a line without blocking the kit, disable it |

A table cell may be left empty only if the line's condition excludes that case or its quantity is
0; otherwise the preview reports it.

A kit cannot be a component of a kit: only the stock of the first kit's own combination would move
(§6.3), never the stock of what it is made of. A disabled component product is an error too.

When several lines give the same component, their quantities are added: a composition lists each
component once, for the stock (§6.1) as for the orders (§8).

### 5.4 Choosing the component's combination (attribute mapping)

When the chosen component product has combinations, the module must pick one:

1. **Shared attribute groups (default, automatic)**: for each attribute group the component's
   combinations use, if the kit has an option on the same group, the component combination with
   the same attribute value is taken (same Colour as the kit).
2. **Explicit mapping**: for a component group the kit has no option for, or uses under another
   group, the line maps kit option values to component attribute values (e.g. kit "Fixing = On
   base plates" → component "Type = Plate").
3. **Fixed attribute**: the line fixes a component attribute value (e.g. always "Galvanised").

The editor shows one field for each attribute of the products of the line, except those whose
combination is imposed. A mapping starts with the values that have the same name. Deleting a kit
option or one of its values also removes it from the mappings, after a confirmation. The save is
refused when an active line uses a component attribute that the shop does not have.

If no combination or several combinations match, the preview reports an error for that option set.

### 5.5 Quantities

Each line has a quantity formula. The formula language is the module's own, small and safe (no
`eval`, no PHP or Symfony expression engine, so it behaves the same on PrestaShop 8 and 9):

- numbers, `+ - * /`, parentheses;
- functions `ceil`, `floor`, `round`, `min`, `max`;
- parameters by code (`LENGTH`);
- quantities of other lines: `line(posts)`. Circular references are rejected when saving;
- the result must be a whole number from 0 to 1,000,000; 0 means "not in this composition";
- the same limit applies to a component asked by several lines, once their quantities are added;
- a parameter equal to 0 gives a warning in the preview: it is often a value nobody filled in, and a
  kit of length 0 still has one post;
- a line whose condition does not match counts for 0 in the other formulas. Reading a disabled line
  is refused when saving: counting it as 0 would silently give wrong quantities;
- calculations are exact (integer fractions, `Domain\ValueObject\Number\Rational`), for quantities, prices and
  weights. With floats, `ceil(0.1 * 3 / 0.1)` is 4 and every kit would get one part too many. A
  number that does not fit is an error, never an approximation.

Codes: parameters and lines use letters, digits and `_`, and do not start with a digit; option value
codes also accept `.` and `-`. Codes are unique without regard to case, like the database keys.
A parameter cannot have the name of a function. The editor carries the new code of a parameter or
a line into the formulas and the reference pattern; while that code is not valid or is used twice,
they keep the old one, and the guided forms offer only codes that a formula can read.

The editor offers a simple builder for the common cases ("fixed number", "other line × n + m",
"parameter ÷ parameter, rounded up") and an advanced text field, with live validation.

### 5.6 Conditions and exclusions

- **Line condition**: a line applies only to option sets that match it. A condition is a list of
  groups; a group is a list of tests `option = value`, `option ≠ value` or `option in [values]`; the
  line applies if all tests of at least one group pass (OR of ANDs).
- **Exclusion rule** (model level): option sets matching it are not sold, so no combination is
  generated for them (e.g. a slat type that does not exist above a given height). Exclusions are
  stored in the model `settings`.
- **Deleting an option or a value** corrects the rules that use it, after a confirmation that names
  them. The tests on a deleted value leave the rule, without changing its result for the combinations
  that stay; the tests on a deleted option are read with its default value, like the combinations
  that stay (§7.3). A line whose condition can no longer be true is disabled and keeps its condition:
  without it, the line would be in every kit. A line whose condition is always true loses it. An
  exclusion that would remove nothing, or everything, is deleted.
- The options of a model give at most 5,000 option sets before exclusions (memory guard).

### 5.7 Price

- Price source per model: the component combination's **base price tax excluded** (product price
  + combination impact). Specific prices, catalogue price rules and customer-group prices of the
  components are ignored by default, so the kit price does not change when a component goes on
  sale (open question Q1).
- Kit price = Σ (component price × quantity). Combination price impact = kit price − kit product
  base price. The kit product's base price is never changed.
- The kit discount stays a **native** specific price or catalogue rule on the kit product, set by
  the administrator as today. The module computes the undiscounted price; PrestaShop applies the
  discount as usual.
- Optional rounding of the computed kit price (none, to the cent, to a given step) in the model
  settings (Q2).
- A negative kit price or weight is an error in the preview.
- The ecotax of the components is not added to the kit price (§12).
- Tax: the kit product keeps its own tax rule. If a component has a different tax rule, the
  preview shows a warning.

### 5.8 Weight and dimensions

- Kit weight = Σ (component weight × quantity), where component weight = product weight +
  combination weight impact. Combination weight impact = kit weight − kit product weight.
- PrestaShop stores width, height and depth per product, not per combination. Optional model
  setting: set the kit product dimensions to the largest component dimensions across all
  combinations, for carriers that price by size. Off by default.

### 5.9 Reference and other identifiers

- Reference pattern in the model settings with tokens `{product.reference}`,
  `{option:<attribute group ID>}` (value short code; the ID, because names change and are
  translated), `{param:<code>}`. An empty pattern leaves the references as they are.
- PrestaShop limits references to 64 characters: a longer one is an error in the preview.
  Duplicates are a warning, PrestaShop accepts them.
- EAN13, UPC, ISBN and MPN are not generated in v1: they are left as they are.

### 5.10 Images (v2)

Optional mapping "option value → product images" to associate images with combinations (e.g. by
Colour). In v1 the module leaves combination images as they are.

## 6. Stock and availability

### 6.1 Kit available quantity

For each kit combination: available quantity = min over its components of
`floor(component available quantity / quantity per kit)`. A kit made only of components whose
stock is not tracked (virtual products) is given a configurable fixed quantity.

The module writes this quantity into the kit combination's native stock, so PrestaShop's product
page, cart checks and availability labels work unchanged.

### 6.2 Ordering when out of stock

Native behaviour, as in the classic back office: the kit product's "When out of stock" setting
(deny, allow, or the shop's default setting) applies to the computed quantity. The module only
shows this setting next to the kit, with a link to the native field. Per-kit override inside the
module is not needed.

### 6.3 Stock movements of components

PrestaShop moves the stock of the **kit combination** itself when an order is created, when an
order changes state, when an order is edited and when products are refunded or returned with
restock. Each write fires `actionUpdateQuantity` with `delta_quantity`, but **without the order**
([PHASE-0-TECHNICAL-CHECKS.md](PHASE-0-TECHNICAL-CHECKS.md) §1). The module therefore mirrors these
moves in three steps, without reproducing the core's stock rules:

1. **Buffer**: a delta on a kit combination that the module did not write itself is kept in memory
   for the current request.
2. **Claim**: the order hook of each path claims the buffered deltas of its own kit lines:
   `actionValidateOrder` (creation), `actionOrderStatusUpdate` / `actionOrderStatusPostUpdate`
   (state change), `actionOrderEdited` (edition), `actionProductCancel` (refund, return, cancel).
3. **Apply**: a claimed delta *d* on a kit line moves each component of that line's stored
   composition (§8) by *d* × quantity per kit; then the kit quantities are recomputed (§6.1).

Unclaimed deltas (an employee typing a kit quantity in the product page, an import, another
module) are not mirrored: the kit quantity is derived, and the next recomputation overwrites it.
The product page block says so (§9.5). The module's own writes are guarded so they do not trigger
themselves again.

Idempotence and concurrency:

- The quantity moved for each component of an order line is recorded in `order_composition`
  together with the move, so a claim handled twice for the same stock write is detected and not
  applied again.
- Component moves go through PrestaShop's stock API with a delta. That API reads the quantity then
  writes it back (`StockManager::updateQuantity()`, 8.2.7 and 9.x, phase 0 note §6): two
  simultaneous orders can lose an update. This is the core's behaviour for every product; the
  module does not make it worse and does not bypass the API (stock movements and hooks would be
  lost).
- The kit quantity is derived (§6.1) and written as an absolute value: a recomputation that reads
  stale component stock is corrected by the next one. The full resync (§6.4) also recomputes every
  kit quantity, so the system converges (eventual consistency).

### 6.4 Component changes

- Component stock change (`actionUpdateQuantity` on a component) → recompute the quantity of the
  kit combinations that use it (`component_index`).
- Component price or weight change (`actionProductUpdate`, `actionObjectCombinationUpdateAfter`,
  and the CQRS update paths of the new product page: to confirm in phase 0) → the kits that use
  it are only marked "to resync"; nothing is published while the component is being saved. A kit
  update takes seconds (phase 0 note §5), and one component can be used by several kits. The
  publish is then run by the cron resync, for kits whose model allows it and whose preview has no
  error, or by the administrator with a button.
- Component deleted or disabled → the affected kit combinations get quantity 0 and the kit is
  flagged with an error; nothing is deleted automatically (Q4).
- A full resync is also available from the back office and from the command line (cron).

## 7. Sync

### 7.1 Preview (dry run)

Computes everything and writes nothing. Shows, per option set: composition, price, weight,
reference, available quantity, errors and warnings, and the difference with what is in the shop
now (current price → new price, current weight → new weight…). Filters: errors only, changed only,
by option value. Export as CSV, which is useful to have new prices checked before they go live.

### 7.2 Publish

Allowed only when the preview has no error (warnings allowed). A publish is **not** one database
transaction, and cannot be: PrestaShop's commands write through the legacy `Db` connection, which
has no transaction API and is not Doctrine's connection, and they fire hooks of other modules
(phase 0 note §6). A long transaction on combination and stock tables would also block checkouts.
A publish is instead locked (§7.6), journaled, repeatable and split into batches. For each kit:

1. Existing combinations are matched by option-set signature: **updated in place**, ID kept.
2. Missing option sets → combinations created (through PrestaShop's combination commands).
3. Combinations whose option set is no longer generated → listed in the preview; deleted only if
   the administrator ticks "delete obsolete combinations" (otherwise quantity 0).
4. Price impact, weight impact, reference and quantity written; default combination kept if it
   still exists, else the first generated one.
5. Before step 1, a `sync_log` entry is opened with status *running* and the previous values of
   the combinations it will touch; it is closed as *succeeded* or *failed* with the counts.

**Batches.** Creating a combination takes 0.12 to 0.15 s and updating one 0.05 to 0.11 s (phase 0
note §5), so a few hundred combinations do not fit in one web request:

- *Start*: one request checks the preview, computes every combination and stores the result as the
  **plan** in the `sync_log` entry, with the previous values. The whole publish uses this plan, so
  every batch writes prices computed from the same data.
- *Batches*: the page sends one request per batch (about 25 combinations, adjusted to the time the
  previous batch took) and shows a progress bar. Each batch saves its progress in the log.
- *End*: the module computes the kit again and compares it with the plan. No difference → `synced`;
  a component or the model changed meanwhile → `to_resync`.
- *Resume*: closing the page or losing the connection stops the publish between two batches. The
  kit page then offers to resume the same plan, or to abandon it (log *failed*, restore possible).
- The command line (cron) runs the same batches in a loop, without the page.

While a publish runs, the shop shows new values for the combinations already written and old ones
for the others.

Running a publish again is safe: matching by signature makes every step idempotent (an existing
combination is updated, not created twice). A publish interrupted by a timeout or a fatal error
leaves its log *running*: the kit page shows it, and resuming it or the rollback (§7.5) brings the
kit to a known state.

### 7.3 Adding an option to an existing kit

Adding an option would change every option-set signature. To keep combination IDs, the module
first adds the new option's **default value** to every existing combination (native attribute
association), then creates the combinations for the other values. Removing an option works the
other way round: combinations that differ only by that option are merged into the one holding the
default value; the others are deleted after confirmation.

### 7.4 Manual drift

If someone edits a managed field (price impact, weight impact, reference) of a kit combination by
hand, the next preview finds it by comparing the shop's value with the value the module last wrote
(`kit_combination`), shows it as "changed by hand", and publishing overwrites it. The product
page block warns that these fields are managed by the module.

### 7.5 Rollback

From the sync log, "restore" writes back the stored previous values (price, weight, reference,
quantity) of the combinations that still exist. Deleted combinations are not recreated. Each model
save also creates a revision; an older revision can be restored, then previewed and published.

### 7.6 Concurrency

- **Editing** a model or a kit: optimistic lock. The editor sends the lock version it loaded; the
  save runs `UPDATE … SET lock_version = lock_version + 1 WHERE id = ? AND lock_version = ?` and
  fails with "changed by someone else, reload" when no row is updated. The whole model aggregate
  (options, values, parameters, lines) is saved in one short Doctrine transaction, module tables
  only. Saving a model without any change writes nothing: no revision, no kit to resync. When MySQL
  cancels a save because of another one (deadlock, lock timeout), nothing is kept and the message
  says to try again.
- **Publishing**, resync and rollback of a kit: one at a time per kit, through a MySQL named lock
  (`GET_LOCK`, name built from database, table prefix and kit ID, no wait). MySQL releases it if
  PHP dies, so a crash cannot leave the kit locked. Locks are taken one kit at a time and never
  nested, so they cannot deadlock. The named lock only lasts one request: it protects one batch.
  Between batches, the *running* `sync_log` entry holds the kit. It is opened under the named lock,
  so there is at most one per kit, and each batch checks that its own entry is still *running*. A
  second publish gets "a publish is already running". An entry without activity for 2 minutes is
  shown as interrupted, and can be resumed or abandoned.
- **End of a publish**: a component or the model can change after the final comparison (§7.2) and
  before the status is written. So the kit is loaded first, then the comparison runs, then the kit
  is saved with the lock version it was loaded with. Every change that needs a resync saves the kit,
  hence a new lock version, **even when the status stays the same**. If the save fails, the kit is
  loaded and compared again; it can never end `synced` with old values.
- **Hooks** (stock, orders) do not take the publish lock: they only read the stored compositions
  and write derived quantities, which converge (§6.3).

### 7.7 Kit status

| Status | Meaning | Set by |
|---|---|---|
| `new` | Adopted, never published | Adopt |
| `synced` | Last publish succeeded with the current model revision | Publish (succeeded) |
| `to_resync` | A component or the model changed since the last publish | Component hooks, model save, publish (data changed meanwhile) |
| `error` | Last publish failed, or a component is missing (§6.4) | Publish (failed), component hooks |

Transitions are methods of the kit aggregate (`markSynced()`, `markSyncedButOutdated()` when something
changed during the publish, `markToResync()`, `markError()`),
each checking its preconditions (e.g. `synced` needs a succeeded log for the current revision);
there is no free `setStatus()`. A kit never published stays `new` when a component changes, and
`error` stays until a publish succeeds. A plain enum and these methods are enough: the Symfony Workflow
component ships with PrestaShop 8 (full Symfony) but not with 9.x, so the module would have to
bundle it, for four states. The status is a
cache of facts the module can recompute (sync log, model revision, component checks), so a wrong
status is repaired by the next resync.

### 7.8 Out of scope

The module makes no network call and runs no asynchronous worker: no timeouts, retries, backoff,
circuit breaker, outbox or replay protection are needed. Deferred work is a persisted status
(`to_resync`) handled by the next back office action or the cron resync (§6.4), which is
idempotent.

## 8. Orders

- On order creation (`actionValidateOrder`), for each order line that is a kit combination, the
  module stores the composition **as it is at that moment** in `order_composition` (component
  product and combination IDs, reference, name, quantity per kit, total quantity). Later rule
  changes never alter past orders.
- Back office order page (`displayAdminOrderMain`): a "Components to prepare" block per kit line:
  quantity, reference, name and current stock of each component.
- Delivery slip (`displayPDFDeliverySlip`): the same list under the kit line (optional, model
  setting).
- Orders placed before a kit was adopted have no stored composition: the block says so and does
  not guess.

## 9. Back office

Menu: Catalogue › Kit Builder, with three pages. Administration screens follow the drSoft.fr
module conventions (Symfony controllers and Twig, PrestaShop grids, Vue 3 for the editors).

### 9.1 Models

Grid: name, number of kits using it, last revision, active. Actions: edit, export JSON, duplicate,
import JSON, delete (refused while kits use it).

### 9.2 Model editor

Tabs:

1. **Options**: choose attribute groups and values, short codes, default value, order.
2. **Parameters**: code, label, unit, default value.
3. **Lines**: ordered list; per line: label, resolver (fixed or table grid), attribute mapping,
   quantity formula (builder + advanced), condition builder; buttons to reorder, usable with the
   keyboard; enable/disable.
4. **Exclusions**: option sets not sold; one card for each rule, with the number of combinations it
   removes, and the number left to sell.
5. **Settings**: reference pattern, price rounding, dimension option, resync by cron or manual
   only, delivery slip option.

Saving validates the model structure (unknown codes, circular `line()` references, empty
resolvers), checks that the attributes and the component products still exist in the shop (a disabled
product is only a warning), and creates a revision. The same checks run while the model is edited,
without saving it. A model with an error is not saved: there is no draft. Results per combination
are checked in the kit preview, not here.

A new model is stored by its first valid save, never before. The page that creates it makes a random
key: a second request with the same key saves the model already created. A save identical to the stored
model succeeds and writes nothing, whatever version was read. When the session has expired, the editor
keeps its content and opens a new tab to sign in: the editor opened there for the same model sends its
valid addresses to the first tab. They hold a token, so they go to that window only.

### 9.3 Kits

Grid: product (name, ID), model, parameters, status (§7.7), number of combinations, last sync. The
link to the product is on the page of the kit (§9.4). Actions: preview, publish, resync, history, detach.

**Attach a product**: pick an existing product and an active model. Only the link is stored: nothing
changes in the shop, and detaching the product undoes it. Refused when the product is already a kit,
is a pack or a virtual product (PrestaShop gives them no combinations), or is used by an active line
of a model (§5.3). Then, in the preview (§7.1), the module matches the product's
current combinations to option sets (signatures) and lists what it would create, update or
delete before anything happens.

### 9.4 Kit page

Link to the product, parameter values (an empty field takes the value of the model), preview table (§7.1), publish button, sync history with restore.

### 9.5 Product page block

In the product page "Modules" tab (`displayAdminProductsExtra`): "This product is managed by Kit
Builder (model X)", status, last sync, link to the kit page, and the list of fields the module
overwrites (combination price impact, weight impact, reference, quantity).

### 9.6 Export and import

PrestaShop's "Reset" and "Uninstall" keep their standard behaviour: they delete the module data
(§12). Two JSON exports let the administrator keep it:

- **One model**, usable on another shop. Attribute groups, values and products have other IDs there,
  so the file also describes them. An import always creates a new model; the same file sent twice from
  one page makes one model. Items are found again this way, never by their ID alone:
  - attribute groups by their internal name, values by their name in the group. Names are compared
    without regard to case, in the default language of the shop, or else in another language that the
    file has too;
  - products by their reference, or by their name when the exported product has no reference. A
    reference that the shop does not have is a missing product, even if another one has the same name;
  - combinations by their attributes.

  The import is refused, with the whole list, when an item is missing, or when several ones match and
  none is the exported item itself (same ID, names and reference). Disabled lines follow the same rule. A
  model whose items were deleted from the shop is not exported: its file could not be imported.
- **Full backup**: models with their revisions, kits, compositions of past orders and sync log.
  It is restored on the same shop only, into an empty module, because it holds product,
  combination and order IDs. The import checks the file version, then writes everything in one
  transaction or nothing.

Files hold no customer data. An imported file is untrusted input: size limit, strict validation of
its structure, then the same checks as the editor.

### 9.7 Permissions

Native back office tab permissions: view and export (read), create, duplicate and import (create), edit models
and kits (update), publish (update), delete (delete). Each page is its own tab (Kits, Models,
Diagnostics), so access can be granted per page. Every action checks its permission on the server (`@AdminSecurity`); a missing permission
denies (fail closed). Writes also check that multistore is still disabled: it is refused at
installation, but can be enabled afterwards, and then the module refuses to write instead of
writing into one shop's context.

## 10. Technical design

### 10.1 Stack

Same conventions as the other recent drSoft.fr modules:

- PHP 8.1+, `declare(strict_types=1)`, PSR-4 autoload through Composer, `drsoft-fr/prestashop-module-helper`.
- Layers: `Domain` (rules, formula engine, composition resolver: plain PHP, no PrestaShop call,
  fully unit-tested), `Application` (commands, handlers, DTOs, ports), `Infrastructure` (Doctrine
  DBAL repositories, PrestaShop adapters for products, combinations, stock and orders, installer),
  `UI` (admin controllers, grids, forms, hook controllers).
- `Domain` is sorted like the other drSoft.fr modules: `Entity` (kit, kit model), `Exception`,
  `Repository` (interfaces, with the first repository), `Service`, `ValueObject/<concept>`; the
  formula language stays together in `Formula`.
- `Application/Normalizer` holds the only JSON form of a model, because the repository, the editor
  and the export all use it. It refuses unknown fields instead of losing them, so a new version of
  the module that adds or removes a field must also convert the stored models. It takes the place of DTOs and a factory.
- Admin: Symfony controllers + Twig, PrestaShop Grid for lists, JSON API controllers for the
  editors; Vue 3 + Pinia + Reka UI (behaviour only, MIT; the look comes from the
  back office classes), built with Vite into `views/` (no front-office build).
- Writes to products and combinations go through PrestaShop's CQRS commands when they exist
  (`UpdateCombinationCommand`, `GenerateProductCombinationsCommand`, `DeleteCombinationCommand`,
  `UpdateCombinationStockAvailableCommand`), falling back to the legacy `Combination` and
  `StockAvailable` classes only where no command exists (e.g. adding one attribute to an existing
  combination, §7.3).
- English for code, comments and logs; French translations shipped for the back office.
- Packaging with a `Makefile` (`make test`, `make package`), archive without `_dev`, tests or docs.

### 10.2 Hooks

| Hook | Use |
|---|---|
| `actionUpdateQuantity` | Buffer deltas on kit combinations (§6.3); recompute kits when a component's stock changes |
| `actionValidateOrder` | Store the order composition, claim the creation deltas |
| `actionOrderStatusUpdate`, `actionOrderStatusPostUpdate` | Open and close the order context of a state change, claim its deltas |
| `actionOrderEdited` | Store the composition of added kit lines, claim the edition deltas |
| `actionProductCancel` | Claim the refund, return or cancel delta of one order line |
| `actionProductUpdate`, `actionObjectCombinationUpdateAfter`, `actionObjectCombinationDeleteAfter`, `actionObjectProductDeleteAfter` | Mark kits "to resync" or in error when a component changes |
| `displayAdminProductsExtra` | Product page block |
| `displayAdminOrderMain` | Components to prepare |
| `displayPDFDeliverySlip` | Components on the delivery slip |

### 10.3 Performance

A kit has a few hundred combinations; a model has a few lines. Resolution is in memory: load
component prices, weights and stock once per sync.
Writes go through PrestaShop's commands per combination, in batches (§7.2). Recomputations triggered by a
component stock change only touch the kit combinations listed in `component_index`, and are
deduplicated per request.

### 10.4 Logging and errors

Errors are logged through PrestaShop's logger with the kit, model and option set, and the
`sync_log` ID as correlation ID, so one publish can be followed from the kit page to the logs.
Attaching a product, changing its parameters and detaching it are logged there too, with the employee.
Every publish, resync and rollback has a `sync_log` entry (who, when, trigger, result, previous
values): that is the audit trail. A failed publish leaves its entry *failed* with the error and the
previous values, from which the kit can be restored (§7.5).

## 11. Compatibility notes

Code read in 8.1.7, 8.2.7, 9.0.3, 9.1.5, 9.2.0-rc.1 and 9.2.2; module run on 8.1.7, 8.2.7 and 9.2.2
([PHASE-0-TECHNICAL-CHECKS.md](PHASE-0-TECHNICAL-CHECKS.md) §6):

- PrestaShop 8.x runs Symfony 4.4, Doctrine DBAL 2.13, Twig 3.4; 9.x runs Symfony 6.4, DBAL 3.9.
  Code at PHP 8.1 language level, DBAL calls valid in both, Twig 3.4 features only.
- Admin controllers extend `FrameworkBundleAdminController` (present in 8.x and 9.x, deprecated
  in 9.0) with constructor-injected services; services declared in YAML.
- Combination CQRS commands (create, update, stock, delete) and their setters.
- `actionUpdateQuantity` with `delta_quantity` on every stock write, without the order.
- Order hooks around the stock writes (creation, state change, edition, refund and return).
- New product page writes go through `ObjectModel::update()`, so the generic `actionObject…`
  hooks fire for products and combinations.
- `displayAdminProductsExtra` is rendered in the new product page's Modules tab.

## 12. Limits of v1

- InnoDB tables, whatever engine the shop is set to: the module relies on foreign keys and
  transactions, which MyISAM ignores without any error. The Diagnostics page checks it.
- Single shop. Tables carry no `id_shop`; a multistore shop is refused at installation.
- Uninstalling deletes all the module's data, order compositions and sync history included
  (kit products and their combinations stay). To keep the data, disable the module instead: a
  disabled module keeps its tables.
- No combination images (v2).
- No generated EAN/UPC.
- The ecotax of the components is not part of the kit price: with ecotax enabled, set it on the kit
  product.
- No storefront change: the product page shows standard combinations. A "what's in the kit"
  block on the product page is a possible v2 (it would need a template, not a style sheet).

## 13. Open questions

| # | Question | Proposed default |
|---|---|---|
| Q1 | Kit price from component base prices, or including the components' own discounts? | Base prices |
| Q2 | Rounding of the computed kit price? | To the cent |
| Q3 | Auto-sync when a component price changes, or wait for the administrator? | Decided (2026-12-26): never while saving the component; marked "to resync", then cron or button (§6.4) |
| Q4 | Component deleted or disabled: quantity 0 and flag, or remove the combinations? | Quantity 0 + flag |
| Q5 | Show the component list on the delivery slip? | Yes, per model |
| Q6 | Several kit products for one model with different component ranges: second model, or a parameter-driven table? | Second model, duplicated |
| Q7 | Kit stock derived from components, or a fixed quantity for kits whose components are not stock-managed? | Derived; fixed only when no component tracks stock |
| Q8 | Recompute kit quantities at once when a component's stock changes (§6.3, §6.4), or defer it? An order that uses a component shared by many combinations could write hundreds of quantities during checkout | To decide before phase 6, after measuring stock writes. Proposed: write only the quantities that change, and defer the rest |
