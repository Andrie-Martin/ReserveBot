<?php

namespace App\Http\Controllers;

use App\Models\AccountChangeRequest;
use App\Models\Department;
use App\Models\User;
use App\Services\AdminChanges;
use App\Support\AccountFields;
use App\Support\EmailSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Another Admin's account (every Admin; reached from Departments or Accounts).
 *
 * Changing an Admin's details, turning their account off or on, moving them to another department or deleting
 * their account is never done at once: it's a request the Admin approves or declines on their home page or with
 * the emailed buttons (App\Services\AdminChanges). Nothing changes until then. An Admin's own account is changed on
 * My account, and an Admin who forgot their password uses "Forgot your password?" on the login page.
 */
class AdminAccountsController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Type the admin’s name.',
    ];

    public function __construct(private AdminChanges $changes) {}

    public function show(Request $request, User $account): View|RedirectResponse
    {
        if ($account->is($request->user())) {
            return redirect()->route('account');
        }
        $this->check($account);

        return view('departments.admin', [
            'account' => $account->load('department'),
            'hasHistory' => $account->hasHistory(),
            'otherActiveAdmins' => User::where('department_id', $account->department_id)->where('role', 'admin')
                ->where('is_active', true)->whereKeyNot($account->id)->count(),
            'departments' => Department::orderBy('name')->get(),
            // Waiting ones first, then the last few answered
            'requests' => AccountChangeRequest::where('target_id', $account->id)->with('requester.department')
                ->latest()->limit(10)->get()->sortByDesc(fn (AccountChangeRequest $r) => $r->isOpen())->values(),
            'cantAnswer' => self::cantAnswer($account),
        ]);
    }

    /** Asks the Admin to agree to new details: name, email, and whether the account can log in */
    public function update(Request $request, User $account): RedirectResponse
    {
        $this->check($account, $request->user());
        AccountFields::tidy($request);
        $data = $request->validateWithBag('details', [
            'name' => ['required', 'string', 'max:100'],
            'email' => AccountFields::email('admin', $account->id),
        ], self::MESSAGES + AccountFields::MESSAGES);

        $changes = array_filter([
            'name' => $data['name'] !== $account->name ? $data['name'] : null,
            'email' => $data['email'] !== $account->email ? $data['email'] : null,
        ], fn ($value) => $value !== null);
        if ($request->boolean('is_active') !== $account->is_active) {
            $changes['is_active'] = $request->boolean('is_active');
        }
        if ($changes === []) {
            return back()->withErrors(['request' => 'Nothing to ask: these are '.$account->name.'’s details now.'], 'details')->withInput();
        }

        return $this->ask($request, $account, 'edit', $changes, 'details');
    }

    /** Asks the Admin to agree to move to the department picked on their page */
    public function move(Request $request, User $account): RedirectResponse
    {
        $this->check($account, $request->user());
        $data = $request->validateWithBag('move', [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
        ], ['department_id.*' => 'Pick a department from the list.']);
        if ((int) $data['department_id'] === $account->department_id) {
            return back()->withErrors(['department_id' => $account->name.' is already an Admin of '.$account->department->name.'.'], 'move')->withInput();
        }

        if ($account->isOnlyActiveAdmin()) {
            return back()->withErrors(['department_id' => self::onlyAdmin($account)], 'move')->withInput();
        }

        return $this->ask($request, $account, 'move', ['department_id' => (int) $data['department_id']], 'move');
    }

    /** Asks the Admin to agree to delete their account (turned off instead when it has history) */
    public function destroy(Request $request, User $account): RedirectResponse
    {
        $this->check($account, $request->user());

        return $this->ask($request, $account, 'delete', [], 'delete');
    }

    private function ask(Request $request, User $account, string $action, array $changes, string $bag): RedirectResponse
    {
        if ($problem = self::cantAnswer($account)) {
            return back()->withErrors(['request' => $problem], $bag)->withInput();
        }
        [$asked, $emailed] = $this->changes->ask($request->user(), $account, $action, $changes);

        return redirect()->route('admins.show', $account)->with('status', self::askedMessage($account, $asked, $emailed));
    }

    /** Why $account could never answer a request (turned off, with no connected email to answer by), or null */
    public static function cantAnswer(User $account): ?string
    {
        return ! $account->is_active && ! $account->hasConnectedEmail()
            ? $account->name.'’s account is turned off and its email isn’t connected, so they would have no way to answer a request.'
            : null;
    }

    /** Why an Admin can't be moved away from their department */
    public static function onlyAdmin(User $account): string
    {
        return $account->name.' is the only Admin of '.$account->department->name.' who can log in, so moving them would leave it with nobody to run it. Add or turn on another Admin there first.';
    }

    /** What the Admin who asked is told */
    public static function askedMessage(User $account, AccountChangeRequest $asked, bool $emailed): string
    {
        $how = match (true) {
            $emailed && ! EmailSetup::sends() => 'Email isn’t being delivered on this site, so nothing was sent. They see it on their home page when they log in.',
            $emailed && ! $account->is_active => 'We emailed them: their account is turned off, so they answer with the email’s buttons.',
            $emailed => 'We emailed them, and they can answer on their home page too.',
            default => 'Their email isn’t connected, so they see it on their home page when they log in.',
        };

        return 'Asked '.$account->name.' to approve: '.$asked->summary().'. Nothing changes until they do. '
            .$how.' If they don’t answer by '.$asked->expires_at->format('M j, g:i A').', the request ends and nothing changes.';
    }

    /** Only Admin accounts, and never your own (that's My account) */
    private function check(User $account, ?User $viewer = null): void
    {
        abort_unless($account->role === 'admin' && ! $account->is($viewer), 404);
    }
}
