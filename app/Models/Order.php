<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $guarded = [];

    protected $hidden = ['user_id', 'request_id'];

    /**
     * يعيد علاقة الطلب ببنوده، ويحتفظ كل بند بالكمية وسعر القطعة وقت الشراء
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
