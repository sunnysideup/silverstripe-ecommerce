Please contact us for more information.  For selected projects, we can provide you with two hours of free of charge help to get started with this module.

## Product list page links

The html of a product list, including its page links, is cached and shown to every visitor. So the links only carry the get
variables that change the list: `start` and the `getVariable` of each sort, filter, search, group filter and display option
(`ProductGroupController::getListRequest()`). Anything else in the url, such as tracking parameters, is left out.
A list that reads its own get variable needs to add it in `getListGetVars()`.

In the browser (`EcomCart.mergeUrlParamsForAjax`) a list goes back to page one only when its sort, filter, etc. changes.

## Order email extension hooks

`Sunnysideup\Ecommerce\Email\OrderEmail` calls these on its extensions:

- `adjustOrderEmailSending($email, $order)`: last chance to change the email, before the templates are rendered.
- `updateOrderEmailBody(&$body)`: called whenever the html or the plain text body is set (this happens when the email is sent,
  after the templates have been rendered). Use it to change or remove content of the final body.
  `$this->getOwner()->getOrder()` returns the order the email is about.

## Abandoned cart cleanup keeps carts with a payment

`EcommerceTaskCartCleanup` does not delete carts that are linked to a record in one of the tables in the `protected_if_linked_in`
config (even with `purge=1`). By default that is `EcommercePayment` (any status): a cart with a payment attempt is an order where
something went wrong, and the cart is the only trace we have. The protection ends `protected_for_days` (default 180, counted from the
last edit of the cart) after which the cart is deleted like any other. Set it to 0 to keep them for ever.

Other modules can protect their own tables with YAML. `column` holds the order ID, `where` is an optional extra SQL condition on that table:

```yaml
Sunnysideup\Ecommerce\Tasks\EcommerceTaskCartCleanup:
  protected_if_linked_in:
    MyGatewayAttempt:
      column: OrderID
      where: '"Flagged" IS NOT NULL'
```

Table and column names must be plain names (letters, digits, underscore); anything else stops the task without deleting anything.
Flush after changing this config.

# Limits on product list request variables

- `sort`, `filter`, `display`, `searchfilter` and the search form values must be plain strings (`sort[]=x` is ignored). `ProductSearchForm` ignores array values.
- `ProductGroupFilter.maximum_number_of_group_tokens` (10): at most this many tokens of a `groupfilter` (`my-group.123,other-group.456`) are used.
- `ProductGroupController.maximum_start` (50000): the highest `start` accepted. A `start` beyond the last product shows the last page.

# Products that can not be purchased in a product list

`ProductGroupController::TotalCount()` is the size of the list that is shown (`getProductList()`), also when its IDs
come from the cache.

Products that can not be purchased must be out of the list before it is counted and paged. `BaseProductList` removes
them when it builds a list. If `canPurchase()` can change without a product being saved (e.g. stock), or for lists it
does not build (e.g. search), remove them with an extension on the controller:

```php
public function updatePurchasableProductList(DataList &$list): void
{
    $list = $list->exclude(['ID' => $this->getSoldOutIds()]);
}
```

It runs on every request that builds the list, so keep it cheap.

# Ajax product lists: history and sort order

- `EcomCart.js` remembers which list is on the page (`shownListKey`: path, query and a POSTed group filter
  combination). On back / forward it loads the list of the address if that is different, also after a refresh.
- `ProductSorter` adds the ID as the last sort field (unless the list is already sorted on it), so that products
  with the same values can not move between pages. Use `addUniqueSortField()` in your own sorter if you sort yourself.


# Price history

`Model\Money\ProductPriceHistory` holds one row per price change of a product: what it sold for
(discounts that everybody gets included), its shelf price, the reason and when. Nothing is recorded by
itself: the project decides when, and what the selling price is.

```php
// adds a row only if one of the two prices differs from the last row of the product
ProductPriceHistory::record($productId, $sellingPrice, $shelfPrice, 'published');
// lowest price since $from, including the price that was already in force then
ProductPriceHistory::get_lowest_price($productId, 'Price', $from);
```

Call `record()` when a product is published and from a daily job (discounts start and end without a save).

## Product list settings

```yml
Sunnysideup\Ecommerce\Pages\ProductGroup:
  # the same number of products per page for every list (0: use the CMS settings)
  fixed_products_per_page: 0

Sunnysideup\Ecommerce\Pages\ProductGroupController:
  # lists up to this size can be filtered, sorted and paged in the browser (needs project templates
  # and javascript, see clientSideListIsSupported)
  client_side_list_max_products: 0
  # only put the current page in the html, the project loads the rest
  client_side_list_first_page_only: false

Sunnysideup\Ecommerce\Forms\ProductSearchForm:
  # on a page with products, always search that page only: no "Only search in" checkbox,
  # the keyword field is labelled "Search in [page]" (css class search-in-section)
  always_only_this_section: false
```

`sort`, `filter`, `display`, `groupfilter` and `start` can be POSTed to a product group page, so that a
reloaded list does not need a url. Extensions can add options to filter for in the browser with
`updateClientListGroupMap(array &$map)`.

A page that has the group filter in its address for good (a page of its own, e.g. brand + type) returns
`true` from `clientSideListPageHasGroupFilter()`: then `?groupfilter=` is not redirected to the `#` part.
