<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = ['organization_id', 'payment_id', 'user_id', 'number', 'issued_at', 'data', 'subtotal', 'tax_rate', 'tax', 'total', 'currency'];

    protected $casts = [
        'issued_at' => 'datetime', 'data' => 'array',
        'subtotal' => 'decimal:2', 'tax_rate' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
