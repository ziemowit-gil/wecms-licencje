<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = ['product_id', 'subscription_id', 'description', 'quantity', 'unit_net', 'vat_rate'];

    protected function casts(): array
    {
        return ['unit_net' => 'integer', 'quantity' => 'integer', 'vat_rate' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function netTotal(): int
    {
        return $this->unit_net * $this->quantity;
    }

    public function grossTotal(): int
    {
        return (int) round($this->netTotal() * (100 + $this->vat_rate) / 100);
    }
}
