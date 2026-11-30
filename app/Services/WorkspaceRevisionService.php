<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceRevisionService
{
    public function versions(array $resources): array
    {
        return DB::table('workspace_revisions')->whereIn('resource', $resources)
            ->pluck('version', 'resource')->map(fn ($version): string => (string) $version)->all();
    }

    public function versionsFor(User $user, array $resources): array
    {
        if ($user->role !== 'cashier' || ! in_array('orders', $resources, true)) {
            return $this->versions($resources);
        }

        $key = 'o'.$user->id;
        $versions = $this->versions([...array_diff($resources, ['orders']), $key]);
        $versions['orders'] = $versions[$key] ?? '0';
        unset($versions[$key]);

        return $versions;
    }

    public function advanceOrders(Order $order): void
    {
        $this->advanceOrderOwners([$order->user_id]);
    }

    /** Increment the restaurant-wide revision and each affected owner's revision. */
    public function advanceOrderOwners(iterable $ownerIds): void
    {
        $this->advance('orders');
        foreach ($ownerIds as $id) {
            $key = 'o'.$id;
            DB::table('workspace_revisions')->insertOrIgnore(['resource' => $key, 'version' => 0]);
            $this->advance($key);
        }
    }

    /** @param Closure(): string $render */
    public function fragment(Request $request, string $resource, Closure $render, ?string $context = null): JsonResponse
    {
        return DB::transaction(function () use ($request, $resource, $render, $context): JsonResponse {
            $parts = [
                $request->user()->id, $request->user()->role, $request->fullUrl(),
                $request->header('X-Workspace-Scope'), $this->versionsFor($request->user(), [$resource])[$resource],
            ];
            if ($context !== null) {
                $parts[] = $context;
            }
            $revision = hash('sha256', serialize($parts));
            $changed = $request->header('X-Workspace-Revision') !== $revision;
            $data = ['revision' => $revision, 'changed' => $changed];
            if ($changed) {
                $data['html'] = $render();
            }

            return response()->json($data)->header('Cache-Control', 'private, no-store');
        });
    }

    /** Update within the same transaction as the source data. */
    public function advance(string $resource): void
    {
        DB::table('workspace_revisions')->where('resource', $resource)->increment('version');
    }
}
