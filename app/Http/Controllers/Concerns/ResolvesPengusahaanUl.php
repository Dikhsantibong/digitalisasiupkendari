<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Shared UL resolution for Akses Pengusahaan modules (Operasi, Pemeliharaan, K3),
 * defaulting `forbidForeign = true` so explicit foreign-unit requests abort 403.
 */
trait ResolvesPengusahaanUl
{
    use ResolvesOperasiUl;

    /**
     * @return array{0: Unit, 1: Collection<int, array{id: int, name: string, service_unit_id: int|null}>, 2: string, 3: list<int>}
     */
    protected function resolvePengusahaanUl(
        Request $request,
        User $user,
        bool $requireParam = false,
        bool $forbidForeign = true,
    ): array {
        return $this->resolveOperasiUl($request, $user, $requireParam, $forbidForeign);
    }

    /**
     * Remove superseded sibling-unit header records (and their child `items()`)
     * after consolidating the UL's combined data onto `$induk`.
     *
     * @param  class-string<Model>  $modelClass
     * @param  list<int>  $otherIds
     * @param  array<string, mixed>  $conditions
     */
    protected function cleanupSiblingUnitHeaders(string $modelClass, array $otherIds, array $conditions): void
    {
        if ($otherIds === []) {
            return;
        }

        $siblings = $modelClass::query()
            ->whereIn('unit_id', $otherIds)
            ->where($conditions)
            ->get();

        foreach ($siblings as $sibling) {
            if (method_exists($sibling, 'items')) {
                $sibling->items()->delete();
            }
            $sibling->delete();
        }
    }

    /**
     * Remove superseded sibling-unit flat rows after consolidating the UL's
     * combined data onto `$induk`.
     *
     * @param  class-string<Model>  $modelClass
     * @param  list<int>  $otherIds
     * @param  array<string, mixed>  $conditions
     */
    protected function cleanupSiblingUnitRows(string $modelClass, array $otherIds, array $conditions = []): void
    {
        if ($otherIds === []) {
            return;
        }

        $query = $modelClass::query()->whereIn('unit_id', $otherIds);
        if ($conditions !== []) {
            $query->where($conditions);
        }
        $query->delete();
    }
}
