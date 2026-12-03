<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'tent_id',
        'start_date',
        'end_date',
        'total_price',
        'payment_proof_url',
        'payment_gateway_order_id',
        'payment_url',
        'payment_gateway_status',
        'payment_paid_at',
        'status',
        'admin_note',
    ];

    protected $casts = [
        'payment_paid_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tent()
    {
        return $this->belongsTo(Tent::class);
    }
}
