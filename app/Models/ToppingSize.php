<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ToppingSize extends Model
{
    protected $fillable = [
        'topping_id',
        'size',
        'quantity',
        'unit',
        'price',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'price' => 'decimal:2',
    ];

    public function topping()
    {
        return $this->belongsTo(
            Topping::class,
            'topping_id'
        );
    }
}
