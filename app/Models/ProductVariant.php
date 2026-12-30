<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * يمثّل مخزون مقاس ولون محدّدين لمنتج واحد
 */
class ProductVariant extends Model
{
    public $timestamps = false;

    protected $fillable = ['color', 'size', 'stock'];

    protected $casts = ['stock' => 'integer'];
}
