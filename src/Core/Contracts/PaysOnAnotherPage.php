<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * A gateway that sends the customer to another page to pay (WooCommerce). createIntent() gets the
 * address to come back to in $options[self::OPTION]: a page of this site, built by our server. It
 * names the payment and proves nothing: whether it is paid, the gateway tells by its webhook.
 *
 * A second click within 15 minutes calls createIntent() again with the same payment: return the
 * same page, not another order.
 */
interface PaysOnAnotherPage
{
    public const OPTION = 'return_url';
}
