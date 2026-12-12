<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsolidatedProductIncomePayment extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'consolidated_product_income_payments';

    protected $fillable = [
        'settlement_id',
        'payment_number',
        'supplier_id',
        'product_id',
        'shop_id',
        'other_income_id',
        'other_income_payment_id',
        'amount',
        'payment_date',
        'payment_method',
        'reference_no',
        'receipt_path',
        'receipt_name',
        'note',
        'payment_request_key',
        'payment_payload_hash',
        'created_by',
    ];

    protected $casts = [
        'settlement_id'           => 'integer',
        'supplier_id'             => 'integer',
        'product_id'              => 'integer',
        'shop_id'                 => 'integer',
        'other_income_id'         => 'integer',
        'other_income_payment_id' => 'integer',
        'amount'                  => 'decimal:2',
        'payment_date'            => 'date:Y-m-d',
        'created_by'              => 'integer',
    ];

    protected $appends = [
        'formatted_amount',
        'receipt_url',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->created_by)) {
                $model->created_by = auth()->check() ? auth()->id() : 1;
            }
            if (empty($model->payment_number)) {
                $model->payment_number = static::generatePaymentNumber($model->payment_date ?? now());
            }
            if (empty($model->payment_method)) {
                $model->payment_method = 'Cash';
            }
        });
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(ConsolidatedProductIncomeSettlement::class, 'settlement_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id')->withTrashed();
    }

    public function otherIncome(): BelongsTo
    {
        return $this->belongsTo(OtherIncome::class, 'other_income_id')->withTrashed();
    }

    public function otherIncomePayment(): BelongsTo
    {
        return $this->belongsTo(OtherIncomePayment::class, 'other_income_payment_id')->withTrashed();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function getFormattedAmountAttribute(): string
    {
        return '$' . number_format((float) $this->amount, 2);
    }

    public function getReceiptUrlAttribute(): ?string
    {
        return $this->receipt_path ? asset($this->receipt_path) : null;
    }

    public static function generatePaymentNumber($date = null): string
    {
        $carbonDate = $date ? Carbon::parse($date) : Carbon::now();
        $prefix = 'PAY-CPQ-' . $carbonDate->format('Ym') . '-';

        $lastRecord = static::withTrashed()
            ->where('payment_number', 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        $sequence = 1;
        if ($lastRecord && preg_match('/(\d+)$/', (string) $lastRecord->payment_number, $matches)) {
            $sequence = ((int) $matches[1]) + 1;
        }

        return $prefix . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
