<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DepartmentConfig;
use App\Models\User;
use App\Notifications\ConnectEmail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesDisposableDatabase;
use Tests\TestCase;

/**
 * Departments, for every Admin (December 2026: what the College admin did is now part of the Admin). Any Admin sees
 * every department, adds and renames departments, and makes a department's Admin accounts. Lab staff and block
 * accounts can't. Changing an existing Admin is a request (AdminChangeRequestsTest).
 * Database-backed: see Tests\Concerns\UsesDisposableDatabase.
 */
class DepartmentsTest extends TestCase
{
    use UsesDisposableDatabase;

    private Department $cpe;

    private Department $ece;

    private User $cpeAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startDisposableDatabase();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 08:00', 'Asia/Manila'));
        $this->cpe = $this->makeDepartment('Computer Engineering Test Department');
        $this->ece = $this->makeDepartment('Electronics Engineering Test Department');     // new and empty
        $this->cpeAdmin = $this->makeAccount($this->cpe, 'admin', ['name' => 'Cpe Office Admin']);
    }

    protected function tearDown(): void
    {
        $this->stopDisposableDatabase();
        parent::tearDown();
    }

    private function adminForm(array $changes = []): array
    {
        return array_replace(['name' => 'Ana Reyes', 'email' => 'ana.'.uniqid().'@gmail.com', 'password' => 'Starting123'], $changes);
    }

    // ---- what every Admin sees ----

    public function test_an_admin_sees_every_department_at_a_glance(): void
    {
        $this->makeAccount($this->cpe, 'lab_staff');
        $block = $this->makeBlock();
        $rep = $this->makeAccount($this->cpe, 'rep', ['section_id' => $block->id]);
        $this->makeBooking($rep, $this->makeRoom($this->cpe), '2026-11-10 13:00', 'Pending');

        $page = $this->signedInAs($this->cpeAdmin)->get('/departments')->assertOk()
            ->assertSee('Departments')
            ->assertSee($this->cpe->name)
            ->assertSee($this->ece->name)
            ->assertSee('This department has no Admin yet.')        // ECE
            ->assertSee('yours');
        $page->assertSee(route('departments.show', $this->cpe), false)->assertSee(route('departments.show', $this->ece), false);
        // The Admin keeps every page of their own department in the menu, and Departments is added to it
        $page->assertSee(route('today'), false)->assertSee(route('requests'), false)->assertSee(route('accounts.index'), false)
            ->assertSee(route('records'), false)->assertSee(route('departments.index'), false);

        $this->get('/departments/'.$this->cpe->id)->assertOk()
            ->assertSee('Admins of '.$this->cpe->name)->assertSee('Cpe Office Admin')->assertSee('My account');
        // The Admin's pages link here too (the sidebar)
        $this->get('/admin')->assertOk()->assertSee(route('departments.index'), false);
    }

    public function test_lab_staff_and_block_accounts_cant_open_departments(): void
    {
        $this->get('/departments')->assertRedirect('/login');

        $block = $this->makeBlock();
        foreach ([$this->makeAccount($this->cpe, 'lab_staff'), $this->makeAccount($this->cpe, 'rep', ['section_id' => $block->id])] as $account) {
            $this->signedInAs($account);
            $this->get('/departments')->assertForbidden();
            $this->get('/departments/'.$this->cpe->id)->assertForbidden();
            $this->get('/admins/'.$this->cpeAdmin->id)->assertForbidden();
            $this->post('/departments', ['name' => 'Sneaky Department'])->assertForbidden();
            $this->put('/departments/'.$this->cpe->id, ['name' => 'Sneaky Name'])->assertForbidden();
            $this->post('/departments/'.$this->cpe->id.'/admins', $this->adminForm())->assertForbidden();
            $this->put('/admins/'.$this->cpeAdmin->id, ['name' => 'Hacked', 'email' => $this->cpeAdmin->email])->assertForbidden();
            $this->delete('/admins/'.$this->cpeAdmin->id)->assertForbidden();
            if ($account->role === 'lab_staff') {
                // Lab staff get Records in their menu, never Departments
                $this->get('/staff')->assertOk()->assertSee(route('records'), false)->assertDontSee(route('departments.index'), false);
            }
        }
        $this->assertSame(0, Department::where('name', 'Sneaky Department')->count());
        $this->assertSame('Computer Engineering Test Department', $this->cpe->fresh()->name);
        $this->assertSame(1, User::where('department_id', $this->cpe->id)->where('role', 'admin')->count());
    }

    // ---- adding and renaming a department ----

    public function test_an_admin_adds_a_department_that_starts_empty_with_the_usual_rules(): void
    {
        $name = 'Industrial Engineering '.uniqid();

        $this->signedInAs($this->cpeAdmin)->get('/departments')->assertOk()->assertSee('+ Add a department');
        $response = $this->post('/departments', ['name' => '  '.str_replace(' ', '   ', $name).' ', 'contact_email' => ' IE.Office@Gmail.com ']);

        $department = Department::where('name', $name)->sole();
        $response->assertRedirect('/departments/'.$department->id)
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Added '.$name.'.') && str_contains($message, 'give it an Admin'));
        $this->assertSame('ie.office@gmail.com', $department->contact_email);
        $this->assertNotSame('', $department->slug);
        $this->assertLessThanOrEqual(30, strlen($department->slug));

        $rules = DepartmentConfig::where('department_id', $department->id)->sole();
        $this->assertSame('Mon,Tue,Wed,Thu,Fri,Sat', $rules->open_days);
        $this->assertTrue((bool) $rules->requires_approval);
        $this->assertSame(0, $department->rooms()->count());
        $this->assertSame(0, $department->users()->count());

        $this->get('/departments')->assertOk()->assertSee($name)->assertSee('This department has no Admin yet.');
        $this->get('/departments/'.$department->id)->assertOk()
            ->assertSee('Admins of '.$name)->assertSee('to make this department’s first Admin');
        // The Admin who added it stays in their own department
        $this->assertSame($this->cpe->id, $this->cpeAdmin->fresh()->department_id);
    }

    public function test_a_department_needs_a_name_that_no_other_department_has(): void
    {
        $this->signedInAs($this->cpeAdmin)->from('/departments');
        $before = Department::count();

        $this->post('/departments', ['name' => '   '])->assertRedirect('/departments')
            ->assertSessionHasErrorsIn('department', ['name' => 'Type the department’s name.']);
        $this->post('/departments', ['name' => strtoupper($this->cpe->name)])
            ->assertSessionHasErrorsIn('department', ['name' => 'There is already a department with that name.']);
        $this->post('/departments', ['name' => str_repeat('x', 101)])->assertSessionHasErrorsIn('department', 'name');
        $this->post('/departments', ['name' => 'Good Name '.uniqid(), 'contact_email' => 'not-an-email'])
            ->assertSessionHasErrorsIn('department', 'contact_email');

        $this->assertSame($before, Department::count());
    }

    public function test_two_departments_with_alike_names_get_different_internal_codes(): void
    {
        $this->signedInAs($this->cpeAdmin);
        $stem = 'Mechanical Engineering Department '.uniqid();     // longer than the 30-character code
        $this->post('/departments', ['name' => $stem.' North'])->assertSessionHasNoErrors();
        $this->post('/departments', ['name' => $stem.' South'])->assertSessionHasNoErrors();

        $slugs = Department::where('name', 'like', $stem.'%')->pluck('slug');
        $this->assertCount(2, $slugs);
        $this->assertCount(2, $slugs->unique());
    }

    public function test_an_admin_renames_any_department_and_its_accounts_see_the_new_name(): void
    {
        $eceAdmin = $this->makeAccount($this->ece, 'admin', ['name' => 'Ece Office Admin']);

        // Renaming another department's name is allowed too: it isn't one of its Admins' accounts
        $this->signedInAs($this->cpeAdmin)->put('/departments/'.$this->ece->id, ['name' => 'Electronics Renamed', 'contact_email' => ''])
            ->assertRedirect('/departments/'.$this->ece->id)->assertSessionHas('status', 'Saved Electronics Renamed.');
        $this->assertSame('Electronics Renamed', $this->ece->fresh()->name);
        $this->assertNull($this->ece->fresh()->contact_email);

        $this->put('/departments/'.$this->ece->id, ['name' => 'Electronics Renamed'])->assertSessionHasNoErrors();
        $this->put('/departments/'.$this->ece->id, ['name' => $this->cpe->name])
            ->assertSessionHasErrorsIn('department', ['name' => 'There is already a department with that name.']);

        $this->signedInAs($eceAdmin)->get('/admin')->assertOk()->assertSee('Electronics Renamed');
    }

    // ---- making a department's Admin (a new account: no consent needed) ----

    public function test_an_admin_makes_another_departments_first_admin_with_a_starting_password(): void
    {
        $form = $this->adminForm(['name' => '  Ana   Reyes ', 'email' => ' Ana.Reyes.'.uniqid().'@Gmail.com ']);

        $this->signedInAs($this->cpeAdmin)->post('/departments/'.$this->ece->id.'/admins', $form)
            ->assertRedirect('/departments/'.$this->ece->id)
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Made an Admin account for Ana Reyes ('.$this->ece->name.').'));

        $admin = User::where('department_id', $this->ece->id)->sole();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('Ana Reyes', $admin->name);
        $this->assertSame(strtolower(trim($form['email'])), $admin->email);
        $this->assertTrue($admin->must_change_password, 'they pick their own password at the first login');
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('Starting123', $admin->password));
        Notification::assertSentTo($admin, ConnectEmail::class, function (ConnectEmail $mail) use ($admin) {
            $text = implode(' ', $mail->toMail($admin)->introLines);

            return str_contains($text, 'You are now an Admin of the '.$this->ece->name) && ! str_contains($text, 'College');
        });

        $this->get('/departments')->assertOk()->assertDontSee('This department has no Admin yet.');
    }

    public function test_the_form_checks_the_name_email_and_password(): void
    {
        $this->signedInAs($this->cpeAdmin);
        $url = '/departments/'.$this->ece->id.'/admins';
        $this->from('/departments/'.$this->ece->id)->post($url, $this->adminForm(['name' => '']))->assertSessionHasErrorsIn('add', ['name' => 'Type the admin’s name.']);
        $this->post($url, $this->adminForm(['email' => 'not-an-email']))->assertSessionHasErrorsIn('add', 'email');
        $this->post($url, $this->adminForm(['email' => $this->cpeAdmin->email]))->assertSessionHasErrorsIn('add', ['email' => 'Another account already uses that email.']);
        $this->post($url, $this->adminForm(['password' => 'short']))->assertSessionHasErrorsIn('add', 'password');
        $this->assertSame(0, User::where('department_id', $this->ece->id)->count());
        $this->post('/departments/999999/admins', $this->adminForm())->assertNotFound();
    }

    public function test_the_new_admin_logs_in_picks_a_password_and_runs_their_own_department(): void
    {
        $form = $this->adminForm();
        $this->signedInAs($this->cpeAdmin)->post('/departments/'.$this->ece->id.'/admins', $form)->assertSessionHasNoErrors();
        $admin = User::where('department_id', $this->ece->id)->sole();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['email' => $form['email'], 'password' => 'Starting123'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/welcome');
        $this->put('/welcome', ['password' => 'MyOwnPass123', 'password_confirmation' => 'MyOwnPass123'])->assertRedirect('/account');
        $this->get('/admin')->assertOk()->assertSee($this->ece->name);
        $this->get('/accounts')->assertOk()->assertSee('Admin accounts are made on');
        $this->get('/departments')->assertOk();
        $this->assertFalse($admin->fresh()->must_change_password);
    }

    public function test_the_first_admin_of_a_new_department_can_open_every_page_while_it_is_still_empty(): void
    {
        $name = 'Civil Engineering '.uniqid();
        $this->signedInAs($this->cpeAdmin)->post('/departments', ['name' => $name])->assertSessionHasNoErrors();
        $department = Department::where('name', $name)->sole();
        $this->post('/departments/'.$department->id.'/admins', ['name' => 'Civil Admin', 'email' => 'civil.'.uniqid().'@gmail.com', 'password' => 'Starting123'])
            ->assertSessionHasNoErrors();
        $admin = User::where('department_id', $department->id)->sole();
        $admin->forceFill(['must_change_password' => false, 'email_verified_at' => now()])->save();

        $this->signedInAs($admin);
        $this->get('/admin')->assertOk()->assertSee($name);
        foreach (['/today', '/requests', '/records', '/records/rooms', '/records/equipment', '/rooms', '/manage/rooms', '/manage/equipment',
            '/manage/rules', '/manage/timetable', '/accounts', '/account', '/departments'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->post('/manage/rooms', ['name' => 'CE-'.substr(uniqid(), -6)])->assertSessionHasNoErrors();
        $this->assertSame(1, $department->rooms()->count());
    }

    // ---- the server command (the first Admin, or the way back in) ----

    public function test_the_command_makes_an_admin_for_a_department_who_must_pick_a_password(): void
    {
        $email = 'chair.'.uniqid().'@gmail.com';
        $this->artisan('admin:make', ['name' => '  Dept   Chair ', 'email' => strtoupper($email), '--department' => $this->ece->slug, '--password' => 'Starting123'])
            ->expectsOutputToContain('Made an Admin account for Dept Chair')
            ->assertExitCode(0);

        $made = User::where('email', $email)->sole();
        $this->assertSame('admin', $made->role);
        $this->assertSame($this->ece->id, $made->department_id);
        $this->assertSame('Dept Chair', $made->name);
        $this->assertTrue($made->must_change_password);
        $this->assertTrue(Hash::check('Starting123', $made->password));

        // The same email again, a weak password, a bad email, a department that doesn't exist: nothing is made
        $this->artisan('admin:make', ['name' => 'Again', 'email' => $email, '--department' => $this->ece->slug, '--password' => 'Starting123'])->assertExitCode(1);
        $this->artisan('admin:make', ['name' => 'Weak', 'email' => 'weak.'.uniqid().'@gmail.com', '--department' => $this->ece->slug, '--password' => 'short'])->assertExitCode(1);
        $this->artisan('admin:make', ['name' => 'Bad', 'email' => 'not-an-email', '--department' => $this->ece->slug, '--password' => 'Starting123'])->assertExitCode(1);
        $this->artisan('admin:make', ['name' => 'Nowhere', 'email' => 'nowhere.'.uniqid().'@gmail.com', '--department' => 'no-such-dept', '--password' => 'Starting123'])
            ->expectsOutputToContain('There is no department with the short name')->assertExitCode(1);
        $this->assertSame(1, User::where('email', $email)->count());
        $this->assertSame(0, User::whereIn('name', ['Again', 'Weak', 'Bad', 'Nowhere'])->count());
    }

    public function test_every_account_needs_a_department(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        User::whereKey($this->cpeAdmin->id)->update(['department_id' => null]);
    }
}
