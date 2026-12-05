<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $table = 'stock_movement';

    public $timestamps = false;

    public const TYPES = [
        'opening' => 'Opening stock',
        'receipt' => 'Stock received',
        'dispense' => 'Dispensed',
        'return' => 'Returned (sale reversed)',
        'adjustment' => 'Adjustment',
        'wastage' => 'Wastage / write-off',
    ];

    protected $fillable = [
        'medicine_id', 'medicine_batch_id', 'type', 'quantity', 'balance_after',
        'reference_type', 'reference_id', 'reason', 'user_id', 'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'quantity' => 'integer',
        'balance_after' => 'integer',
    ];

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'medicine_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
