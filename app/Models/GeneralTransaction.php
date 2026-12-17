<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GeneralTransaction extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'status' => 1,
    ];

    protected $fillable = [
        'title',
        'total_amount',
        'status',
        'created_by',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'status' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $appends = [
        'created_date',
        'creator_name',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(GeneralTransactionItem::class)->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getCreatedDateAttribute(): ?string
    {
        return $this->created_at?->format('Y-m-d H:i:s');
    }

    public function getCreatorNameAttribute(): string
    {
        return $this->createdBy?->name ?? '---';
    }
}
