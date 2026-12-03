<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'tent_id',
        'change_type',
        'quantity',
        'booking_id',
    ];

    protected $casts = [
        'timestamp' => 'datetime',
    ];
}
