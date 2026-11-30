<?php

namespace App\Http\Controllers;

use App\Domain\Payments\MonetaryAmount;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Services\OrderActionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class OrderActionController extends Controller
{
    public function index(): View
    {
        $requests = OrderActionRequest::with('order:id,order_number')
            ->where('status', 'pending')->oldest('id')->paginate(12);

        return view('restaurant.order-actions', compact('requests'));
    }

    public function store(Request $request, Order $order, OrderActionService $service): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(OrderActionRequest::LABELS))],
            'reason' => ['required', 'string', 'max:500'],
            'customer_name' => ['exclude_unless:action,edit', 'nullable', 'string', 'max:120'],
            'customer_count' => ['exclude_unless:action,edit', 'required', 'integer', 'min:1', 'max:1000'],
            'notes' => ['exclude_unless:action,edit', 'nullable', 'string', 'max:500'],
            'counted_amount' => ['exclude_unless:action,cash_discrepancy', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.MonetaryAmount::MAX],
        ]);
        try {
            $service->submit($order, $request->user(), $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['order_action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Order action sent for supervisor review.');
    }

    public function decide(Request $request, OrderActionRequest $orderAction, OrderActionService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'current_password' => ['required', 'current_password'],
            'refund_verified' => [Rule::excludeIf($orderAction->action !== 'refund' || $request->input('decision') !== 'approve'), 'accepted'],
        ]);
        try {
            $service->decide($orderAction, $request->user(), $data['decision'] === 'approve');
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['order_action' => $exception->getMessage()]);
        }

        return back()->with('success', $data['decision'] === 'approve' ? 'Order action approved.' : 'Order action rejected.');
    }
}
