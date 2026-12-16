<?php

declare(strict_types=1);

namespace WireTransfer\Tests;

// The tests are found by their path, not by an autoload: the shared fixtures are loaded the same way.
require_once __DIR__.'/PaymentPartsFixtures.php';

use PHPUnit\Framework\Attributes\DataProvider;
use Thelia\Module\BalanceChargingPaymentModuleInterface;
use Thelia\Test\IntegrationTestCase;
use WireTransfer\Service\ChargedAmount;
use WireTransfer\WireTransfer;

/**
 * An order of 100 paid with a part of 30 (a credit note) leaves 70 to transfer, and an order with
 * no part 100: what the buyer is asked for is the answer of the core (ORDER_PAY_GET_TOTAL, the
 * balance of the primary part), never the total of the order.
 *
 * Run from the root of the Thelia project the module is installed in, against a disposable
 * database (see bootstrap.php).
 */
final class BalanceChargingTest extends IntegrationTestCase
{
    use PaymentPartsFixtures;

    public function testTheModuleDeclaresThatItChargesTheBalance(): void
    {
        self::assertTrue(is_subclass_of(WireTransfer::class, BalanceChargingPaymentModuleInterface::class));
    }

    public function testAnOrderOf100WithAPartOf30LeavesTheBalanceToTransfer(): void
    {
        $order = $this->orderOf100();
        $this->payInParts($order, '30.000000', '70.000000');

        self::assertSame(100.0, (float) $order->getTotalAmount());
        self::assertSame('70.000000', $this->chargedAmount()->of($order));
        self::assertSame('70.00', $this->chargedAmount()->leftToTransfer($order));
    }

    public function testAnOrderWithNoPartIsToTransferInFull(): void
    {
        $order = $this->orderOf100();

        self::assertSame('100.000000', $this->chargedAmount()->of($order));
        self::assertSame('100.00', $this->chargedAmount()->leftToTransfer($order));
    }

    public function testNothingIsLeftToTransferWhenTheInstantMeansPaidTheWholeOrder(): void
    {
        $order = $this->orderOf100();
        $this->payInFullWithAnInstantPart($order);

        self::assertSame(100.0, (float) $order->getTotalAmount());
        self::assertSame(0.0, (float) $this->chargedAmount()->of($order));
        self::assertNull($this->chargedAmount()->leftToTransfer($order));
    }

    /**
     * The row the core writes: the part that settles the order is primary, held by an instant means.
     */
    public function testNothingIsLeftToTransferWhenAPrimaryInstantPartPaidTheWholeOrder(): void
    {
        $order = $this->orderOf100();
        $this->payInFullWithAPrimaryInstantPart($order);

        self::assertSame(0.0, (float) $this->chargedAmount()->of($order));
        self::assertNull($this->chargedAmount()->leftToTransfer($order));
    }

    /**
     * To the cent, the way the core decides an order has nothing left to pay.
     */
    public function testLessThanHalfACentIsNothingToTransfer(): void
    {
        $order = $this->orderOf100();
        $this->payInParts($order, '99.995001', '0.004999');

        self::assertNull($this->chargedAmount()->leftToTransfer($order));
    }

    public function testHalfACentIsACentToTransfer(): void
    {
        $order = $this->orderOf100();
        $this->payInParts($order, '99.995000', '0.005000');

        self::assertSame('0.01', $this->chargedAmount()->leftToTransfer($order));
    }

    /**
     * The core still gives the amount of the wire transfer part of such an order: asking for
     * it again would have the buyer pay twice, or pay an order that was cancelled.
     */
    #[DataProvider('statusesThatNoLongerWaitForAPayment')]
    public function testAnOrderThatNoLongerWaitsForItsPaymentHasNothingToTransfer(string $statusCode): void
    {
        $order = $this->orderOf100('WireTransfer', $statusCode);
        $this->payInParts($order, '30.000000', '70.000000');

        self::assertSame('70.000000', $this->chargedAmount()->of($order));
        self::assertNull($this->chargedAmount()->leftToTransfer($order));
    }

    /**
     * The codes of OrderStatus, written out: a data provider runs before the kernel boots, when
     * the Propel models cannot be loaded yet.
     *
     * @return iterable<string, array{string}>
     */
    public static function statusesThatNoLongerWaitForAPayment(): iterable
    {
        yield 'paid' => ['paid'];
        yield 'processing' => ['processing'];
        yield 'sent' => ['sent'];
        yield 'cancelled' => ['canceled'];
        yield 'refunded' => ['refunded'];
    }

    private function chargedAmount(): ChargedAmount
    {
        return new ChargedAmount(static::getContainer()->get('event_dispatcher'));
    }
}
