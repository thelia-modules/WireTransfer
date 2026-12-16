<?php

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/*      Copyright (c) OpenStudio */
/*      email : info@thelia.net */
/*      web : http://www.thelia.net */

/*      This program is free software; you can redistribute it and/or modify */
/*      it under the terms of the GNU General Public License as published by */
/*      the Free Software Foundation; either version 3 of the License */

/*      This program is distributed in the hope that it will be useful, */
/*      but WITHOUT ANY WARRANTY; without even the implied warranty of */
/*      MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the */
/*      GNU General Public License for more details. */

/*      You should have received a copy of the GNU General Public License */
/*	    along with this program. If not, see <http://www.gnu.org/licenses/>. */

declare(strict_types=1);

namespace WireTransfer;

use Propel\Runtime\Connection\ConnectionInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Thelia\Core\Install\Database;
use Thelia\Core\Translation\Translator;
use Thelia\Log\Tlog;
use Thelia\Model\MessageQuery;
use Thelia\Model\Order;
use Thelia\Module\AbstractPaymentModule;
use Thelia\Module\BalanceChargingPaymentModuleInterface;

/**
 * Class WireTransfer.
 *
 * Charges nothing itself: the buyer transfers the amount the confirmation page asks for, which
 * is the balance left by the instant means of the shop (Service\ChargedAmount). That is what
 * BalanceChargingPaymentModuleInterface declares, and what lets a credit note or a gift card pay
 * a part of an order paid by wire transfer.
 */
class WireTransfer extends AbstractPaymentModule implements BalanceChargingPaymentModuleInterface
{
    public const MESSAGE_DOMAIN = 'wiretransfer';

    public function pay(Order $order): ?Response
    {
        // Nothing special to do (offline payment).
        return null;
    }

    /**
     * @return bool true if all parameters have been entered
     */
    public function isValidPayment(): bool
    {
        // Check that all parameters have been entered.
        $valid =
            self::getConfigValue('name', '') !== ''
            &&
            self::getConfigValue('bic', '') !== ''
            &&
            self::getConfigValue('iban', '') !== ''
        ;

        // Info, not error: an unconfigured module is a normal state right after install (the
        // module is active by default), and the payment list is read on every checkout page.
        if (!$valid) {
            Tlog::getInstance()->addInfo(
                Translator::getInstance()->trans(
                    'Bank information parameters have not been defined.', [], self::MESSAGE_DOMAIN
                )
            );
        }

        return $valid && $this->getCurrentOrderTotalAmount() > 0;
    }

    public function install(?ConnectionInterface $con = null): void
    {
        // $con is passed straight through: Database's constructor accepts
        // ConnectionInterface|PDO|null, unwraps a ConnectionWrapper itself and falls back to a
        // Propel write connection when given null. Calling getWrappedConnection() here would
        // duplicate that and blow up on the null the signature explicitly allows.
        $database = new Database($con);

        // Insert email message
        $database->insertSql(null, [__DIR__.'/Config/setup.sql']);

        /* insert the images from image folder if not already done */
        $moduleModel = $this->getModuleModel();

        if (!$moduleModel->isModuleImageDeployed()) {
            $this->deployImageFolder($moduleModel, sprintf('%s/images', __DIR__), $con);
        }
    }

    /**
     * The distribution installer registers the shipped modules straight into the module table,
     * so install() never runs for them and the confirmation email had no message to load. The
     * activation is what every install path goes through: seed the message there when missing.
     */
    public function postActivation(?ConnectionInterface $con = null): void
    {
        if (null === MessageQuery::create()->findOneByName('order_confirmation_wiretransfer')) {
            (new Database($con))->insertSql(null, [__DIR__.'/Config/setup.sql']);
        }
    }

    public function destroy(?ConnectionInterface $con = null, $deleteModuleData = false): void
    {
        // Delete our message
        if (null !== $message = MessageQuery::create()->findOneByName('order_confirmation_wiretransfer')) {
            $message->delete($con);
        }

        parent::destroy($con, $deleteModuleData);
    }

    /**
     * if you want, you can manage stock in your module instead of order process.
     * Return false to decrease the stock when order status switch to pay.
     */
    public function manageStockOnCreation(): bool
    {
        return false;
    }

    public static function configureServices(ServicesConfigurator $servicesConfigurator): void
    {
        $servicesConfigurator->load(self::getModuleCode().'\\', __DIR__)
            ->exclude([__DIR__.'/I18n/*', __DIR__.'/Tests/*'])
            ->autowire(true)
            ->autoconfigure(true);
    }
}
