<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Services\AccountDeletionMail;
use App\Services\AccountDeletionService;
use App\Services\StaffAccountAccess;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountDeletionRequestController extends Controller
{
    public function store(Request $request, AccountDeletionService $service): RedirectResponse
    {
        $data = $request->validateWithBag('deletionRequest', [
            'current_password' => ['required', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
            'role' => ['prohibited'],
            'requester_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'account_id' => ['prohibited'],
            'status' => ['prohibited'],
            'resolver_id' => ['prohibited'],
        ]);
        $service->submit($request->user(), $data['current_password'], $data['reason'] ?? null);

        return redirect(route('profile.edit').'#profile/security')->with('deletionFeedback', 'Request submitted.');
    }

    public function withdraw(Request $request, AccountDeletionRequest $accountDeletionRequest, AccountDeletionService $service): RedirectResponse
    {
        [, $changed] = $service->resolve($request->user(), $accountDeletionRequest, AccountDeletionRequest::WITHDRAWN);

        return redirect(route('profile.edit').'#profile/security')
            ->with($changed ? 'deletionFeedback' : 'deletionConflict', $changed ? 'Request withdrawn.' : 'This request has already been resolved. Its current saved state is shown.');
    }

    public function index(Request $request, WorkspaceRevisionService $revisions): Response|JsonResponse
    {
        Gate::authorize('reviewAny', AccountDeletionRequest::class);
        if ($request->header('X-Workspace-Scope') === 'deletion-admin') {
            return $revisions->fragment($request, StaffAccountAccess::REVISION, fn (): string => $this->requestList($request)->render());
        }

        return response($this->requestList($request)->render())->header('Cache-Control', 'no-store');
    }

    private function requestList(Request $request): View
    {
        $history = $request->query('group') === 'history';
        $records = AccountDeletionRequest::query()->reviewableBy($request->user())->with('requester:id,status');
        $records = $history ? $records->where('status', '!=', AccountDeletionRequest::PENDING)
            : $records->actionableBy($request->user());
        $requests = $records->latest('id')->paginate(10)->appends(['group' => $history ? 'history' : 'pending']);

        return view('restaurant.partials.deletion-request-list', compact('requests', 'history'));
    }

    public function show(Request $request, AccountDeletionRequest $accountDeletionRequest, AccountDeletionMail $mail, WorkspaceRevisionService $revisions): Response|JsonResponse
    {
        Gate::authorize('review', $accountDeletionRequest);
        if ($request->header('X-Workspace-Scope') === 'deletion-admin') {
            return $revisions->fragment($request, StaffAccountAccess::REVISION, function () use ($accountDeletionRequest, $mail): string {
                $record = $accountDeletionRequest->fresh();
                abort_unless($record !== null, 404);

                return $this->requestReview($record, $mail)->render();
            });
        }

        return response($this->requestReview($accountDeletionRequest, $mail)->render())->header('Cache-Control', 'no-store');
    }

    private function requestReview(AccountDeletionRequest $record, AccountDeletionMail $mail): View
    {
        $record->load('requester:id,status,role');

        return view('restaurant.partials.deletion-request-review', [
            'record' => $record,
            'canRetryEmail' => $mail->canRetry($record),
        ]);
    }

    public function decide(Request $request, AccountDeletionRequest $accountDeletionRequest, AccountDeletionService $service): JsonResponse
    {
        Gate::authorize('review', $accountDeletionRequest);
        $data = $request->validate([
            'decision' => ['required', Rule::in([AccountDeletionRequest::APPROVED, AccountDeletionRequest::REJECTED])],
            'explanation' => ['required_if:decision,rejected', 'nullable', 'string', 'max:300'],
            'requester_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'account_id' => ['prohibited'],
            'resolver_id' => ['prohibited'],
            'role' => ['prohibited'],
            'outcome' => ['prohibited'],
        ]);
        [$record, $changed] = $service->resolve($request->user(), $accountDeletionRequest, $data['decision'], $data['explanation'] ?? null);

        return response()->json([
            'message' => $changed ? ($record->status === AccountDeletionRequest::APPROVED ? 'Request approved. Account deactivated.' : 'Request rejected.')
                : 'This request has already been resolved. Its current saved state is shown.',
            'status' => $record->status,
            'account_status_changed' => $changed && $record->status === AccountDeletionRequest::APPROVED,
            'review_url' => route('account-deletion.show', $record),
        ], $changed ? 200 : 409);
    }

    public function retryEmail(Request $request, AccountDeletionRequest $accountDeletionRequest, StaffAccountAccess $access, AccountDeletionMail $mail): JsonResponse
    {
        $queued = $access->transaction(function () use ($request, $accountDeletionRequest, $access, $mail): bool {
            $actor = $access->activeActor($request->user()->id);
            Gate::forUser($actor)->authorize('review', $accountDeletionRequest);

            return $mail->schedule($accountDeletionRequest->id);
        });

        return response()->json([
            'message' => $queued ? 'Decision email queued.' : 'The email could not be queued. Review its current delivery status.',
            'review_url' => route('account-deletion.show', $accountDeletionRequest),
        ], $queued ? 200 : 409);
    }

    public function state(Request $request, WorkspaceRevisionService $revisions): JsonResponse
    {
        return DB::transaction(function () use ($request, $revisions): JsonResponse {
            $actor = $request->user();
            $version = $revisions->versions([StaffAccountAccess::REVISION])[StaffAccountAccess::REVISION];
            $revision = hash('sha256', implode(':', [$actor->id, $actor->role, $version]));
            $data = ['revision' => $revision, 'changed' => $request->query('revision') !== $revision];
            if ($data['changed']) {
                $data['own'] = $actor->deletionRequests()->latest('id')->first(['id', 'status', 'outcome']);
                if ($actor->isAdmin()) {
                    $data['pending_count'] = AccountDeletionRequest::query()->actionableBy($actor)->count();
                }
            }

            return response()->json($data)->header('Cache-Control', 'no-store');
        });
    }
}
