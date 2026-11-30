<?php

namespace App\Http\Controllers;

use App\Models\RestaurantTable;
use App\Services\TableStatusService;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RestaurantTableController extends Controller
{
    public function index(Request $request, WorkspaceRevisionService $revisions): View|JsonResponse
    {
        if ($request->header('X-Workspace-Scope') === 'tables') {
            $request->validate(['table' => ['nullable', 'integer', 'min:1']]);

            return $revisions->fragment($request, 'tables', fn (): string => $this->directory($request)->fragment('table-workspace'));
        }

        return $this->directory($request);
    }

    private function directory(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(RestaurantTable::STATUSES)],
            'sort' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $tables = RestaurantTable::withOccupancy()->withExists('orders')
            ->with(['activeOrders' => fn ($orders) => $orders->visibleTo($request->user())->select('id', 'restaurant_table_id', 'order_number', 'status')])
            ->when($filters['search'] ?? null, fn ($query, $value) => $query->where('label', 'like', '%'.$value.'%'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status));
        $tables = $tables->orderBy('label', $filters['sort'] ?? 'asc')->paginate(10)->appends($request->except('table'));
        $counts = RestaurantTable::statusCounts();

        $dialogTables = $tables->getCollection();
        $selected = $request->header('X-Workspace-Scope') === 'tables' ? $request->integer('table') : 0;
        if ($selected && ! $dialogTables->contains('id', $selected)) {
            $table = RestaurantTable::withOccupancy()->withExists('orders')
                ->with(['activeOrders' => fn ($orders) => $orders->visibleTo($request->user())->select('id', 'restaurant_table_id', 'order_number', 'status')])->find($selected);
            if ($table) {
                $dialogTables = $dialogTables->concat([$table]);
            }
        }

        return view('restaurant.tables', compact('tables', 'counts', 'dialogTables'));
    }

    private function attributes(Request $request, ?RestaurantTable $table = null): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:100', Rule::unique('restaurant_tables')->ignore($table)],
        ]);
    }

    public function store(Request $request, WorkspaceRevisionService $revisions): RedirectResponse
    {
        $attributes = $this->attributes($request);
        DB::transaction(function () use ($attributes, $revisions): void {
            RestaurantTable::create($attributes);
            $revisions->advance('tables');
        }, attempts: 3);

        return back()->with('success', 'Table added.');
    }

    public function update(Request $request, RestaurantTable $table, WorkspaceRevisionService $revisions): RedirectResponse
    {
        $attributes = $this->attributes($request, $table);
        DB::transaction(function () use ($table, $attributes, $revisions): void {
            $current = RestaurantTable::query()->lockForUpdate()->findOrFail($table->id);
            $current->update($attributes);
            if ($current->wasChanged('label')) {
                $revisions->advance('tables');
            }
        }, attempts: 3);

        return back()->with('success', 'Table updated.');
    }

    public function status(Request $request, RestaurantTable $table, TableStatusService $statuses): RedirectResponse
    {
        return $this->changeStatus($request, $table, $statuses, [RestaurantTable::AVAILABLE, RestaurantTable::OCCUPIED]);
    }

    public function activation(Request $request, RestaurantTable $table, TableStatusService $statuses): RedirectResponse
    {
        return $this->changeStatus($request, $table, $statuses, [RestaurantTable::AVAILABLE, RestaurantTable::INACTIVE]);
    }

    /** @param list<string> $allowedStates */
    private function changeStatus(Request $request, RestaurantTable $table, TableStatusService $statuses, array $allowedStates): RedirectResponse
    {
        $data = $request->validate([
            'expected_status' => ['required', Rule::in($allowedStates)],
            'status' => ['required', 'different:expected_status', Rule::in($allowedStates)],
            'status_revision' => ['required', 'integer', 'min:0'],
        ]);

        $statuses->change($table, $request->user(), $data['expected_status'], (int) $data['status_revision'], $data['status']);

        return back()->with('success', $table->label.' marked '.ucfirst($data['status']).'.')->with('table_focus', $table->id);
    }

    public function destroy(RestaurantTable $table, WorkspaceRevisionService $revisions): RedirectResponse
    {
        return DB::transaction(function () use ($table, $revisions): RedirectResponse {
            $table = RestaurantTable::lockForUpdate()->findOrFail($table->id);
            if ($table->orders()->exists()) {
                return back()->withErrors(['table' => 'Tables linked to saved orders cannot be deleted.']);
            }
            if ($table->status === RestaurantTable::OCCUPIED) {
                return back()->withErrors(['table' => 'Mark the table Available before deleting it.']);
            }
            $table->delete();
            $revisions->advance('tables');

            return back()->with('success', 'Table deleted.');
        }, attempts: 3);
    }
}
