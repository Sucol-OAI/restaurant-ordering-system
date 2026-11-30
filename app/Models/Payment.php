<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model { protected $fillable=['order_id','payment_method','amount_received','change_amount','reference_number','status','paid_at']; protected $casts=['amount_received'=>'decimal:2','change_amount'=>'decimal:2','paid_at'=>'datetime']; public function order(){return $this->belongsTo(Order::class);} }
