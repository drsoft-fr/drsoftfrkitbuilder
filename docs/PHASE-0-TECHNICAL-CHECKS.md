# Phase 0 — Technical checks

Answers to the phase 0 questions of [ROADMAP.md](ROADMAP.md), read in the PrestaShop core source.
File paths are relative to the PrestaShop root.

| Version | Status |
|---|---|
| 8.2.7 | Checked (§1 to §5) |
| 9.0.3, 9.1.5, 9.2.0-rc.1 | Checked: same answers, differences in §6 |
| 9.2.2 | Compared with 9.2.0-rc.1 on the files this note relies on: same answers. `validateOrder()` now holds a lock per cart; the order of stock writes and hooks is unchanged |
| 8.1.7 | Compared with 8.2.7 on the files this note relies on: combination, stock, module and admin controller code identical, same Symfony, DBAL and Twig versions. `actionPaymentModuleProductVarTplAfter` does not exist in 8.1.7: do not depend on it |

Line numbers change between versions; the answers below name methods, not lines.

## 1. Stock changes of a kit combination in an order context

### 1.1 Every stock change fires `actionUpdateQuantity`, with a delta, but no order

All order paths below change stock through `StockAvailable::updateQuantity()`, which delegates to
`PrestaShop\PrestaShop\Core\Stock\StockManager::updateQuantity()`. That method fires:

```php
'actionUpdateQuantity', [
    'id_product' => ..., 'id_product_attribute' => ..., 'quantity' => <new quantity>,
    'delta_quantity' => <delta>, 'id_shop' => ...,
]
```

(`src/Core/Stock/StockManager.php`, `updateQuantity()`). `StockAvailable::setQuantity()` and the
back office combination stock updater (`src/Adapter/Product/Combination/Update/CombinationStockUpdater.php`)
fire the same hook with `delta_quantity` too.

**The hook carries no order ID and no reason.** The `id_order` and movement reason passed by
some callers go to the stock movement only, not to the hook. From the hook alone, a delta caused
by an order cannot be told apart from an employee typing a quantity in the product page.

### 1.2 Each order path has its own hook around its stock writes

| Path | Stock write | Order hook, and when it fires |
|---|---|---|
| Order creation (front and back office) | `OrderDetail::createList()` → `updateProductQuantityInStock()`: −quantity per line, skipped if the initial state is canceled or error (`classes/order/OrderDetail.php`) | `actionValidateOrder`, **after** the writes. `PaymentModule::validateOrder()` first creates every order of the cart (one per package) with their lines, then loops over the orders and fires `actionValidateOrder` for each one, then `changeIdOrderState()` (`classes/PaymentModule.php`) |
| Order state change | `OrderHistory::changeIdOrderState()`: −quantity when becoming logable, +quantity when becoming unlogable or canceled (`classes/order/OrderHistory.php`) | `actionOrderStatusUpdate` **before** the writes, `actionOrderStatusPostUpdate` **after** |
| Back office order edition: change a line quantity, add a product, delete a line | `src/Adapter/Order/OrderProductQuantityUpdater.php` (`updateStocks()`, `reinjectQuantity()`); new lines through `OrderDetail::createList()` | `actionOrderEdited` **after** (`UpdateProductInOrderHandler`, `AddProductToOrderHandler`, `DeleteProductFromOrderHandler`) |
| Partial refund, standard refund, return with restock | `AbstractOrderCommandHandler::reinjectQuantity()`: +quantity | `actionProductCancel` **after**, with `id_order_detail` and `cancel_quantity` (`IssuePartialRefundHandler`, `IssueStandardRefundHandler`, `IssueReturnProductHandler`) |
| Cancel product (order not paid yet) | Through `changeIdOrderState()` to the canceled state, and line quantity changes | `actionProductCancel` and the state change hooks (`CancelOrderProductHandler`) |

### 1.3 Consequence for the design

The specification assumed the module could recognise order-related deltas in
`actionUpdateQuantity`. It cannot. The chosen design, which does not depend on reproducing the
core's stock rules:

1. **Buffer.** In `actionUpdateQuantity`, a delta on a kit combination that the module did not
   write itself is stored in an in-memory buffer for the current request: (product, combination,
   delta). Nothing is applied yet.
2. **Claim.** The order hooks claim the buffered deltas that belong to their order lines:
   - `actionOrderStatusUpdate` opens an order context; `actionOrderStatusPostUpdate` claims the
     deltas buffered since then for that order's kit lines;
   - `actionValidateOrder` claims, for its order, the buffered deltas matching its kit lines
     (product, combination and −quantity). With several orders from one cart, each order claims
     its own lines;
   - `actionOrderEdited` claims the deltas buffered for that order's kit lines;
   - `actionProductCancel` claims the delta for its `id_order_detail`.
3. **Apply.** A claimed delta *d* on a kit line is applied to each component of that line's stored
   composition (spec §8): component delta = *d* × quantity per kit. Then the kit quantities that
   use those components are recomputed.
4. **Unclaimed deltas** (employee edits of a kit quantity, imports, other modules) are not
   mirrored to the components. The kit quantity is derived, so the next recomputation overwrites
   it; the product page block says so.

This mirrors exactly what PrestaShop did to the kit, whatever the order state rules are, and
keeps working if those rules change between versions, as long as the hooks above still fire.

Edge cases for the phase 7 tests: two orders of one cart holding the same kit combination;
order created directly in a canceled state (no stock write, nothing to claim); bulk state change
of several orders in one request (each change has its own Update/PostUpdate pair); order edition
that adds a kit line (composition must be stored at `actionOrderEdited`, before the claim).

## 2. Hooks fired when a component changes in the new product page

The new product page writes through CQRS handlers and repositories
(`src/Adapter/Product/Repository/ProductRepository.php`,
`src/Adapter/Product/Combination/Repository/CombinationRepository.php`). Their partial updates go
through `AbstractMultiShopObjectModelRepository::partiallyUpdateObjectModelForShops()` →
`updateObjectModel()` → `ObjectModel::update()`.

So, for a component:

| Change | Hooks |
|---|---|
| Product price, weight, reference… | `actionObjectProductUpdateBefore/After` (generic `ObjectModel`), `actionProductSave`, `actionProductUpdate` (`Product::update()`) |
| Combination price impact, weight impact, reference… | `actionObjectCombinationUpdateBefore/After` (generic `ObjectModel`; `Combination::update()` fires no specific hook) |
| Stock | `actionUpdateQuantity` (§1.1) |
| Combination deleted | `actionObjectCombinationDeleteAfter` |
| Product deleted | `actionObjectProductDeleteAfter`, `actionProductDelete` |

The module's own writes fire the same hooks: they must be guarded (re-entrance flag) so that a
sync does not trigger itself.

## 3. Writing combinations

Commands available in 8.2.7 (`src/Core/Domain/Product/Combination/Command/`):
`GenerateProductCombinationsCommand`, `UpdateCombinationCommand`, `DeleteCombinationCommand`,
`BulkDeleteCombinationCommand`, `UpdateCombinationStockAvailableCommand`,
`SetCombinationImagesCommand`, `RemoveAllCombinationImagesCommand`,
`UpdateCombinationSuppliersCommand`.

- **Create**: `GenerateProductCombinationsCommand(productId, groupedAttributeIds, shopConstraint)`
  builds the cartesian product of the given attribute groups and **skips combinations that already
  exist** (`src/Adapter/Product/Combination/Create/CombinationCreator.php`). To create one precise
  option set (exclusions, spec §5.6), pass one attribute per group.
- **Update**: `UpdateCombinationCommand` has setters for `impactOnPrice`, `impactOnWeight`,
  `reference`, `isDefault`, and more. Each field is written only if set.
- **Stock**: `UpdateCombinationStockAvailableCommand` with `setFixedQuantity()` (the module sets
  the derived quantity) or `setDeltaQuantity()`.
- **Delete**: `DeleteCombinationCommand`, `BulkDeleteCombinationCommand`.
- **Add an attribute to an existing combination** (spec §7.3): no command. Legacy
  `Combination::setAttributes(array $attributeIds)` deletes the combination's attribute
  associations and inserts the new list, keeping the combination ID, and fires
  `actionAttributeCombinationSave`. The module passes the full new list (old attributes + the
  default value of the new option).

## 4. Admin controllers

- 8.2.7 runs Symfony 4.4. `PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController` is the
  only base class; some of its helpers are deprecated since 8.0 or 8.1 (e.g. use
  `$this->getConfiguration()`).
- 9.x runs Symfony 6.4 and adds `PrestaShopBundle\Controller\Admin\PrestaShopAdminController`
  (service subscriber, typed context getters). `FrameworkBundleAdminController` is still there,
  marked "deprecated since 9.0, to be removed in future versions (10+ at least)".
- Decision: the module's controllers extend `FrameworkBundleAdminController`, the only class
  present in both, and use only what works on both: rendering, JSON responses, redirects,
  services **injected in the constructor** (controllers declared as services), never
  `$this->get()`. Moving to `PrestaShopAdminController` is a task for when 8.x support is dropped.
  The phase 1 skeleton checks one such controller on 8.2 and 9.x.
- Constructor: `FrameworkBundleAdminController::__construct()` exists in 8.2.7 only (deprecated
  since 8.1; it only sets `$this->configuration`). It is gone in 9.x, so the module's controllers
  never call `parent::__construct()`.
- Container: 9.x (Symfony 6.4) throws when an `AbstractController` service has no container
  ("did you forget to define it as a service subscriber?"); 8.2.7 (Symfony 4.4) injects it with a
  deprecation. 9.x `ModuleControllerRegisterPass` autoconfigures module controllers, but finds
  them by matching `class X extends FrameworkBundleAdminController` in the file text: a controller
  that extends an intermediate base class is missed. So every controller extends
  `FrameworkBundleAdminController` directly (shared code in a trait).
- Do **not** set `autoconfigure: true` on the controller services: on 8.x it makes them service
  subscribers with a reduced container (Symfony 4.4 `AbstractController::getSubscribedServices()`
  has no `translator`, no PrestaShop service), and 8.x `FrameworkBundleAdminController` helpers
  that call `$this->container->get()` (`trans()`, `getContext()`, hooks…) fail. 9.x overrides
  `setContainer()` to keep both containers. Controllers inject what they need instead
  (translator included).
- Security: 9.x removes the `@ModuleActivated` annotation. `@AdminSecurity` stays: in 8.2.7 it is
  the only form; in 9.x the docblock annotation is still read (deprecated) beside the new
  `#[AdminSecurity]` attribute (`PrestaShopBundle\Security\Attribute\AdminSecurity`, absent from
  8.x). The module uses the docblock annotation only, read by both. Switching to the attribute is
  part of dropping 8.x.
- Twig: the base template extends `@PrestaShop/Admin/layout.html.twig` and fills `content`,
  `stylesheets` and `javascripts`, present in both layouts (8.2.7 builds it from the legacy Smarty
  layout, 9.x from `Layout/default_layout.html.twig`).

## 5. Performance

Measured with the phase 1 tool: Catalogue › Kit Builder ›
Diagnostics › Combination benchmark (debug mode only). It creates a temporary attribute group with
N values and a disabled product, runs `GenerateProductCombinationsCommand`, then one
`UpdateCombinationCommand` per combination (price, weight, reference), then deletes both, and shows
the time per step and the peak memory. Results to record here:

| Version | Combinations | Generate (ms) | Update (ms) | Peak memory (MB) |
|---|---|---|---|---|
| 8.1.7 | 300 | 36,296 | 19,840 | 34 |
| 8.2.7 | 300 | 35,433 | 15,753 | 48 |
| 9.2.2 | 300 | 44,479 | 33,905 | 32 |

8.1.7: local Docker shop with the demo catalogue, debug mode, one run (2026-12-26). About 121 ms
per combination created and 66 ms per combination updated. Other steps: attribute values
43,627 ms, product 369 ms, cleanup 54,248 ms.

8.2.7: local Docker shop, debug mode, one run (2026-12-26). About 118 ms per combination created
and 53 ms per combination updated. The other steps belong to the benchmark, not to a publish:
300 attribute values created in 50,660 ms, product created in 741 ms, cleanup in 38,156 ms.

9.2.2: local Docker shop with the demo catalogue, debug mode, one run (2026-12-26). About 148 ms
per combination created and 113 ms per combination updated. Other steps: attribute values
55,323 ms, product 409 ms, cleanup 50,843 ms. The shops have different catalogues and modules, so
the figures do not compare the versions.

Stock writes (`UpdateCombinationStockAvailableCommand`) are not measured.

Memory is not a concern; time is: a publish of a few hundred combinations takes tens of seconds,
too long to rely on a single web request.

## 6. PrestaShop 9.x compared with 8.2.7

| Point | 8.2.7 | 9.0.3 / 9.1.5 / 9.2.0-rc.1 |
|---|---|---|
| `actionUpdateQuantity` parameters | `id_product`, `id_product_attribute`, `quantity`, `delta_quantity`, `id_shop` | Same |
| Stock write at order creation | `OrderDetail::updateProductQuantityInStock()`, skipped for canceled/error initial state; skipped for products under advanced stock | Same, without the advanced stock branch |
| Order creation sequence | All orders of the cart created (stock written), then per order `actionValidateOrder`, then `changeIdOrderState()` | Same. 9.1 and 9.2 add a second creation branch (all packages in one order); both branches create every order before the `actionValidateOrder` loop |
| State change | `actionOrderStatusUpdate` → stock writes → `actionOrderStatusPostUpdate` | Same |
| Order edition | `actionOrderEdited` after the writes, in the update, add and delete handlers | Same |
| Refund, return, cancel | `reinjectQuantity()` then `actionProductCancel` | Same |
| Product and combination updates | Through `ObjectModel::update()`; `actionProductUpdate` and generic `actionObject…` hooks | Same |
| Stock write by delta | `StockManager::updateQuantity()` reads `StockAvailable`, adds the delta, calls `update()`: read-modify-write, not atomic | Same |
| Combination writes and transactions | Through legacy `Db` (`DbPDO` opens its own PDO, no transaction API), not Doctrine's connection; hooks of other modules fire | Same |
| Symfony Workflow component | Shipped (full `symfony/symfony`) | Not shipped |
| Module controller registration | No compiler pass; Symfony 4.4 injects the full container with a deprecation | `ModuleControllerRegisterPass` autoconfigures classes whose file says `extends FrameworkBundleAdminController` |
| Combination commands | 8 commands, same setters (`setImpactOnPrice`, `setImpactOnWeight`, `setReference`, `setIsDefault`, `setFixedQuantity`, `setDeltaQuantity`) | Same names, same constructor of `GenerateProductCombinationsCommand`; creator still skips existing combinations |
| `Combination::setAttributes()` | Present | Present |
| `displayAdminProductsExtra`, `displayAdminOrderMain`, `displayPDFDeliverySlip` | Present | Present |
| Admin base controller | `FrameworkBundleAdminController` | `PrestaShopAdminController` added; `FrameworkBundleAdminController` deprecated (§4) |
| Symfony | 4.4 | 6.4 |
| Doctrine DBAL | 2.13 | 3.9 |
| Twig | 3.4 | 3.20 to 3.27 |
| PHP supported by the installer | 7.2.5 to 8.1 | 8.1 to 8.4 (9.0), 8.1 to 8.5 (9.1, 9.2) |

Constraints for the code:

- **PHP 8.1 language level only**: it is the only version all targets run (8.2.7 stops at PHP
  8.1). No readonly classes, no DNF types, no constants in traits, no typed class constants.
- **DBAL calls valid in 2.13 and 3.9**: `Connection::executeQuery()`, `executeStatement()`,
  `fetchAllAssociative()`, `fetchAssociative()`, `fetchOne()`. The query builder is used to build
  SQL only (`getSQL()`, `getParameters()`); its `executeQuery()` does not exist in 2.13 and its
  `execute()` is deprecated in 3.x.
- **Twig 3.4 features only** in templates.

## 7. Changes made to the specification

- §6.3 rewritten with the buffer / claim design of §1.3.
- §10.2 hooks list completed (`actionOrderStatusUpdate`, `actionOrderEdited`,
  `actionObjectCombinationUpdateAfter`).
- §11 updated with what was checked in 8.2.7 and 9.x, and the code constraints of §6.
