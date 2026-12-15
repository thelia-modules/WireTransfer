<?php

declare(strict_types=1);

/*************************************************************************************/
/*      This file is part of the Thelia package.                                     */
/*                                                                                   */
/*      Copyright (c) OpenStudio                                                     */
/*      email : dev@thelia.net                                                       */
/*      web : http://www.thelia.net                                                  */
/*                                                                                   */
/*      For the full copyright and license information, please view the LICENSE.txt  */
/*************************************************************************************/

namespace WireTransfer\Hook\Theme;

use Thelia\Core\Hook\Theme\ThemeHookInterface;
use Thelia\Model\Order;
use WireTransfer\Service\WireTransferBankInfoRenderer;

/**
 * Shows the bank details and the amount to transfer on the order confirmation page of a Twig
 * theme, at the point where each payment module says what it has left to say about the order.
 *
 * The theme passes the order it shows, and the module only answers for an order paid by wire
 * transfer: every payment module is asked at the same point.
 */
final readonly class BankDetailsThemeHook implements ThemeHookInterface
{
    public const HOOK = 'order-placed.additional-payment-info';

    public function __construct(
        private WireTransferBankInfoRenderer $renderer,
    ) {
    }

    public function supports(string $hookName): bool
    {
        return self::HOOK === $hookName;
    }

    public function render(string $hookName, array $parameters): string
    {
        $order = $parameters['order'] ?? null;

        return $order instanceof Order ? $this->renderer->forOrder($order) : '';
    }
}
