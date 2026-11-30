<?php

namespace App\Domain\Payments;

enum PaymentOption: string
{
    case Cash = 'cash';
    case DebitCard = 'debit_card';
    case CreditCard = 'credit_card';
    case QrPh = 'qrph';
    case GCash = 'gcash';
    case Maya = 'maya';
    case ShopeePay = 'shopeepay';
    case GrabPay = 'grabpay';
    case GoTyme = 'gotyme';
    case SeaBank = 'seabank';
    case BdoPay = 'bdo_pay';
    case BpiVybe = 'bpi_vybe';
    case UnionBank = 'unionbank';

    /** @return array<string, list<string>> */
    public static function cardBanks(): array
    {
        return [
            self::DebitCard->value => ['BDO', 'BPI', 'Metrobank', 'Landbank', 'UnionBank', 'Security Bank', 'RCBC', 'Chinabank', 'PNB'],
            self::CreditCard->value => ['BDO', 'BPI', 'Metrobank', 'UnionBank', 'RCBC', 'Security Bank', 'EastWest', 'PNB', 'HSBC'],
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::DebitCard => 'Debit card',
            self::CreditCard => 'Credit card',
            self::QrPh => 'QR Ph',
            self::GCash => 'GCash',
            self::Maya => 'Maya',
            self::ShopeePay => 'ShopeePay',
            self::GrabPay => 'GrabPay',
            self::GoTyme => 'GoTyme',
            self::SeaBank => 'SeaBank',
            self::BdoPay => 'BDO Pay',
            self::BpiVybe => 'BPI Vybe',
            self::UnionBank => 'UnionBank',
        };
    }

    public function isCard(): bool
    {
        return $this === self::DebitCard || $this === self::CreditCard;
    }

    public function usesLocalQr(): bool
    {
        return $this !== self::Cash && ! $this->isCard();
    }

    /** @return list<string> */
    public function banks(): array
    {
        return self::cardBanks()[$this->value] ?? [];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $option) => [$option->value, $option->label()], self::cases()), 1, 0);
    }

    /** @return list<self> */
    public static function checkoutCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $option) => $option !== self::QrPh));
    }

    /** @return array<string, list<self>> */
    public static function groups(): array
    {
        return [
            'Cash' => [self::Cash],
            'Cards' => [self::DebitCard, self::CreditCard],
            'Digital / E-Wallets' => [self::GCash, self::Maya, self::ShopeePay, self::GrabPay, self::GoTyme, self::SeaBank, self::BdoPay, self::BpiVybe, self::UnionBank],
        ];
    }
}
