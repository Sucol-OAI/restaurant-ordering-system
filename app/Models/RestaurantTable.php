<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class RestaurantTable extends Model
{
    use HasFactory;

    public const AVAILABLE = 'available';

    public const OCCUPIED = 'occupied';

    public const INACTIVE = 'inactive';

    public const STATUSES = [self::AVAILABLE, self::OCCUPIED, self::INACTIVE];

    protected $fillable = ['label', 'status'];

    /** @return Collection<string, int> */
    public static function statusCounts(): Collection
    {
        return static::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function activeOrders(): HasMany
    {
        return $this->orders()->whereIn('status', Order::ACTIVE_STATUSES);
    }

    public function scopeWithOccupancy(Builder $query): Builder
    {
        // The last committed status event is a revision even when the table returns to its earlier state.
        $pattern = $query->getConnection()->getDriverName() === 'sqlite'
            ? '? || restaurant_tables.id || ?'
            : 'concat(?, restaurant_tables.id, ?)';

        return $query->withExists('activeOrders')->addSelect([
            'status_revision' => ActivityLog::query()->select('id')
                ->where('action', ActivityLog::TABLE_STATUS_ACTION)
                ->whereRaw("description like {$pattern}", [ActivityLog::TABLE_STATUS_PREFIX, ActivityLog::TABLE_STATUS_SEPARATOR.'%'])
                ->latest('id')->limit(1),
        ]);
    }

    public function availability(): string
    {
        return $this->status;
    }

    public function statusRevision(): int
    {
        return (int) $this->status_revision;
    }

    public function orderSelection(): string
    {
        return implode(':', [$this->id, $this->status, $this->statusRevision()]);
    }
}
