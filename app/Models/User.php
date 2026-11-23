<?php
namespace App\Models;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
#[Fillable(['name','email','password','role','status'])]
#[Hidden(['password','remember_token'])]
class User extends Authenticatable {
 use HasFactory, Notifiable;
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed']; }
 public function orders(){ return $this->hasMany(Order::class); }
 public function activityLogs(){ return $this->hasMany(ActivityLog::class); }
 public function isAdmin(): bool { return $this->role === 'admin'; }

    protected function profileImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->profile_image_path
            ? Storage::disk('public')->url($this->profile_image_path)
            : null);
    }
}
