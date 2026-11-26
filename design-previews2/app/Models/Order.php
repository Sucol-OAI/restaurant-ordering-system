<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Order extends Model { protected $fillable=['user_id','order_number','customer_name','order_type','subtotal','discount_amount','total_amount','status','ordered_at']; protected $casts=['subtotal'=>'decimal:2','discount_amount'=>'decimal:2','total_amount'=>'decimal:2','ordered_at'=>'datetime']; public function cashier(){return $this->belongsTo(User::class,'user_id');} public function items(){return $this->hasMany(OrderItem::class);} public function payment(){return $this->hasOne(Payment::class);} }
