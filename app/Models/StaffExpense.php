<?php

namespace App\Models;

use App\Support\AppSettingOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StaffExpense extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'staff_expenses';

    public const EXPENSE_TYPE_SETTING_KEY = 'EXPENSE_TYPE';

    public const TYPE_SALARY = 'Salary';
    public const TYPE_BONUS = 'Bonus';
    public const TYPE_DEDUCTION = 'Deduction';
    public const TYPE_OTHER = 'Other';

    public const DEFAULT_EXPENSE_TYPES = [
        self::TYPE_SALARY,
        self::TYPE_BONUS,
        self::TYPE_DEDUCTION,
        self::TYPE_OTHER,
    ];

    /**
     * Localized fallback labels for built-in expense type keys.
     *
     * @return array<string, string>
     */
    public static function expenseTypeLabelMap(): array
    {
        return [
            'salary'    => __('staff_expense.type.salary'),
            'bonus'     => __('staff_expense.type.bonus'),
            'deduction' => __('staff_expense.type.deduction'),
            'other'     => __('staff_expense.type.other'),
        ];
    }

    /**
     * Resolve selectable expense type options from AppSetting (EXPENSE_TYPE) via global helper.
     *
     * @return array<int, AppSettingOption>
     */
    public static function expenseTypeOptions(): array
    {
        return app_setting_options(
            self::EXPENSE_TYPE_SETTING_KEY,
            self::DEFAULT_EXPENSE_TYPES,
            self::expenseTypeLabelMap()
        );
    }

    /**
     * Resolve allowed expense type keys from AppSetting (EXPENSE_TYPE).
     *
     * @return array<int, string>
     */
    public static function expenseTypeValues(): array
    {
        return array_map(
            fn (AppSettingOption $option) => $option->value,
            self::expenseTypeOptions()
        );
    }

    /**
     * Resolve the display label for a staff expense type value.
     */
    public static function expenseTypeLabel(?string $value): string
    {
        return app_setting_label(
            self::EXPENSE_TYPE_SETTING_KEY,
            $value,
            self::DEFAULT_EXPENSE_TYPES,
            self::expenseTypeLabelMap()
        );
    }

    /**
     * Return the Bootstrap badge CSS class for a staff expense type.
     */
    public static function expenseTypeBadgeClass(?string $value): string
    {
        return match (strtolower(trim((string) $value))) {
            'salary'    => 'badge bg-primary',
            'bonus'     => 'badge bg-success',
            'deduction' => 'badge bg-danger',
            default     => 'badge bg-secondary',
        };
    }

    /**
     * Determine whether an expense type represents a deduction.
     */
    public static function isDeductionType(?string $value): bool
    {
        return strtolower(trim((string) $value)) === strtolower(self::TYPE_DEDUCTION);
    }

    protected $fillable = [
        'staff_id',
        'shop_id',
        'type',
        'amount',
        'expense_date',
        'description',
        'created_by',
        'status',
        'user',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            if (empty($model->created_by)) {
                $model->created_by = $model->user ?? (auth()->check() ? auth()->id() : 1);
            }
            unset($model->attributes['user']);
        });
    }

    public function setShopIdAttribute($value)
    {
        $this->attributes['shop_id'] = $value ?: null;
    }

    public function setUserAttribute($value)
    {
        $this->attributes['created_by'] = $value ?: (auth()->check() ? auth()->id() : 1);
    }

    public function getUserAttribute()
    {
        return $this->created_by;
    }

    public function setCreatedByAttribute($value)
    {
        $this->attributes['created_by'] = $value ?: (auth()->check() ? auth()->id() : 1);
    }

    public function setTypeAttribute(mixed $value): void
    {
        if ($value instanceof AppSettingOption) {
            $this->attributes['type'] = $value->value;
            return;
        }

        $this->attributes['type'] = $value !== null ? trim((string) $value) : null;
    }

    protected $casts = [
        'amount'       => 'decimal:2',
        'expense_date' => 'date:Y-m-d',
        'type'         => 'string',
    ];

    // Relationships
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Query Scopes
    public function scopeDateBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from && $to) {
            return $query->whereBetween('expense_date', [$from, $to]);
        } elseif ($from) {
            return $query->whereDate('expense_date', '>=', $from);
        } elseif ($to) {
            return $query->whereDate('expense_date', '<=', $to);
        }
        return $query;
    }

    public function scopeOfStaff(Builder $query, ?int $staffId): Builder
    {
        return $staffId ? $query->where('staff_id', $staffId) : $query;
    }

    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        return $type ? $query->where('type', $type) : $query;
    }

    public function scopeOfShop(Builder $query, ?int $shopId): Builder
    {
        return $shopId ? $query->where('shop_id', $shopId) : $query;
    }

    public function getStaffNameAttribute()
    {
        return $this->staff ? $this->staff->name : '---';
    }

    public function getShopNameAttribute()
    {
        return $this->shop ? $this->shop->name : __('staff_expense.all_shops');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::expenseTypeLabel($this->type);
    }

    public function getTypeBadgeAttribute()
    {
        $badgeClass = self::expenseTypeBadgeClass($this->type);
        $label = self::expenseTypeLabel($this->type);
        return '<span class="' . e($badgeClass) . '">' . e($label) . '</span>';
    }

    public function getFormattedAmountAttribute()
    {
        $isDeduction = self::isDeductionType($this->type);
        $class = $isDeduction ? 'text-danger' : 'text-success';
        $prefix = $isDeduction ? '-' : '+';
        return '<span class="font-weight-bold ' . $class . '">' . $prefix . '$' . number_format($this->amount, 2) . '</span>';
    }

    public function getFormattedDateAttribute()
    {
        return $this->expense_date ? (is_object($this->expense_date) ? $this->expense_date->format('Y-m-d') : $this->expense_date) : '--';
    }

    public function getCreatorNameAttribute()
    {
        return $this->createdBy ? $this->createdBy->name : '---';
    }
}
