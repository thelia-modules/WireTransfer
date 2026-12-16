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

use Thelia\Core\Translation\Translator;
use Thelia\Domain\Localization\Service\LangService;
use Thelia\Model\Order;
use Thelia\Model\OrderQuery;
use WireTransfer\WireTransfer;

/**
 * Builds the "bank account details" markup shown on the order confirmation page.
 *
 * Kept out of the Twig extension so the extension stays a thin integration layer, and built in
 * PHP rather than a template so it can be served from either a Twig function or a controller.
 *
 * The amount it asks for is the one the module charges (ChargedAmount): what a credit note or a
 * gift card left to pay, not the total of the order. Nothing is rendered when they left nothing,
 * nor for an order that no longer waits for its payment.
 *
 * Whoever calls it answers for the order: nothing here checks that it belongs to the visitor.
 */
final readonly class WireTransferBankInfoRenderer
{
    public function __construct(
        private ChargedAmount $chargedAmount,
        private LangService $langService,
    ) {
    }

    public function bankInfo(int|string|null $orderId): string
    {
        if (null === $orderId) {
            return '';
        }

        $order = OrderQuery::create()->findPk((int) $orderId);

        return null === $order ? '' : $this->forOrder($order);
    }

    public function forOrder(Order $order): string
    {
        if ($order->getPaymentModuleId() !== WireTransfer::getModuleId()) {
            return '';
        }

        $amountToTransfer = $this->chargedAmount->leftToTransfer($order);

        if (null === $amountToTransfer) {
            return '';
        }

        $name = htmlspecialchars((string) WireTransfer::getConfigValue('name'), ENT_QUOTES);
        $iban = htmlspecialchars((string) WireTransfer::getConfigValue('iban'), ENT_QUOTES);
        $bic = htmlspecialchars((string) WireTransfer::getConfigValue('bic'), ENT_QUOTES);
        $amount = htmlspecialchars($this->formatted($amountToTransfer, $order), ENT_QUOTES);
        $message = (string) WireTransfer::getConfigValue('message');

        $translator = Translator::getInstance();
        $intro = htmlspecialchars($translator->trans('You may now do a transfer to this bank account: ', [], WireTransfer::MESSAGE_DOMAIN), ENT_QUOTES);
        $amountLabel = htmlspecialchars($translator->trans('Amount to transfer', [], WireTransfer::MESSAGE_DOMAIN), ENT_QUOTES);
        $holderLabel = htmlspecialchars($translator->trans('Account holder name', [], WireTransfer::MESSAGE_DOMAIN), ENT_QUOTES);
        $ibanLabel = htmlspecialchars($translator->trans('IBAN', [], WireTransfer::MESSAGE_DOMAIN), ENT_QUOTES);
        $bicLabel = htmlspecialchars($translator->trans('BIC code', [], WireTransfer::MESSAGE_DOMAIN), ENT_QUOTES);

        // The merchant-configured message is trusted admin content, so it is rendered raw.
        $messageBlock = '' !== $message ? '<div class="wire-transfer-message">'.$message.'</div>' : '';

        return <<<HTML
<div class="wire-transfer-info">
    <p>{$intro}</p>
    <dl>
        <dt>{$amountLabel} :</dt><dd class="wire-transfer-amount">{$amount}</dd>
        <dt>{$holderLabel} :</dt><dd>{$name}</dd>
        <dt>{$ibanLabel} :</dt><dd>{$iban}</dd>
        <dt>{$bicLabel} :</dt><dd>{$bic}</dd>
    </dl>
    {$messageBlock}
</div>
HTML;
    }

    /**
     * Written the way the confirmation page writes its own total: by the locale of the page and
     * the currency of the order.
     */
    private function formatted(string $amountToTransfer, Order $order): string
    {
        $amount = (float) $amountToTransfer;
        $currencyCode = (string) $order->getCurrency()?->getCode();
        $locale = (string) $this->langService->getLocale();

        $formatted = (new \NumberFormatter($locale, \NumberFormatter::CURRENCY))->formatCurrency($amount, $currencyCode);

        return false === $formatted ? trim(number_format($amount, 2, '.', '').' '.$currencyCode) : $formatted;
    }
}
