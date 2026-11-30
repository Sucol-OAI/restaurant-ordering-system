<?php

namespace App\Http\Controllers;

use App\Domain\Payments\MonetaryAmount;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\QrPhCheckout;
use App\Services\OrderActionService;
use App\Services\RestaurantBusinessDay;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class OrderActionController extends Controller
{
    public function index(Request $request, OrderActionService $service, WorkspaceRevisionService $revisions): View|JsonResponse
    {
        abort_unless(OrderActionRequest::canReview($request->user()), 403);

        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...OrderActionRequest::STATUSES, 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
            'request' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $day = RestaurantBusinessDay::date();
        if ($request->header('X-Workspace-Scope') === 'approvals') {
            return $revisions->fragment($request, 'orders',
                fn (): string => $this->directory($request, $service, $filters, $day)->fragment('order-approvals'), $day->toDateString());
        }

        return $this->directory($request, $service, $filters, $day);
    }

    private function directory(Request $request, OrderActionService $service, array $filters, Carbon $day): View
    {
        $status = $filters['status'] ?? 'pending';
        $search = trim($filters['search'] ?? '');
        $query = OrderActionRequest::with(['order' => fn ($orders) => $orders
            ->select(['id', 'order_number', 'status', 'customer_name', 'customer_count', 'notes', 'total_amount'])
            ->with('payment:id,order_id,status,payment_method,amount_received,change_amount')
            ->addSelect(['qr_intent_open' => QrPhCheckout::selectRaw('1')->whereColumn('order_id', 'orders.id')->whereNotNull('intent_id')]),
            'reviewer:id,name']);
        $reviewId = (int) ($filters['request'] ?? session('approval_review', 0));
        $requests = (clone $query)->when($status !== 'all', fn ($rows) => $rows->where('status', $status))
            ->when($search !== '', function ($rows) use ($search): void {
                $term = '%'.$search.'%';
                $rows->where(fn ($match) => $match->whereLike('requester_name', $term)
                    ->orWhereHas('order', fn ($order) => $order->whereLike('order_number', $term))
                    ->when(ctype_digit($search), fn ($staff) => $staff->orWhere('requested_by', $search)));
            })->orderBy('id', $status === 'pending' ? 'asc' : 'desc')->paginate(12)->appends($request->except('request'));
        $reviews = $requests->getCollection()->keyBy('id');
        if ($reviewId && ! $reviews->has($reviewId)) {
            $selected = (clone $query)->find($reviewId);
            if ($selected) {
                $reviews->put($reviewId, $selected);
            } else {
                abort_unless($request->header('X-Workspace-Scope') === 'approvals', 404);
            }
        }
        $blockers = $reviews->filter(fn (OrderActionRequest $approval) => $approval->status === 'pending')
            ->map(fn (OrderActionRequest $approval) => $service->approvalBlocker($approval, $approval->order));
        $totals = RestaurantBusinessDay::constrain(OrderActionRequest::query(), 'decided_at', $day)
            ->whereIn('status', ['approved', 'rejected'])->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $totals['pending'] = OrderActionRequest::where('status', 'pending')->count();

        return view('restaurant.order-actions', compact('requests', 'reviews', 'reviewId', 'blockers', 'totals', 'status', 'search'));
    }

    public function store(Request $request, Order $order, OrderActionService $service): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(OrderActionRequest::LABELS))],
            'submission_key' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
            'customer_name' => ['exclude_unless:action,edit', 'nullable', 'string', 'max:120'],
            'customer_count' => ['exclude_unless:action,edit', 'required', 'integer', 'min:1', 'max:1000'],
            'notes' => ['exclude_unless:action,edit', 'nullable', 'string', 'max:500'],
            'counted_amount' => ['exclude_unless:action,cash_discrepancy', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.MonetaryAmount::MAX],
        ]);
        try {
            $submitted = $service->submit($order, $request->user(), $data);
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            return back()->withErrors(['order_action' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => $submitted ? 'pending' : 'already_submitted'], $submitted ? 201 : 200);
        }

        return back()->with('success', $submitted ? 'Order action sent for supervisor review.' : 'This order action was already submitted.');
    }

    public function decide(Request $request, OrderActionRequest $orderAction, OrderActionService $service): RedirectResponse|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'current_password' => ['required', 'current_password'],
            'refund_verified' => [Rule::excludeIf($orderAction->action !== 'refund' || $request->input('decision') !== 'approve'), 'accepted'],
        ]);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                $validator->validate();
            }

            return back()->withErrors($validator)->with('approval_review', $orderAction->id);
        }
        $data = $validator->validated();
        try {
            $service->decide($orderAction, $request->user(), $data['decision'] === 'approve');
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            return back()->withErrors(['order_action' => $exception->getMessage()])->with('approval_review', $orderAction->id);
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected']);
        }

        return back()->with('success', $data['decision'] === 'approve' ? 'Order action approved.' : 'Order action rejected.');
    }
}
