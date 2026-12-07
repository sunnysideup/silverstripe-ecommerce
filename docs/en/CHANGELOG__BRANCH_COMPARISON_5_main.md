# Breaking changes: 5 -> main

Compared: `5` (762a8dc) -> `main` (24a9566), generated 2026-12-07.

## Summary

`main` targets Silverstripe 6 (framework ^6.3.10, cms ^6.0, lumberjack ^4.1). Sites on Silverstripe 4/5 cannot use it. Several of this module's own APIs changed too: build tasks, CMS admin classes, validators, form fields and the `EcommerceRole` extension.

## Breaking changes

### PHP

- **Build tasks rewritten for Silverstripe 6 (all `src/Tasks/*`).**
  - `run($request)` is replaced by `execute(InputInterface, PolyOutput): int`.
  - Each task now has a `$commandName` and takes CLI options such as `--limit`, `--fix`, `--confirm` and `--cancel`, instead of GET variables.
  - `$title` is now `protected string` and `$description` is now `protected static string`.
  - Calls such as `$task->run(null)`, `->runSilently()` and `run_on_demand()` no longer work.
  - Several tasks lost their `$segment` and URL behaviour.
  - `EcommerceTaskDeleteAllOrders` and `EcommerceTaskDeleteProducts` now require `--confirm`.
  - `EcommerceTaskLinkProductWithImages::Link()` and `nextBatchLink()` changed or were removed.
  - Migrate custom callers and subclasses to `execute()`.
- **`EcommerceDatabaseAdmin` and `EcommerceDatabaseAdminDebugView`.**
  - They now extend the Silverstripe 6 `TaskRunner` and `DebugView`.
  - `renderFooter()` is replaced by `writeFooter()`.
  - Tasks are run through `InputDefinition`, `ArrayInput` and `PolyOutput`.
- **`CMSPageAddControllerProducts` now extends `CMSMainAddForm`.**
  - The parent class changed from `CMSPageAddController`.
  - `PageTypes()` is renamed `RecordTypes()`.
  - Custom overrides of `PageTypes()` need updating.
- **New `EcommerceDBConfigAdmin` (`SingleRecordAdmin`).**
  - `EcommerceDBConfig` was removed from `StoreAdmin::$managed_models`.
  - Links to the config via `StoreAdmin` break.
  - Code that expected it as the first `StoreAdmin` model needs updating.
- **`EcommerceRole` is now an `Extension`, not a `DataExtension`.**
  - `canDelete()` now returns `null` instead of calling the parent.
  - `afterMemberLoggedIn()` is renamed `onAfterMemberLoggedIn()`.
  - `PermissionProviderFactory` now uses `setEmail`, `setFirstName`, `setSurname` and `CreateGroupAndMember()`. New config keys are required: `admin_group_user_email`, `admin_group_user_first_name`, `admin_group_user_surname`, and the equivalent `assistant_group_user_*` keys on `EcommerceRoleAssistant`.
  - New method `find_or_create_guest_member_for_order()`.
- **`EcommerceSiteTreeExtension` now extends `Extension`.**
  - It previously extended `SiteTreeExtension`.
  - Hook signatures may differ.
- **Validators now extend `RequiredFieldsValidator`.**
  - This applies to `OrderForm*Validator`, `ShopAccountFormValidator` and `ProductSearchFormValidator`.
  - The parent class changed from `RequiredFields`.
  - Custom subclasses must adapt.
- **`EcommerceCreditCardField::validate()` and `ExpiryDateField::validate()`.**
  - They now take no arguments and return `ValidationResult`.
  - The old signature was `validate($validator)` returning bool.
  - Subclasses and callers must update.
  - The credit card Luhn check was also rewritten.
- **`i18n_plural_name()` is renamed `plural_name()`** on all DataObject and Page classes in this module. Overrides of the old name must be renamed.
- **Visibility changes.**
  - `OrderAddress::fieldPrefix()` (and the `BillingAddress` and `ShippingAddress` overrides) are now `protected`.
  - `OrderModifier::onBeforeWrite()` is now `protected`.
  - `Referral::onBeforeWrite()` is now `protected`.
  - `Product::onAfterPublish()`, `onBeforeDelete()` and `onAfterDelete()` are now `protected`.
  - `ProductGroup::onAfterPublish()` and `onBeforeDelete()` are now `protected`.
  - `EcomQuantityField::getQuantityLink()` is now `public`.
- **Return types added.**
  - `ShoppingCart::debug()` now returns `ModelData|string`.
  - `ShoppingCartController::debug()` is renamed `Debug()`.
  - `debug()` now returns `string` on `Order`, `OrderAttribute`, `OrderItem`, `OrderModifier`, `EcommercePayment`, `EcommerceCurrency`, `Product`, `OrderAddress`, `OrderStatusLog`, `OrderEmailRecord` and `ProductController`.
  - `validate()` now returns `ValidationResult` on `EcommerceCurrency` and `OrderStep`.
  - `ProductSearchForm::forTemplate()` now returns `string`.
  - `BuyableFieldType::scaffoldFormField()` and `compositeDatabaseFields()` have typed signatures.
- **`EcommerceConfigAjaxDefinitions` and `ProductsAndGroups\Debug` now extend `ModelData`.** They previously extended `ViewableData`.
- **`EcommercePayment` abstract methods now throw.** `getPaymentFormFields()`, `getPaymentFormRequirements()` and `processPayment()` throw `RuntimeException` instead of `user_error`. `GetParentDetails`, `OrderModifier` and `Order::sendEmail` also throw exceptions (`InvalidArgumentException` or `RuntimeException`) instead of fatal user errors.
- **Constructors and properties.**
  - Constructor promotion removed these properties' separate declarations. They are still accessible, but `AttemptLimiter`, `GetParentDetails`, `BuyableSelectField`, `SelectOrderAddressField`, `OrderFormPayment`, the print-all buttons and `Debug` now use promoted constructor properties.
  - `OrderFormPayment::__construct`'s `$order` is now a required promoted property. It was previously assigned inside the body.
  - `EcommercePaymentResult::$value` is now promoted.
- **Changed behaviour.**
  - `ShoppingCart::getExistingItem()` builds its query differently.
  - `DestructiveTaskGuard::mayRun()` now falls back to the current controller's request and refuses to run when there is no request.
  - `ProductGroupController::getUserPreferencesTitle()` and `getFinalProductList()` now use `$this->data()->getProductGroupSchema()`.
  - `BaseApplyer` now quotes params with `DB::quoteString`.
  - `ProductGroupController::getLinkTemplate()` falls back to the parent `Link()` when no preferences object exists.
  - `ExchangeRateProvider` and other classes use stricter types.
- **Search model fields.**
  - Search field definitions in `Order`, `OrderEmailRecord` and `OrderItem` now use `field` and class-name filters.
  - The `TableSubTitle` search field was removed from `OrderItem::$searchable_fields` and `OrderModifier::$searchable_fields`.
- **Payment test classes and similar models have explicit `$table_name`s.**
  - Affected classes: `EcommercePaymentTest*`, `OrderStatusLog*`, `OrderStep*` subclasses and `ProductOrderItem`.
  - See Database below.

### Database

- Explicit `$table_name` was added to these classes: `EcommercePaymentTest`, `EcommercePaymentTestFailure`, `EcommercePaymentTestPending`, `EcommercePaymentTestSuccess`, `OrderStatusLogArchived`, `OrderStatusLogCancel`, `OrderStatusLogDispatch`, `OrderStepArchived`, `OrderStepConfirmed`, `OrderStepCreated`, `OrderStepPaid`, `OrderStepSendAdminNotification` and `ProductOrderItem`. If the previous table names differed (for example namespaced names), data will not be found. Check and rename tables (unconfirmed).
- `EcommerceDBConfig.PhoneNumberForShop` now uses the `Sunnysideup\PhoneField\...\PhoneField` class type instead of the string `'PhoneField'`. The field type may need re-resolving.
- Silverstripe 6 core schema changes apply (Versioned, Member and others). Run `dev/build`.

### Templates

- Old `<% _t("X","y") %>` translation syntax is replaced by `<%t X 'y' %>` throughout. Overridden theme templates mixing the old syntax still work. The new Silverstripe 6 `<%t %>` syntax is required, and `_t()` is not supported in SS6.
- `Sidebar_Cart_Inner.ss` and `Order_Content_Editable_BuyableTitle.ss` now use `$BuyableLink`, not `$Link`, and add `data-popup="true"`. Items without `BuyableLink` now render without a link.
- `Order_Content_Editable_OrderItemRow.ss` form action changed from `$RemoveLink` to `$RemoveAllLink`.
- `Order_OutstandingTotal.ss` was restructured. The pending-payment, paid and cancelled states are now handled at the top, and the markup and messages differ. Overrides need re-merging.
- `Order_AddressBillingFullString.ss`, `Order_AddressShippingFullString.ss`, `ProductActionsInner.ss` and `AccountPastOrders.ss` have simplified markup, and the SecurityID value is now empty when `AddSecurityIdToLinks` is false.
- `ProductActionsInner.ss` button labels are now translated through `<%t %>`.
- `EcommerceDatabaseAdmin` template rendering and `EcommerceDatabaseAdminDebugView` output changed, including the new footer.

### Configuration

- Page and class config renamed to the Silverstripe 6 names: `$icon` is now `$cms_icon`, and `$description` is now `$class_description` on `Product`, `ProductGroup`, `ProductGroupSearchPage`, `CartPage`, `CheckoutPage`, `OrderConfirmationPage` and `AccountPage`. YAML or subclass overrides using the old keys are ignored.
- New `scaffold_cms_fields_settings` on page classes changes the CMS field scaffolding of `Product`, `ProductGroup`, `CartPage` and others. CMS forms are now scaffolded and customised, so custom `getCMSFields` extension code that depends on specific fields may break.
- `EcommerceDBConfig` CMS tab `Advanced` was removed, so fields added to `Root.Advanced` may break.
- New admin `EcommerceDBConfigAdmin` (`/admin/ecommerce-db-config`, menu "Ecom Basics") adds a new menu entry and permission.
- New `EcommerceRole` and `EcommerceRoleAssistant` config keys for the default admin and assistant user (see PHP above).
- `_config.php` still removes the menu item for `CMSPageAddControllerProducts` when the request starts with `/admin/`.

### Composer

- Requires `silverstripe/framework ^6.3.10` and `silverstripe/cms ^6.0`. Silverstripe 4 and 5 are no longer supported.
- `silverstripe/lumberjack` is now `^4.1` (was `^2.0 || ^3.0`).
- `bummzack/sortablefile` is now `^3.0` (was `^2.0`).
- `pelago/emogrifier` is now `^8.0@stable` (was `^8.1`).
- All `sunnysideup/*` dependencies moved from `5.x-dev` to `dev-main`.
- Removed `sunnysideup/perfect_cms_images`. Classes or config relying on it break.
- Removed `symbiote/silverstripe-grouped-cms-menu` from `require`. It is still listed in `suggest`, and a VCS repository for `biwac-websolutions-ag/silverstripe-grouped-cms-menu` was added.
- `sunnysideup/flush` moved from `suggest` to `require`.
- PHP 8.3 or later is likely required (typed class constants such as `private const int` are used) (unconfirmed).
