<?php

namespace App\Support\Mobile;

/** Fields shared by the customer and vendor forms (same names as the web dialogs). */
class PartyFields
{
    public static function terms(): array
    {
        return Ui::pairs(['days_after_invoice' => 'Days after invoice', 'of_current_month' => 'Of current month', 'of_following_month' => 'Of following month']);
    }

    public static function contact(): array
    {
        return [
            Ui::input('contact_person', 'Contact person'),
            Ui::input('phone', 'Phone', 'phone'),
            Ui::input('email', 'Email', 'email'),
            Ui::input('address', 'Address', 'textarea'),
            Ui::input('city', 'City'),
            Ui::input('ntn_number', 'NTN'),
            Ui::input('tax_id_number', 'STRN / Tax ID'),
        ];
    }

    public static function money(string $openingDefault): array
    {
        return [
            Ui::req(Ui::select('payment_terms_type', 'Payment terms', self::terms())),
            Ui::req(Ui::input('payment_days', 'Payment days', 'number', ['help' => 'Max 31'])),
            Ui::req(Ui::select('currency', 'Currency', Ui::pairs(['PKR' => 'PKR', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP']))),
            Ui::input('opening_balance', 'Opening balance', 'number'),
            Ui::select('opening_type', 'Opening type', Ui::pairs(['receivable' => 'Receivable', 'payable' => 'Payable'])),
            Ui::input('opening_balance_date', 'Opening balance date', 'date'),
        ];
    }

    public static function record($p): array
    {
        $terms = collect(self::terms())->firstWhere('value', $p->payment_terms_type)['label'] ?? $p->payment_terms_type;
        return [
            'Contact person' => $p->contact_person, 'Phone' => $p->phone, 'Email' => $p->email, 'Address' => $p->address, 'City' => $p->city,
            'NTN' => $p->ntn_number, 'STRN / Tax ID' => $p->tax_id_number,
            'Payment terms' => trim(($p->payment_days ?? '') . ' days · ' . $terms, ' ·'), 'Currency' => $p->currency,
            'Opening balance' => (float) $p->opening_balance ? Ui::money($p->opening_balance) . ' ' . ucfirst((string) $p->opening_type) . ' · ' . Ui::date($p->opening_balance_date) : null,
            'Notes' => $p->notes,
        ];
    }
}
