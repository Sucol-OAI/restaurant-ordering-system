<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Category extends Model { protected $fillable=['category_name','description']; public function menuItems(){return $this->hasMany(MenuItem::class);} }
