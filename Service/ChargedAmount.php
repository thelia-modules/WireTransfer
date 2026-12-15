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

namespace WireTransfer\Service;

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\Order;
use WireTransfer\WireTransfer;

/**
 * What the buyer is asked to transfer for an order: the balance left once the instant means of
 * the shop (a credit note, a gift card) have paid their part, the total of the order when it has
 * no part. Every amount the module shows comes from here, never from Order::getTotalAmount(): the
 * core refuses the combination of parts with a module that does not go by this figure
 * (Thelia\Module\BalanceChargingPaymentModuleInterface).
 */
final readonly class ChargedAmount
{
    public function __construct(private EventDispatcherInterface $dispatcher)
    {
    }

    /**
     * Decimal string of six decimals, the answer of AbstractPaymentModule::getAmountToCharge().
     */
    public function of(Order $order): string
    {
        $module = new WireTransfer();
        $module->setDispatcher($this->dispatcher);

        return $module->getAmountToCharge($order);
    }

    /**
     * What the buyer still has to transfer, to the cent, or null when there is no transfer to
     * ask for: the order no longer waits for its payment, or the instant means cover it all.
     *
     * The core gives the amount of the wire transfer part whatever became of the order, hence
     * the look at its status. Rounded once, here, the way the core decides an order has nothing
     * left to pay: the block and the loop show the same figure.
     */
    public function leftToTransfer(Order $order): ?string
    {
        if (!$this->waitsForItsPayment($order)) {
            return null;
        }

        $amount = round((float) $this->of($order), 2);

        return $amount > 0.0 ? number_format($amount, 2, '.', '') : null;
    }

    /**
     * Told by what the order is no longer, not by the "not paid" status alone: a shop may hold
     * an order in a status of its own while it waits for the transfer.
     */
    private function waitsForItsPayment(Order $order): bool
    {
        return !$order->isPaid(false) && !$order->isCancelled() && !$order->isRefunded();
    }
}
