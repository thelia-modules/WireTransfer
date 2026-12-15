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

namespace WireTransfer\Loop;

use Thelia\Core\Template\Element\ArraySearchLoopInterface;
use Thelia\Core\Template\Element\BaseLoop;
use Thelia\Core\Template\Element\LoopResult;
use Thelia\Core\Template\Element\LoopResultRow;
use Thelia\Core\Template\Loop\Argument\Argument;
use Thelia\Core\Template\Loop\Argument\ArgumentCollection;
use Thelia\Model\OrderQuery;
use WireTransfer\Service\ChargedAmount;
use WireTransfer\WireTransfer;

/**
 * Class GetBankInformation.
 *
 * @author Thelia <info@thelia.net>
 */
class GetBankInformation extends BaseLoop implements ArraySearchLoopInterface
{
    /**
     * @return LoopResult
     */
    public function parseResults(LoopResult $loopResult): LoopResult
    {
        $order = OrderQuery::create()->findPk($this->getOrderId());

        if ($order === null || $order->getPaymentModuleId() !== WireTransfer::getModuleId()) {
            return $loopResult;
        }

        // A loop is not always built by the container: the amount is read with the dispatcher
        // the loop was initialised with.
        $amountToTransfer = (new ChargedAmount($this->dispatcher))->leftToTransfer($order);

        // Nothing to transfer for an order that no longer waits for its payment, nor once a
        // credit note or a gift card paid the whole of it.
        if (null === $amountToTransfer) {
            return $loopResult;
        }

        $loopResultRow = new LoopResultRow();

        $loopResultRow
            ->set('BIC', WireTransfer::getConfigValue('bic'))
            ->set('IBAN', WireTransfer::getConfigValue('iban'))
            ->set('ACCOUNT_HOLDER_NAME', WireTransfer::getConfigValue('name'))
            ->set('MESSAGE', WireTransfer::getConfigValue('message'))
            // A number, already rounded to the cent: the theme formats it for its locale.
            ->set('AMOUNT', (float) $amountToTransfer)
        ;

        $loopResult->addRow($loopResultRow);

        return $loopResult;
    }

    protected function getArgDefinitions(): ArgumentCollection
    {
        return new ArgumentCollection(
            Argument::createIntTypeArgument('order_id', null, true, false)
        );
    }

    /**
     * this method returns an array.
     *
     * @return array
     */
    public function buildArray(): array
    {
        // Return an array containing one element, so that parseResults() will be called one time.
        return ['one-element'];
    }
}
