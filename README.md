# Silverstripe ecommerce module
[![Build Status](https://travis-ci.org/sunnysideup/silverstripe-ecommerce.svg?branch=master)](https://travis-ci.org/sunnysideup/silverstripe-ecommerce)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/sunnysideup/silverstripe-ecommerce/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/sunnysideup/silverstripe-ecommerce/?branch=master)
[![codecov.io](https://codecov.io/github/sunnysideup/silverstripe-ecommerce/coverage.svg?branch=master)](https://codecov.io/github/sunnysideup/silverstripe-ecommerce?branch=master)

[![Latest Stable Version](https://poser.pugx.org/sunnysideup/ecommerce/version)](https://packagist.org/packages/sunnysideup/ecommerce)
[![License](https://poser.pugx.org/sunnysideup/ecommerce/license)](https://packagist.org/packages/sunnysideup/ecommerce)
[![Monthly Downloads](https://poser.pugx.org/sunnysideup/ecommerce/d/monthly)](https://packagist.org/packages/sunnysideup/ecommerce)


## TL;DR

Please contact us for more information.  For selected projects, we can provide you with two hours of free of charge help to get started with this module.

### Order links

- The link to view an order without logging in also works when opened from another website (e.g. webmail), with a `SameSite=Strict` session cookie.

### Outstanding issues (Silverstripe 6 review)

- composer.json: `silverstripe/geoip` (suggest) has no confirmed Silverstripe 6 version; left in suggest - minor.
- composer.json: `symbiote/silverstripe-grouped-cms-menu` (suggest) has no Silverstripe 6 version; left in suggest - minor.


## Requirements



See [composer.json](composer.json) for details


### Suggested Modules



See [composer.json](composer.json) for details


## Installation


```
composer require sunnysideup/ecommerce
```

### Configuration



In the `_config` folder you will find the `ecommerce.yml.example`
file that shows options for the configuration of this module.

We recommend that you:

  1. copy these `ecommerce.yml.example` files into your
`app/_config` folder (where available - otherwise search for `private static $` in the module to see what can be configured)
  2. remove the .example extension,
  3. delete the lines you do not care about, and
  4. adjust the configurations that you would like to use.


### Checkout warnings

The cart table (cart and checkout pages) shows the errors added by `updateSubmitErrors` extensions (`Order::CartSubmitErrors`).
The final order form also shows problems such as a missing email address or customer (`Order::SubmitErrors`), once customers
have reached the point of placing the order. If your theme overrides `Order_Content_Editable.ss`, use `$CartSubmitErrors` there.

### Order email extension hooks

`Sunnysideup\Ecommerce\Email\OrderEmail` calls these on its extensions:

- `adjustOrderEmailSending($email, $order)`: last chance to change the email, before the templates are rendered.
- `updateOrderEmailBody(&$body)`: called whenever the html or the plain text body is set (this happens when the email is sent,
  after the templates have been rendered). Use it to change or remove content of the final body.
  `$this->getOwner()->getOrder()` returns the order the email is about.

### Abandoned cart cleanup keeps carts with a payment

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

### Limits on product list request variables

- `sort`, `filter`, `display`, `searchfilter` and the search form values must be plain strings (`sort[]=x` is ignored). `ProductSearchForm` ignores array values.
- `ProductGroupFilter.maximum_number_of_group_tokens` (10): at most this many tokens of a `groupfilter` (`my-group.123,other-group.456`) are used.
- `ProductGroupController.maximum_start` (50000): the highest `start` accepted. A `start` beyond the last product shows the last page.

## Contributing



We welcome any contributions. See [CONTRIBUTING.md](CONTRIBUTING.md) for more details.

## Paid assistance



You can pay us to create an improved / adapted version of this module for your own projects.  Please contact us if you like to find out more: [www.sunnysideup.co.nz](http://www.sunnysideup.co.nz).  For exmaple, we can write tests for this module.  

## Author

Sunny Side Up Ltd.


## Care to see more modules?

To find other modules, please visit [ssmods.com](http://ssmods.com/).
