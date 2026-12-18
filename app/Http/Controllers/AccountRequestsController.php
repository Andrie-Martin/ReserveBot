<?php

namespace App\Http\Controllers;

use App\Models\AccountChangeRequest;
use App\Services\AdminChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Answering a request to change an Admin's account (see App\Services\AdminChanges): the Admin it is about approves
 * or declines on their home page or with the emailed buttons; the Admin who asked can cancel it while it waits.
 */
class AccountRequestsController extends Controller
{
    public function __construct(private AdminChanges $changes) {}

    /** POST: the Admin it is about agrees (home page) */
    public function approve(Request $request, AccountChangeRequest $accountRequest): RedirectResponse
    {
        abort_unless($accountRequest->target_id === $request->user()->id, 404);
        [$done, $message] = $this->changes->approve($accountRequest, 'app');

        // Approving can turn off or delete the account itself: then the browser is logged out with the answer
        $account = $request->user()->fresh();
        if (! $account || ! $account->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', $message);
        }

        return redirect()->to(route('admin.home').'#account-requests')->with($done ? 'status' : 'problem', $message);
    }

    /** POST: the Admin it is about says no (home page) */
    public function decline(Request $request, AccountChangeRequest $accountRequest): RedirectResponse
    {
        abort_unless($accountRequest->target_id === $request->user()->id, 404);
        [$done, $message] = $this->changes->decline($accountRequest, 'app');

        return redirect()->to(route('admin.home').'#account-requests')->with($done ? 'status' : 'problem', $message);
    }

    /** DELETE: the Admin who asked takes it back while it waits */
    public function cancel(Request $request, AccountChangeRequest $accountRequest): RedirectResponse
    {
        abort_unless($accountRequest->requested_by === $request->user()->id, 404);
        [$done, $message] = $this->changes->cancel($accountRequest, $request->user());

        return back()->with($done ? 'status' : 'problem', $message);
    }

    /**
     * The emailed Approve and Decline buttons (a signed link: it works without logging in, until the request ends).
     * Opening the link only shows the request; it is answered when a button on the page is pressed, so link checkers
     * in email apps can't answer it.
     */
    public function email(Request $request, AccountChangeRequest $accountRequest): View|RedirectResponse
    {
        if ($request->isMethod('post')) {
            $answer = (string) $request->input('answer');
            abort_unless(in_array($answer, ['approve', 'decline'], true), 422);
            [$done, $message] = $answer === 'approve'
                ? $this->changes->approve($accountRequest, 'email')
                : $this->changes->decline($accountRequest, 'email');

            // Deleting the account removes the request too: show the answer on its own
            if (! AccountChangeRequest::whereKey($accountRequest->id)->exists()) {
                return view('account_requests.done', ['ok' => $done, 'message' => $message]);
            }

            return redirect()->to($request->fullUrl())->with($done ? 'status' : 'problem', $message);
        }

        return view('account_requests.email', [
            'item' => $accountRequest->load('target.department', 'requester.department'),
            'picked' => in_array($request->query('picked'), ['approve', 'decline'], true) ? $request->query('picked') : null,
        ]);
    }
}
