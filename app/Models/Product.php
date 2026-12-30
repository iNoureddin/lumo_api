<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $with = ['variants'];

    /**
     * يربط المنتج بكل خياراته من لون ومقاس، ويرتبها حسب رقم الخيار
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('id');
    }

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = [
        'sizes' => 'array',
        'rating' => 'float',
        'price' => 'integer',
        'old' => 'integer',
        'stock' => 'integer',
    ];
}
