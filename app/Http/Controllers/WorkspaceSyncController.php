<?php

namespace App\Http\Controllers;

use App\Models\RestaurantTable;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceSyncController extends Controller
{
    public function index(Request $request, WorkspaceRevisionService $revisions): JsonResponse
    {
        $resources = $request->user()->isKitchenStaff() ? ['orders'] : ['orders', 'tables'];

        return response()->json($revisions->versionsFor($request->user(), $resources))->header('Cache-Control', 'no-store');
    }

    public function tables(Request $request, WorkspaceRevisionService $revisions): JsonResponse
    {
        return DB::transaction(function () use ($request, $revisions): JsonResponse {
            $version = $revisions->versions(['tables'])['tables'];
            $changed = $request->query('revision') !== $version;
            $data = ['revision' => $version, 'changed' => $changed];
            if ($changed) {
                $data['tables'] = RestaurantTable::query()->select(['id', 'label', 'status'])->withOccupancy()->orderBy('label')
                    ->get()->map(fn (RestaurantTable $table): array => [
                        'id' => $table->id,
                        'label' => $table->label,
                        'status' => $table->status,
                        'has_active_order' => $table->active_orders_exists,
                        'status_revision' => $table->statusRevision(),
                    ]);
            }

            return response()->json($data)->header('Cache-Control', 'no-store');
        });
    }
}
