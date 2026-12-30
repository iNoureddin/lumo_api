<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * يمثّل بندًا في طلب سابق، ويحتفظ بسعر القطعة وقت الشراء
 */
class OrderItem extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}
