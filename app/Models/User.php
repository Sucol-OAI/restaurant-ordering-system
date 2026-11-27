<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'email', 'password', 'role', 'status'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const OFFICE_ROLES = ['admin', 'manager', 'cashier'];

    public const KITCHEN_ROLE = 'kitchen_staff';

    public const PREPARATION_ROLES = ['admin', 'manager', self::KITCHEN_ROLE];

    public const ROLE_LABELS = ['admin' => 'Admin', 'manager' => 'Manager', 'cashier' => 'Cashier', self::KITCHEN_ROLE => 'Kitchen Staff'];

    protected $attributes = ['role' => 'cashier', 'status' => 'active'];

    public function isKitchenStaff(): bool
    {
        return $this->role === self::KITCHEN_ROLE;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? 'Unknown role';
    }

    public function isActiveStaff(): bool
    {
        return $this->status === 'active' && isset(self::ROLE_LABELS[$this->role]);
    }

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function deletionRequests(): HasMany
    {
        return $this->hasMany(AccountDeletionRequest::class, 'requester_id');
    }

    public function deletionResolutions(): HasMany
    {
        return $this->hasMany(AccountDeletionRequest::class, 'resolver_id');
    }

    public function attributedActivity(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'actor_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    protected function profileImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->profile_image_path
            ? Storage::disk('public')->url($this->profile_image_path)
            : null);
    }
}
