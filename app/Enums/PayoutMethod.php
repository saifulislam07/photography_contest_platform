<?php

namespace App\Enums;

enum PayoutMethod: string
{
    case Wise = 'wise';
    case Payoneer = 'payoneer';
    case BankTransfer = 'bank_transfer';
    case Bkash = 'bkash';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Wise => 'Wise',
            self::Payoneer => 'Payoneer',
            self::BankTransfer => 'Bank transfer',
            self::Bkash => 'bKash',
            self::Other => 'Other',
        };
    }

    /**
     * The details asked for this method: field => [label, validation rules].
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Wise => [
                'account_holder' => ['Account holder name', ['required', 'string', 'max:120']],
                'email' => ['Wise email', ['required', 'email', 'max:190']],
            ],
            self::Payoneer => [
                'account_holder' => ['Account holder name', ['required', 'string', 'max:120']],
                'email' => ['Payoneer email', ['required', 'email', 'max:190']],
            ],
            self::BankTransfer => [
                'account_holder' => ['Account holder name', ['required', 'string', 'max:120']],
                'bank_name' => ['Bank name', ['required', 'string', 'max:120']],
                'account_number' => ['Account number or IBAN', ['required', 'string', 'max:64']],
                'swift' => ['SWIFT / BIC', ['nullable', 'string', 'max:20']],
                'branch' => ['Branch and routing number', ['nullable', 'string', 'max:120']],
                'bank_address' => ['Bank address', ['nullable', 'string', 'max:255']],
            ],
            self::Bkash => [
                'account_holder' => ['Account holder name', ['required', 'string', 'max:120']],
                'number' => ['bKash number', ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/']],
            ],
            self::Other => [
                'account_holder' => ['Account holder name', ['required', 'string', 'max:120']],
                'instructions' => ['How should we pay you?', ['required', 'string', 'max:1000']],
            ],
        };
    }
}
