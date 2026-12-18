Please contact us for more information.  For selected projects, we can provide you with two hours of free of charge help to get started with this module.

## Order email extension hooks

`Sunnysideup\Ecommerce\Email\OrderEmail` calls these on its extensions:

- `adjustOrderEmailSending($email, $order)`: last chance to change the email, before the templates are rendered.
- `updateOrderEmailBody(&$body)`: called whenever the html or the plain text body is set (this happens when the email is sent,
  after the templates have been rendered). Use it to change or remove content of the final body.
  `$this->getOwner()->getOrder()` returns the order the email is about.
