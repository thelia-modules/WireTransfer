Wire Tranfer Payment Module
============================

Authors: Thelia <info@thelia.net>, Franck Allimant, <franck@cqfdev.fr>

Contents
--------

fr_FR:

1. Installation
2. Utilisation
3.  Boucle
4.  Intégration

en_US:

1.  Install notes
2.  How to use
3.  Loop
4.  Integration


fr_FR
-----

Ce module permet à vos clients de payer leurs commandes par virement banciare.

Il s'agit d'une amélioration du module PaymentTransfer.

### Installation

Pour installer le module de paiement par virement, téléchargez l'archive et décompressez la dans ```<dossier de thelia>/local/modules```

### Utilisation

Tout d'abord, activez le module dans le Back-Office, onglet "Modules", puis cliquez sur "Configurer" sur la ligne du module.

Via la page de configuration, entrez vos informations bancaires et enregistrez.

### Email de notification de paiement

Un email de notification de paiement est envoyé à vos clients lorsque vous avez bien reçu leur virement, et que leur commande passe à l'état payé. Le contenu de ce mail est configurable dans le back-office -> Configuration -> Template e-mail -> Confirmation de virement

### Boucle

1.  Le type de la boucle est `wiretransfer.get.info`. Cette boucle permet de récupérer les informations bancaires.

    - Arguments:
        1. order_id | obligatoire | id de la commande
    - Sorties:
        1. $ACCOUNT_HOLDER_NAME: nom du titulaire du compte
        2. $IBAN: Numéro IBAN
        3. $BIC: code BIC
        4. $AMOUNT: montant à virer (le solde quand un avoir ou une carte cadeau paie une partie de la commande), nombre arrondi au centime que le thème met en forme
        
    - Utilisation:
        ```
        {loop name="wiretransfer.infos" type="wiretransfer.get.info" order_id=$placed_order_id}
           <dt>{intl d='wiretransfer' l="Account holder name"} : </dt>
           <dd>{$ACCOUNT_HOLDER_NAME}</dd>

           <dt>{intl d='wiretransfer' l="IBAN"} : </dt>
           <dd>{$IBAN}</dd>

           <dt>{intl d='wiretransfer' l="BIC code"} : </dt>
           <dd>{$BIC}</dd>
        {/loop}
        ```


### Intégration


Les informations bancaires du commerçant sont affichées sur la page `order-placed.html` du template frontOffice standard,
en utilisant le hook `order-placed.additional-payment-info`.

en_US
-----

This module offers wire transfer payment to your customers.

This is an improvement of the TranferPayment module. 

### Install notes

To install the wire transfer payment module, download the archive and uncompress it in ```<path to thelia>/local/modules```

### Usage

You first need to activate the module in the Back-Office, tab "Modules". Then click on "Configure" on the line of the module.

Using module's the configuration page, enter you Bank account information and save.


### Payment notification e-mail

A notification email is sent to your customers when you've received their wire transfer, and switcher the order to the "paid" status.
 
The content of this e-mail could be configured in the back-office ->  Le contenu de ce mail est configurable dans le back-office -> Configuration -> Mailing templates -> Wire transfer confirmation


### Loop

1.  The loop type is `wiretransfer.get.info`. This loop returns the bank information.

    - Arguments:
        1. order_id | mandatory | id of the order
        
    - Output:
        1. $ACCOUNT_HOLDER_NAME: name of the bank account holder
        2. $IBAN: IBAN number
        3. $BIC: BIC code
        4. $AMOUNT: amount to transfer (the balance when a credit note or a gift card pays a part of the order), a number rounded to the cent, for the theme to format
        
    - Usage:
        ```
        {loop name="wiretransfer.infos" type="wiretransfer.get.info" order_id=$placed_order_id}
           <dt>{intl d='wiretransfer' l="Account holder name"} : </dt>
           <dd>{$ACCOUNT_HOLDER_NAME}</dd>

           <dt>{intl d='wiretransfer' l="IBAN"} : </dt>
           <dd>{$IBAN}</dd>

           <dt>{intl d='wiretransfer' l="BIC code"} : </dt>
           <dd>{$BIC}</dd>
        {/loop}
        ```


### Integration

The bank account information are displayed in `order-placed.html` file of the default front office template,
using the `order-placed.additional-payment-info` hook.


Thelia 3 (version 2.3.0+)
-------------------------

À partir de la 2.3.0, le module est **Thelia 3 uniquement** (branche `main`, Symfony 7.4, PHP 8.3,
Flexy). Le support Thelia 2 a été retiré : pour Thelia 2.5, utilisez la ligne 2.1, maintenue sur la
branche `thelia2`. As of 2.3.0 the module is **Thelia 3 only**; use the 2.1 line (branch `thelia2`)
for Thelia 2.5.

### Rendu des surfaces / Where each surface lives

- **Back-office** : la page de configuration est rendue via le hook
  `WireTransfer\Hook\Back\ConfigurationHook` (`module.configuration`, déclaré par
  `getSubscribedHooks()`, donc auto-découvert — `Config/config.xml` n'a plus de section `<hooks>`),
  template `templates/backOffice/default-twig/WireTransfer/module-configuration.html.twig`.
- **Front-office** : les coordonnées bancaires et le montant à virer sont rendus sur la page de
  confirmation de commande par `WireTransfer\Hook\Theme\BankDetailsThemeHook`, au point de thème
  `order-placed.additional-payment-info`. Le thème y passe la commande (Flexy 1.3.0 ou plus) :

    ```twig
    {{ theme_hook('order-placed.additional-payment-info', {order: placed_order}) }}
    ```

  Rien n'est rendu si la commande n'est pas payée par virement, ni s'il ne reste rien à virer, ni
  pour une commande qui n'attend plus son paiement (payée, annulée, remboursée). Le thème répond
  de la commande qu'il fournit : le module ne vérifie pas qu'elle appartient au visiteur. Flexy
  fournit celle que le visiteur vient de valider. Le markup est construit par
  `WireTransfer\Service\WireTransferBankInfoRenderer`, qui est la **seule barrière
  d'échappement** : le message configuré par le marchand est volontairement rendu brut.
  La fonction Twig `wiretransfer_bank_info(order_id)` reste disponible, mais un gabarit de thème
  ne doit pas l'appeler directement : la page casserait une fois le module désactivé.
- **Routes** : déclarées par attributs `#[Route]` sur le contrôleur. `Config/routing.xml` a été
  supprimé : Thelia 3 le charge encore mais en émettant une dépréciation, et cumuler les deux
  mécanismes enregistrait la route en double. Chemin inchangé (`/admin/wiretransfer/configure`),
  nom de route inchangé (`wiretransfer.configure`).
- **Traductions** : les libellés front vivent désormais dans le domaine racine du module
  (`wiretransfer`, `I18n/en_US.php` et `I18n/fr_FR.php`) et non plus dans `wiretransfer.fo.default`.
  Ce domaine-là n'existait que parce que Thelia le construit en scannant `templates/frontOffice/*` :
  supprimer le dossier Smarty aurait désenregistré le catalogue.

### Boucle `wiretransfer.get.info`

Toujours disponible : elle retourne `ACCOUNT_HOLDER_NAME`, `IBAN`, `BIC`, `MESSAGE` et, depuis la
3.0.0, `AMOUNT` (le montant à virer) pour un `order_id`. Elle ne retourne rien s'il ne reste rien à
virer, ni pour une commande qui n'attend plus son paiement. Sous Flexy, le point de thème ci-dessus
suffit : la boucle n'a plus de consommateur dans le module.

Ni la boucle ni la fonction Twig `wiretransfer_bank_info(order_id)` ne vérifient que la commande
appartient au visiteur : le gabarit qui les appelle leur passe une commande dont il répond, jamais
un identifiant lu dans l'adresse de la page.

### Paying the balance of an order

Since 3.0.0 (Thelia 3.3.0 or later), a wire transfer can pay what is left of an order once an
instant payment means of the shop, such as a credit note or a gift card, has paid a part of it.
The module declares `Thelia\Module\BalanceChargingPaymentModuleInterface`, which is what makes the
core offer it for such an order.

The confirmation page asks the buyer for that balance, not for the total of the order: an order of
218.98 € with a credit note of 30 € shows an amount to transfer of 188.98 €. The `AMOUNT` output of
the `wiretransfer.get.info` loop gives the same figure. Nothing is shown when the instant means
paid the whole order, nor for an order that no longer waits for its payment (paid, cancelled or
refunded).

Once the transfer is received, set the order to "paid" in the back-office as before: the core
settles the part of the wire transfer. An order that was cancelled first is the exception: forced
back to "paid", its part stays released and the core logs it.

### Upgrading from 2.x

3.0.0 has breaking changes:

- **Thelia 3.3.0 or later is required** (3.0.0 before). On an older core, stay on 2.4.0: Composer
  does so by itself (`conflict` on `thelia/core <3.3.0`).
- **The bank details moved to another theme point.** They are rendered on
  `order-placed.additional-payment-info`, which receives the order, and no longer on
  `order-placed.bottom`. Flexy has that point since 1.3.0. A custom theme calls it on its
  confirmation page with
  `{{ theme_hook('order-placed.additional-payment-info', {order: placed_order}) }}`. The theme
  answers for the order it passes: the module does not check that it belongs to the visitor.
- **`WireTransfer\Listener\RememberPlacedOrder` is removed**, with its `SESSION_KEY` constant: the
  order no longer travels through the session.
- `WireTransferBankInfoRenderer` and `BankDetailsThemeHook` have other constructor arguments.
  Nothing to do when they come from the container.
- The bank details block and the `wiretransfer.get.info` loop give nothing when nothing is left to
  transfer, nor for an order that is paid, cancelled or refunded. They gave the bank details of
  such an order before.