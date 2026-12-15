<?php

declare(strict_types=1);

namespace WireTransfer\Tests;

// The tests are found by their path, not by an autoload: the shared fixtures are loaded the same way.
require_once __DIR__.'/PaymentPartsFixtures.php';

use Thelia\Core\Template\Loop\LoopExecutor;
use Thelia\Model\OrderStatus;
use Thelia\Test\IntegrationTestCase;
use WireTransfer\WireTransfer;

/**
 * The wiretransfer.get.info loop gives a theme the bank details and the amount to transfer: what
 * a credit note left to pay, not the total of the order. It gives nothing for an order paid
 * otherwise, nor when nothing is left to transfer, nor for an order already paid.
 *
 * Run from the root of the Thelia project the module is installed and active in, against a
 * disposable database (see bootstrap.php).
 */
final class GetBankInformationLoopTest extends IntegrationTestCase
{
    use PaymentPartsFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        WireTransfer::setConfigValue('name', 'ACME SAS');
        WireTransfer::setConfigValue('iban', 'FR7630006000011234567890189');
        WireTransfer::setConfigValue('bic', 'AGRIFRPP');
        WireTransfer::setConfigValue('message', 'Quote your order reference.');
    }

    public function testAnOrderPaidInPartsGivesTheBalance(): void
    {
        $order = $this->orderOf100();
        $this->payInParts($order, '30.000000', '70.000000');

        $rows = $this->rows((int) $order->getId());

        self::assertCount(1, $rows);
        self::assertSame(70.0, $rows[0]['AMOUNT']);
        self::assertSame('ACME SAS', $rows[0]['ACCOUNT_HOLDER_NAME']);
        self::assertSame('FR7630006000011234567890189', $rows[0]['IBAN']);
        self::assertSame('AGRIFRPP', $rows[0]['BIC']);
        self::assertSame('Quote your order reference.', $rows[0]['MESSAGE']);
    }

    public function testAnOrderWithNoPartGivesItsTotal(): void
    {
        $rows = $this->rows((int) $this->orderOf100()->getId());

        self::assertCount(1, $rows);
        self::assertSame(100.0, $rows[0]['AMOUNT']);
    }

    public function testNothingIsGivenWhenNothingIsLeftToTransfer(): void
    {
        $order = $this->orderOf100();
        $this->payInFullWithAnInstantPart($order);

        self::assertSame([], $this->rows((int) $order->getId()));
    }

    public function testAnOrderPaidOtherwiseGivesNothing(): void
    {
        $order = $this->orderOf100($this->anotherPaymentModule()->getCode());

        self::assertSame([], $this->rows((int) $order->getId()));
    }

    public function testAnOrderAlreadyPaidGivesNothing(): void
    {
        $order = $this->orderOf100('WireTransfer', OrderStatus::CODE_PAID);

        self::assertSame([], $this->rows((int) $order->getId()));
    }

    /**
     * By the name the themes call the loop with, the one Config/config.xml declares.
     *
     * @return list<array<string, mixed>> the variables of each row
     */
    private function rows(int $orderId): array
    {
        $rows = [];

        foreach ($this->getService(LoopExecutor::class)->execute('wiretransfer.get.info', ['order_id' => $orderId]) as $row) {
            $rows[] = $row->getVarVal();
        }

        return $rows;
    }
}
