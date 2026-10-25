<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'number',
    'kind',
    'payment_id',
    'check_id',
    'deposit_id',
    'amount',
    'issued_on',
    'signature_path',
    'payer_signature_path',
    'accountant_signature_path',
    'payer_name',
    'property_name',
    'unit_label',
    'method_label',
    'check_number',
    'check_due_on',
    'coverage',
    'notes',
])]
class Receipt extends Model
{
    public const EXCHANGE_COVERAGE = 'استُلم المبلغ نقدًا وأُعيد الشيك للمستأجر. هذا السند يثبت الاستلام.';

    public static function partialExchangeCoverage(string $number, string $amount): string
    {
        $normalized = bcadd($amount, '0', 2);
        $figure = str_ends_with($normalized, '.00')
            ? number_format((float) $normalized, 0, '.', ',')
            : number_format((float) $normalized, 2, '.', ',');

        return 'سُدد جزء من الشيك رقم '.$number.' بمبلغ '.$figure.' درهم.';
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'issued_on' => 'date',
            'check_due_on' => 'date',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class);
    }

    public function signLinks(): HasMany
    {
        return $this->hasMany(ReceiptSignLink::class);
    }

    public function formattedNumber(): string
    {
        return str_pad((string) $this->number, 5, '0', STR_PAD_LEFT);
    }

    public function displayCoverage(): string
    {
        if (($this->kind ?: 'collection') === 'exchange') {
            $stored = trim((string) $this->coverage);
            if ($stored === '' || str_starts_with($stored, 'استُلم المبلغ نقدًا وأُعيد الشيك للمستأجر.')) {
                return self::EXCHANGE_COVERAGE;
            }

            return $stored;
        }

        return (string) $this->coverage;
    }
}
