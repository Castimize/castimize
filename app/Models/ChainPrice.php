<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChainPrice extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'material_id',
        'chain_type_id',
        'chain_size_id',
        'price',
        'currency_code',
    ];

    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) round($value * 100),
        );
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function chainType(): BelongsTo
    {
        return $this->belongsTo(ChainType::class);
    }

    public function chainSize(): BelongsTo
    {
        return $this->belongsTo(ChainSize::class);
    }
}
