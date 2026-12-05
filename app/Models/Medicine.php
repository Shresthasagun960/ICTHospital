<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Medicine extends Model
{
    use HasFactory;

    protected $table = 'medicine';
    public $timestamps = false;

    protected $fillable = [
        'name',
        'category',
        'price',
        'box',
        's_price',
        'quantity',
        'generic',
        'company',
        'effects',
        'e_date',
        'add_date',
        'reorder_level',
    ];

    protected static function booted()
    {
        static::created(function (Medicine $medicine) {
            if ((int) $medicine->quantity > 0 && \Illuminate\Support\Facades\Schema::hasTable('medicine_batch')) {
                app(\App\Services\PharmacyStock::class)->openingBatch($medicine);
            }
        });
    }

    public function batches(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MedicineBatch::class, 'medicine_id');
    }

    public function movements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StockMovement::class, 'medicine_id');
    }

    public function usableQuantity(): int
    {
        return (int) $this->batches()->dispensable()->sum('quantity_available');
    }

    public function isLowStock(?int $usable = null): bool
    {
        $usable = $usable ?? $this->usableQuantity();

        return (int) $this->reorder_level > 0 && $usable <= (int) $this->reorder_level;
    }
}
