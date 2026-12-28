<?php

namespace App\Models;

use App\Services\AccessControl;
use Database\Factories\ServiceUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A "Unit Layanan" (UL) — the organisational layer between UP Kendari and the
 * generating units, headed by a Manager UL.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'slug', 'description', 'is_active'])]
class ServiceUnit extends Model
{
    /** @use HasFactory<ServiceUnitFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /**
     * @return HasMany<RoleAssignment, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * The Manager UL for this service unit.
     */
    public function manager(): ?Employee
    {
        return $this->employees()
            ->where('is_active', true)
            ->where(function (Builder $q): void {
                $q->where('position', 'like', '%manager ul%')
                    ->orWhere('position', 'like', '%manajer ul%')
                    ->orWhere('position', 'like', '%manager%')
                    ->orWhere('position', 'like', '%manajer%');
            })
            ->first();
    }

    /**
     * Limit the query to the service units the given user may see.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasGlobalAccess()) {
            app(AccessControl::class)->withoutClosedServiceUnits($query, 'id');

            return;
        }

        $query->whereIn('id', $user->accessibleServiceUnitIds());
    }

    /**
     * The menus Unit Layanan and Unit Pembangkit: the Super Admin also finds
     * the ULs whose units are all closed there.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeManageableBy(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $this->scopeVisibleTo($query, $user);
        }
    }
}
