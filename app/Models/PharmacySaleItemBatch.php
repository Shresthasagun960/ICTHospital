<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacySaleItemBatch extends Model
{
    protected $table = 'pharmacy_sale_item_batch';

    public $timestamps = false;

    protected $fillable = ['pharmacy_sale_item_id', 'medicine_batch_id', 'quantity'];

    protected $casts = ['quantity' => 'integer'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'medicine_batch_id');
    }
}
