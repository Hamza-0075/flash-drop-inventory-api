<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Drop extends Model
{
    use HasUuids, HasFactory;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'title',
        'sku',
        'price_cents',
        'total_stock',
        'available_stock',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'total_stock' => 'integer',
            'available_stock' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function reservations()
    {
        return $this->hasMany(Reservation::class, 'drop_uuid', 'uuid');
    }
}
