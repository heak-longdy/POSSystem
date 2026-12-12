<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsolidatedProductIncomeSettlement extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID = 'paid';

    protected $table = 'consolidated_product_income_settlements';

    protected $fillable = [
        'product_id',
        'supplier_id',
        'shop_id',
        'shop_scope_id',
        'period_start',
        'period_end',
        'active_scope_key',
        'expected_income_amount',
        'paid_amount',
        'remaining_amount',
        'payment_status',
        'last_payment_date',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'product_id'             => 'integer',
        'supplier_id'            => 'integer',
        'shop_id'                => 'integer',
        'shop_scope_id'          => 'integer',
        'period_start'           => 'date:Y-m-d',
        'period_end'             => 'date:Y-m-d',
        'last_payment_date'      => 'date:Y-m-d',
        'expected_income_amount' => 'decimal:2',
        'paid_amount'            => 'decimal:2',
        'remaining_amount'       => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $model) {
            $model->shop_scope_id = $model->shop_id ? (int) $model->shop_id : 0;
            if (empty($model->active_scope_key)) {
                $model->active_scope_key = static::buildScopeKey(
                    (int) $model->product_id,
                    $model->shop_id ? (int) $model->shop_id : null,
                    Carbon::parse($model->period_start)->format('Y-m-d'),
                    Carbon::parse($model->period_end)->format('Y-m-d')
                );
            }
            if (empty($model->created_by) && auth()->check()) {
                $model->created_by = auth()->id();
            }
            if (empty($model->payment_status)) {
                $model->payment_status = self::STATUS_UNPAID;
            }
        });

        static::deleting(function (self $model) {
            if (!$model->isForceDeleting()) {
                $model->active_scope_key = null;
                $model->saveQuietly();
            }
        });

        static::restoring(function (self $model) {
            $model->shop_scope_id = $model->shop_id ? (int) $model->shop_id : 0;
            $model->active_scope_key = static::buildScopeKey(
                (int) $model->product_id,
                $model->shop_id ? (int) $model->shop_id : null,
                Carbon::parse($model->period_start)->format('Y-m-d'),
                Carbon::parse($model->period_end)->format('Y-m-d')
            );
        });
    }

    public static function buildScopeKey(int $productId, ?int $shopId, string $periodStart, string $periodEnd): string
    {
        $scopeShop = $shopId && $shopId > 0 ? $shopId : 0;
        return "{$productId}:{$scopeShop}:{$periodStart}:{$periodEnd}";
    }

    public static function resolvePaymentStatus(int $expectedCents, int $paidCents): string
    {
        if ($paidCents <= 0) {
            return self::STATUS_UNPAID;
        }
        if ($expectedCents > 0 && $paidCents >= $expectedCents) {
            return self::STATUS_PAID;
        }
        return self::STATUS_PARTIAL;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id')->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ConsolidatedProductIncomePayment::class, 'settlement_id')
            ->orderByDesc('payment_date')
            ->orderByDesc('id');
    }

    public function recalculateTotals(?int $expectedCentsOverride = null): self
    {
        $expectedCents = $expectedCentsOverride !== null
            ? max(0, $expectedCentsOverride)
            : max(0, (int) round(((float) $this->expected_income_amount) * 100));

        $paidCents = 0;
        $latestPaymentDate = null;

        $activePayments = $this->payments()->get(['id', 'amount', 'payment_date']);
        foreach ($activePayments as $payment) {
            $paidCents += (int) round(((float) $payment->amount) * 100);
            $pDate = $payment->payment_date ? Carbon::parse($payment->payment_date)->format('Y-m-d') : null;
            if ($pDate && ($latestPaymentDate === null || $pDate > $latestPaymentDate)) {
                $latestPaymentDate = $pDate;
            }
        }

        $remainingCents = max(0, $expectedCents - $paidCents);

        $this->expected_income_amount = number_format($expectedCents / 100, 2, '.', '');
        $this->paid_amount = number_format($paidCents / 100, 2, '.', '');
        $this->remaining_amount = number_format($remainingCents / 100, 2, '.', '');
        $this->payment_status = static::resolvePaymentStatus($expectedCents, $paidCents);
        $this->last_payment_date = $latestPaymentDate;
        if (auth()->check()) {
            $this->updated_by = auth()->id();
        }
        $this->save();

        return $this;
    }
}
