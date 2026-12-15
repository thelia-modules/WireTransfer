<?php

declare(strict_types=1);

namespace WireTransfer\Tests;

use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Connection\ConnectionInterface;
use Thelia\Model\Module;
use Thelia\Model\ModuleQuery;
use Thelia\Model\Order;
use Thelia\Model\OrderPaymentPart;
use Thelia\Model\OrderStatus;
use Thelia\Module\BaseModule;
use Thelia\Module\InstantPaymentModuleInterface;
use Thelia\Test\FixtureFactory;

/**
 * An order whose payment is split the way the core writes it when a credit note pays a part of
 * it: an instant part, already settled, and the part of the wire transfer, the balance, still to
 * be received.
 */
trait PaymentPartsFixtures
{
    abstract protected function createFixtureFactory(): FixtureFactory;

    abstract protected function getPropelConnection(): ConnectionInterface;

    /**
     * An order of 100 (its postage, no line) to be paid by wire transfer, waiting for its payment.
     */
    private function orderOf100(string $paymentModuleCode = 'WireTransfer', string $statusCode = OrderStatus::CODE_NOT_PAID): Order
    {
        $fixtures = $this->createFixtureFactory();

        return $fixtures->order($fixtures->customer($fixtures->customerTitle()), [
            'paymentModuleCode' => $paymentModuleCode,
            'statusCode' => $statusCode,
            'postage' => 100,
        ]);
    }

    private function payInParts(Order $order, string $instantAmount, string $balance): void
    {
        $this->writePart($order, $this->anotherPaymentModule(), 'Credit note', $instantAmount, 'settled', false, 0);
        $this->writePart($order, $this->wireTransferModule(), 'Wire transfer', $balance, 'pending', true, 1);
    }

    /**
     * The instant means paid the whole order: the core writes no part for the wire transfer.
     *
     * Not the exact row of the core, which marks the part that settles the order as primary: a
     * primary part is read as instant only when its module is an instant means, and the database
     * of the test may hold none. payInFullWithAPrimaryInstantPart() writes that exact row.
     */
    private function payInFullWithAnInstantPart(Order $order): void
    {
        $this->writePart($order, $this->anotherPaymentModule(), 'Credit note', '100.000000', 'settled', false, 0);
    }

    /**
     * The same, as the core writes it: the part that settles the order is its primary part, held
     * by an instant means.
     */
    private function payInFullWithAPrimaryInstantPart(Order $order): void
    {
        $this->writePart($order, $this->instantPaymentModule(), 'Credit note', '100.000000', 'settled', true, 0);
    }

    /**
     * Any payment module but this one stands for the instant means of a part that is not primary:
     * what such a part is worth is read from the part, not from its module.
     */
    private function anotherPaymentModule(): Module
    {
        return ModuleQuery::create()
            ->filterByType(BaseModule::PAYMENT_MODULE_TYPE)
            ->filterByCode('WireTransfer', Criteria::NOT_EQUAL)
            ->findOne() ?? self::markTestSkipped('No payment module other than WireTransfer is installed.');
    }

    /**
     * An active module the core reads as an instant means (a credit note, a gift card).
     */
    private function instantPaymentModule(): Module
    {
        $paymentModules = ModuleQuery::create()
            ->filterByType(BaseModule::PAYMENT_MODULE_TYPE)
            ->filterByActivate(BaseModule::IS_ACTIVATED)
            ->find();

        foreach ($paymentModules as $module) {
            if (is_a((string) $module->getFullNamespace(), InstantPaymentModuleInterface::class, true)) {
                return $module;
            }
        }

        self::markTestSkipped('No instant payment module (credit note, gift card) is active.');
    }

    private function wireTransferModule(): Module
    {
        return ModuleQuery::create()->findOneByCode('WireTransfer') ?? throw new \RuntimeException('The WireTransfer module is not installed.');
    }

    private function writePart(Order $order, Module $module, string $title, string $amount, string $state, bool $primary, int $position): void
    {
        (new OrderPaymentPart())
            ->setOrderId($order->getId())
            ->setPaymentModuleId($module->getId())
            ->setPaymentModuleTitle($title)
            ->setAmount($amount)
            ->setState($state)
            ->setIsPrimary($primary)
            ->setPosition($position)
            ->save($this->getPropelConnection());
    }
}
