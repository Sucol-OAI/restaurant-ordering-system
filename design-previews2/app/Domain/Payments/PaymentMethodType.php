<?php

namespace App\Domain\Payments;

enum PaymentMethodType: string
{
    case Cash = 'cash';
    case GCash = 'gcash';
    case Maya = 'maya';
    case GrabPay = 'grabpay';
    case ShopeePay = 'shopeepay';
    case QRPh = 'qrph';
    case CreditCard = 'credit_card';
    case DebitCard = 'debit_card';
    case BankTransfer = 'bank_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::GCash => 'GCash',
            self::Maya => 'Maya',
            self::GrabPay => 'GrabPay',
            self::ShopeePay => 'ShopeePay',
            self::QRPh => 'QR Ph',
            self::CreditCard => 'Credit Card',
            self::DebitCard => 'Debit Card',
            self::BankTransfer => 'Bank Transfer',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::GCash, self::Maya, self::GrabPay, self::ShopeePay, self::QRPh => 'E-Wallets & QR Ph',
            self::CreditCard, self::DebitCard => 'Cards',
            self::BankTransfer => 'Bank Transfer',
        };
    }

    public function requiresReference(): bool
    {
        return $this !== self::Cash;
    }

    public function exactAmountOnly(): bool
    {
        return $this !== self::Cash;
    }

    public function showsQrCode(): bool
    {
        return $this === self::QRPh;
    }

    public function supportsPrintableReceipt(): bool
    {
        return in_array($this, [
            self::BankTransfer,
            self::CreditCard,
            self::DebitCard,
        ], true);
    }

    public function referenceLabel(): ?string
    {
        return match ($this) {
            self::Cash => null,
            self::CreditCard, self::DebitCard => 'Approval / Trace Code',
            self::BankTransfer => 'Bank Transfer Reference No.',
            default => 'Reference Number',
        };
    }

    public function referencePlaceholder(): ?string
    {
        return match ($this) {
            self::Cash => null,
            self::CreditCard, self::DebitCard => 'e.g. APPR-482910',
            self::BankTransfer => 'e.g. INSTAPAY-94820193',
            default => 'e.g. 100294857123',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, list<self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $case) {
            $groups[$case->group()][] = $case;
        }

        return $groups;
    }
}
