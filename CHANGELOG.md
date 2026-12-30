# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions before 3.0.0 are described in the
[GitHub releases](https://github.com/thelia-modules/WireTransfer/releases).

## [3.0.2] - 2026-12-30

### Fixed

- The French label of the customer message says that it is shown when the order is placed, not once it is paid.

## [3.0.1] - 2026-12-29

### Fixed

- The payment confirmation is sent to the customer once, when the order is paid, and no longer again when a parcel
  leaves.

## [3.0.0] - 2026-12-15

See "Upgrading from 2.x" in the README.

### Added

- The module charges the balance of an order paid in several parts: when a
  credit note or a gift card pays a part of the order, the wire transfer pays
  what is left (`Thelia\Module\BalanceChargingPaymentModuleInterface`). The core
  offers the wire transfer for such an order from this version on.
- The bank details shown on the confirmation page give the amount to transfer:
  that balance, or the total of an order with no part.
- `AMOUNT` output on the `wiretransfer.get.info` loop, the same figure, as a
  number rounded to the cent.
- `Service\ChargedAmount`, the single source of the amount the module shows.
- `WireTransferBankInfoRenderer::forOrder()`, for a caller that already holds
  the order.
- PHPUnit tests, in `Tests/`.

### Changed

- **BREAKING**: requires Thelia 3.3.0 or later (3.0.0 before).
- **BREAKING**: the bank details are rendered on the
  `order-placed.additional-payment-info` theme point, which receives the order,
  and no longer on `order-placed.bottom`. Flexy has that point since 1.3.0.
- **BREAKING**: `WireTransferBankInfoRenderer` and `BankDetailsThemeHook` have
  other constructor arguments.
- The bank details block and the `wiretransfer.get.info` loop give nothing when
  the instant payment means paid the whole order, nor for an order that no
  longer waits for its payment (paid, cancelled or refunded). They gave the
  bank details of such an order before.
- French wording of the sentence above the bank details, which asked for "the
  amount of your order".

### Removed

- **BREAKING**: `WireTransfer\Listener\RememberPlacedOrder` and its
  `SESSION_KEY` constant. The order shown on the confirmation page comes from
  the theme, not from the session.
