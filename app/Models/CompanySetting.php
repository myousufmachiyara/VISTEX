<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Company details printed on documents (shipper, bank, approver on the commercial invoice). */
class CompanySetting extends Model
{
    public const FIELDS = [
        'Company' => ['company_name' => 'Company name', 'company_address' => 'Address', 'company_ntn' => 'NTN', 'company_stn' => 'STN'],
        'Banking information' => ['bank_name' => 'Bank name', 'bank_address' => 'Bank address', 'bank_swift' => 'SWIFT code',
                                  'bank_account_title' => 'Account title', 'bank_iban' => 'IBAN'],
        'Approved by' => ['approver_name' => 'Name', 'approver_designation' => 'Designation'],
        'Invoice defaults' => ['shipping_method' => 'Shipping method', 'country_of_origin' => 'Country of origin',
                               'shipped_from' => 'Shipped from', 'hs_code' => 'H.S code'],
    ];

    protected $fillable = ['key', 'value'];

    /** All settings as key => value. */
    public static function allValues(): array
    {
        return static::query()->pluck('value', 'key')->all();
    }

    public static function read(string $key, ?string $default = null): ?string
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    public static function put(array $values): void
    {
        foreach ($values as $k => $v) static::updateOrCreate(['key' => $k], ['value' => $v]);
    }
}
