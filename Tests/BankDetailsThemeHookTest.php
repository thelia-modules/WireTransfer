<?php

declare(strict_types=1);

namespace WireTransfer\Tests;

// The tests are found by their path, not by an autoload: the shared fixtures are loaded the same way.
require_once __DIR__.'/PaymentPartsFixtures.php';

use Thelia\Model\CurrencyQuery;
use Thelia\Model\LangQuery;
use Thelia\Model\Order;
use Thelia\Model\OrderStatus;
use Thelia\Test\IntegrationTestCase;
use TwigEngine\Service\ThemeHookRenderer;
use WireTransfer\Hook\Theme\BankDetailsThemeHook;
use WireTransfer\WireTransfer;

/**
 * The buyer who ordered by wire transfer is told, on the confirmation page of a Twig theme, which
 * account to transfer to and how much: what a credit note left to pay, not the total of the
 * order. Nothing is said about an order paid otherwise, nor when nothing is left to transfer, nor
 * about an order that is already paid.
 *
 * Run from the root of the Thelia project the module is installed and active in, against a
 * disposable database (see bootstrap.php).
 */
final class BankDetailsThemeHookTest extends IntegrationTestCase
{
    use PaymentPartsFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        WireTransfer::setConfigValue('name', 'ACME SAS');
        WireTransfer::setConfigValue('iban', 'FR7630006000011234567890189');
        WireTransfer::setConfigValue('bic', 'AGRIFRPP');
    }

    public function testAnOrderPaidInPartsIsToldTheBalanceAndTheBankDetails(): void
    {
        $order = $this->orderOf100();
        $this->payInParts($order, '30.000000', '70.000000');

        $html = $this->renderHook(['order' => $order]);

        self::assertStringContainsString('ACME SAS', $html);
        self::assertStringContainsString('FR7630006000011234567890189', $html);
        self::assertStringContainsString('AGRIFRPP', $html);
        self::assertMatchesRegularExpression('/70[.,]00/', $this->amountShown($html));
        self::assertDoesNotMatchRegularExpression('/100[.,]00/', $html);
    }

    public function testAnOrderWithNoPartIsToldItsTotal(): void
    {
        $html = $this->renderHook(['order' => $this->orderOf100()]);

        self::assertMatchesRegularExpression('/100[.,]00/', $this->amountShown($html));
    }

    /**
     * Written as the page writes its own total: by the language of the page and the currency of
     * the order.
     */
    public function testTheAmountIsWrittenInTheLanguageOfThePage(): void
    {
        $order = $this->inCurrency($this->orderOf100(), 'EUR', '€');
        $this->payInParts($order, '30.000000', '70.000000');

        $this->browseIn('en_US');
        self::assertSame('€70.00', $this->amountShown($this->renderHook(['order' => $order])));

        $this->browseIn('fr_FR');
        self::assertMatchesRegularExpression('/^70,00[\x{00A0}\x{202F}]€$/u', $this->amountShown($this->renderHook(['order' => $order])));
    }

    public function testTheAmountIsWrittenInTheCurrencyOfTheOrder(): void
    {
        $order = $this->inCurrency($this->orderOf100(), 'USD', '$');
        $this->payInParts($order, '30.000000', '70.000000');

        $this->browseIn('en_US');
        self::assertSame('$70.00', $this->amountShown($this->renderHook(['order' => $order])));
    }

    /**
     * The transfer was received and the order set to paid: the page no longer asks for it.
     */
    public function testAnOrderAlreadyPaidIsNotAskedToTransferAgain(): void
    {
        $order = $this->orderOf100('WireTransfer', OrderStatus::CODE_PAID);
        $this->payInParts($order, '30.000000', '70.000000');

        self::assertStringNotContainsString('wire-transfer-info', $this->renderHook(['order' => $order]));
    }

    /**
     * The Twig function a theme may still call with the id of an order: the same block.
     */
    public function testTheTwigFunctionGivesTheSameBlockForTheIdOfAnOrder(): void
    {
        $order = $this->orderOf100();
        $this->payInParts($order, '30.000000', '70.000000');

        $byTheFunction = $this->renderTwig('{{ wiretransfer_bank_info(order_id) }}', ['order_id' => (string) $order->getId()]);

        self::assertSame($this->renderHook(['order' => $order]), $byTheFunction);
        self::assertStringContainsString('wire-transfer-amount', $byTheFunction);
        self::assertSame('', $this->renderTwig('{{ wiretransfer_bank_info(order_id) }}', ['order_id' => 0]));
    }

    public function testNothingIsShownWhenNothingIsLeftToTransfer(): void
    {
        $order = $this->orderOf100();
        $this->payInFullWithAnInstantPart($order);

        self::assertStringNotContainsString('wire-transfer-info', $this->renderHook(['order' => $order]));
    }

    public function testAnOrderPaidOtherwiseGetsNothing(): void
    {
        $order = $this->orderOf100($this->anotherPaymentModule()->getCode());

        self::assertStringNotContainsString('wire-transfer-info', $this->renderHook(['order' => $order]));
    }

    public function testNoOrderGetsNothing(): void
    {
        self::assertStringNotContainsString('wire-transfer-info', $this->renderHook(['order' => 42]));
        self::assertStringNotContainsString('wire-transfer-info', $this->renderHook([]));
    }

    /**
     * The bottom of the page is no longer where the module answers: it has no order to read there.
     */
    public function testTheBottomOfThePageIsLeftAlone(): void
    {
        $html = $this->renderer()->render('order-placed.bottom', ['order' => $this->orderOf100()]);

        self::assertStringNotContainsString('wire-transfer-info', $html);
    }

    public function testTheBankDetailsAreEscaped(): void
    {
        WireTransfer::setConfigValue('name', '<script>alert(1)</script>');
        WireTransfer::setConfigValue('iban', '<i>FR76</i>');
        WireTransfer::setConfigValue('bic', '<u>AGRI</u>');

        $html = $this->renderHook(['order' => $this->orderOf100()]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<i>FR76</i>', $html);
        self::assertStringContainsString('&lt;i&gt;FR76&lt;/i&gt;', $html);
        self::assertStringNotContainsString('<u>AGRI</u>', $html);
        self::assertStringContainsString('&lt;u&gt;AGRI&lt;/u&gt;', $html);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function renderHook(array $parameters): string
    {
        return $this->renderer()->render(BankDetailsThemeHook::HOOK, $parameters);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderTwig(string $template, array $context): string
    {
        return static::getContainer()->get('twig')->createTemplate($template)->render($context);
    }

    /**
     * The language of the visitor, as the session of the request holds it.
     */
    private function browseIn(string $locale): void
    {
        $lang = LangQuery::create()->findOneByLocale($locale) ?? self::markTestSkipped(\sprintf('The language %s is not installed.', $locale));

        static::getContainer()->get('request_stack')->getMainRequest()->getSession()->setLang($lang);
    }

    private function inCurrency(Order $order, string $code, string $symbol): Order
    {
        $currency = CurrencyQuery::create()->findOneByCode($code)
            ?? $this->createFixtureFactory()->currency(['code' => $code, 'symbol' => $symbol]);

        $order->setCurrencyId($currency->getId());
        $order->save($this->getPropelConnection());

        return $order;
    }

    /**
     * Through the renderer of theme_hook(): the hook must be registered, not only written.
     */
    private function renderer(): ThemeHookRenderer
    {
        return static::getContainer()->get(ThemeHookRenderer::class);
    }

    private function amountShown(string $html): string
    {
        self::assertSame(1, preg_match('#<dd class="wire-transfer-amount">([^<]*)</dd>#', $html, $matches), 'The block shows the amount to transfer.');

        return $matches[1];
    }
}
