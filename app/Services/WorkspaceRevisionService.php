<?php

namespace App\Services;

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

    /** @param Closure(): string $render */
    public function fragment(Request $request, string $resource, Closure $render): JsonResponse
    {
        return DB::transaction(function () use ($request, $resource, $render): JsonResponse {
            $revision = hash('sha256', serialize([
                $request->user()->id, $request->user()->role, $request->fullUrl(),
                $request->header('X-Workspace-Scope'), $this->versions([$resource])[$resource],
            ]));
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
