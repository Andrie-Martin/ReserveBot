<?php

namespace App\Http\Controllers;

use App\Models\AccountChangeRequest;
use App\Models\Department;
use App\Models\DepartmentConfig;
use App\Models\NoClassDay;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AdminChanges;
use App\Services\DepartmentSetup;
use App\Support\AccountFields;
use App\Support\EmailSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Departments, for every Admin (December 2026: the College admin account was merged into the Admin).
 *
 * Every department at a glance, adding a department (and renaming one), and each department's Admin accounts.
 * Making a new Admin, for any department, happens at once. Changing, moving or deleting an Admin who already has an
 * account needs that Admin's consent: it's a request they approve or decline (App\Services\AdminChanges), made here
 * ("move an Admin here") or on the Admin's own page (AdminAccountsController). An Admin's own account is changed on
 * My account. Every change is written to the log (who did what; never a password).
 */
class DepartmentsController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Type the admin’s name.',
    ];

    private const DEPARTMENT_MESSAGES = [
        'name.required' => 'Type the department’s name.',
        'name.max' => 'Keep the department’s name under 100 characters.',
        'name.unique' => 'There is already a department with that name.',
        'contact_email.*' => 'That doesn’t look like an email address. Leave it empty if the department has none.',
    ];

    public function __construct(private AdminChanges $changes) {}

    /** Every department, with how many accounts and rooms it has and how many requests are waiting */
    public function index(Request $request): View
    {
        $user = $request->user();
        $departments = Department::query()
            ->withCount([
                'rooms',
                'users as admins_count' => fn ($query) => $query->where('role', 'admin'),
                'users as active_admins_count' => fn ($query) => $query->where('role', 'admin')->where('is_active', true),
                'users as staff_count' => fn ($query) => $query->where('role', 'lab_staff'),
                'users as blocks_count' => fn ($query) => $query->where('role', 'rep'),
            ])
            ->orderBy('name')
            ->get();

        // Bookings waiting for approval, per department (through the account that booked)
        $waiting = Reservation::query()->where('status', 'Pending')
            ->join('users', 'users.id', '=', 'reservations.user_id')
            ->groupBy('users.department_id')
            ->selectRaw('users.department_id as department_id, count(*) as waiting')
            ->pluck('waiting', 'department_id');

        // What each department still has to add before its blocks can book (its Admins see the same steps)
        $setup = collect(DepartmentSetup::counts($departments->modelKeys()))
            ->map(fn (array $counts) => DepartmentSetup::fromCounts($counts)['left']);

        return view('departments.index', [
            'user' => $user,
            'departments' => $departments,
            'waiting' => $waiting,
            'setupLeft' => $setup,
            // Requests this Admin sent that are still waiting for an answer
            'sent' => AccountChangeRequest::open()->where('requested_by', $user->id)->with('target.department')->oldest()->get(),
        ]);
    }

    /**
     * Adds a department. It starts with the usual booking rules and nothing else: no rooms, timetable, equipment
     * or accounts yet. The next step is its first Admin (the page this goes to), who then adds the rest.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->departmentData($request, 'department');

        $department = DB::transaction(function () use ($data) {
            $department = Department::create([
                'name' => $data['name'],
                'slug' => Department::uniqueSlug($data['name']),
                'contact_email' => $data['contact_email'] ?? null,
            ]);
            $department->config()->create(DepartmentConfig::DEFAULTS);     // open Mon to Sat, 7:30 AM to 9:00 PM, approval needed, ...
            NoClassDay::addBuiltIn($department->id);                       // the Philippine holidays and the PUP calendar's breaks

            return $department;
        });
        Log::info('Admin added a department', ['by' => $request->user()->id, 'department_id' => $department->id]);

        return redirect()->route('departments.show', $department)->with('status', 'Added '.$department->name
            .'. Next, give it an Admin below. The Admin then adds its rooms, timetable, equipment and accounts.');
    }

    /** Renames a department, or changes its contact email */
    public function update(Request $request, Department $department): RedirectResponse
    {
        $data = $this->departmentData($request, 'department', $department);
        $department->update(['name' => $data['name'], 'contact_email' => $data['contact_email'] ?? null]);
        Log::info('Admin changed a department', ['by' => $request->user()->id, 'department_id' => $department->id]);

        return redirect()->route('departments.show', $department)->with('status', 'Saved '.$department->name.'.');
    }

    /** One department's Admin accounts, the form that adds one, and its details */
    public function show(Request $request, Department $department): View
    {
        $user = $request->user();

        return view('departments.show', [
            'user' => $user,
            'department' => $department,
            'admins' => User::where('department_id', $department->id)->where('role', 'admin')
                ->get()->sortBy(fn (User $admin) => Str::lower($admin->name))->values(),
            'setupLeft' => DepartmentSetup::for($department)['left'],
            // Admins of the other departments, who could be asked to move here (not yourself: that's not a request)
            'otherAdmins' => User::with('department')->where('role', 'admin')
                ->where('department_id', '!=', $department->id)->whereKeyNot($user->id)->get()
                ->sortBy(fn (User $admin) => Str::lower($admin->department->name.' '.$admin->name))->values(),
            'emailSends' => EmailSetup::sends(),
        ]);
    }

    /** Makes an Admin account for the department, with a starting password the person replaces at the first login */
    public function storeAdmin(Request $request, Department $department): RedirectResponse
    {
        AccountFields::tidy($request);
        $data = $request->validateWithBag('add', [
            'name' => ['required', 'string', 'max:100'],
            'email' => AccountFields::email('admin'),
            'password' => AccountFields::password(),
        ], self::MESSAGES + AccountFields::MESSAGES);

        $admin = User::create([
            'department_id' => $department->id,
            'role' => 'admin',
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'must_change_password' => true,
            'is_active' => true,
        ]);
        Log::info('Admin made an Admin account', ['by' => $request->user()->id, 'account' => $admin->id, 'department_id' => $department->id]);

        $message = 'Made an Admin account for '.$admin->name.' ('.$department->name.'). Give them the starting password; they’ll pick their own when they first log in.';
        $back = redirect()->route('departments.show', $department);
        if (! $admin->sendConnectEmail(welcome: true)) {
            return $back->with('status', $message)
                ->with('problem', 'The welcome email to '.$admin->email.' couldn’t be sent (see README, Email). After they log in, they can send the link again from My account.');
        }

        return $back->with('status', $message.EmailSetup::sentNote($admin->email, 'their email'));
    }

    /** Asks the Admin picked on a department's page to agree to move to that department */
    public function moveHere(Request $request, Department $department): RedirectResponse
    {
        $data = $request->validateWithBag('move', [
            'account_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'admin')],
        ], ['account_id.*' => 'Pick an Admin from the list.']);

        $account = User::findOrFail($data['account_id']);
        $back = redirect()->route('departments.show', $department);
        if ($account->is($request->user())) {
            return $back->withErrors(['account_id' => 'To work in another department, ask one of its Admins to make you an account there.'], 'move');
        }
        if ($account->department_id === $department->id) {
            return $back->withErrors(['account_id' => $account->name.' is already an Admin of '.$department->name.'.'], 'move');
        }
        if ($problem = AdminAccountsController::cantAnswer($account)) {
            return $back->withErrors(['account_id' => $problem], 'move');
        }
        if ($account->isOnlyActiveAdmin()) {
            return $back->withErrors(['account_id' => AdminAccountsController::onlyAdmin($account)], 'move');
        }

        [$asked, $emailed] = $this->changes->ask($request->user(), $account, 'move', ['department_id' => $department->id]);

        return $back->with('status', AdminAccountsController::askedMessage($account, $asked, $emailed));
    }

    /** A department's name (single spaces, not used by another department) and its optional contact email */
    private function departmentData(Request $request, string $bag, ?Department $department = null): array
    {
        $request->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name'))),
            'contact_email' => filled($request->input('contact_email')) ? Str::lower(trim((string) $request->input('contact_email'))) : null,
        ]);

        return $request->validateWithBag($bag, [
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($department?->id)],
            'contact_email' => ['nullable', 'string', 'max:150', 'email:rfc'],
        ], self::DEPARTMENT_MESSAGES);
    }
}
