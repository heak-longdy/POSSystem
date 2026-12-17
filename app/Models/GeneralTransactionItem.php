<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneralTransactionItem extends Model
{
    protected $fillable = [
        'general_transaction_id',
        'remark',
        'amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function generalTransaction(): BelongsTo
    {
        return $this->belongsTo(GeneralTransaction::class);
    }
}
