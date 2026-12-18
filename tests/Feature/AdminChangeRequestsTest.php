<?php

namespace Tests\Feature;

use App\Models\AccountChangeRequest;
use App\Models\Department;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\AccountChangeAnswered;
use App\Notifications\AccountChangeAsked;
use App\Notifications\ConnectEmail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesDisposableDatabase;
use Tests\TestCase;

/**
 * An Admin can't change, move, turn off or delete another Admin's account on their own: it's a request, and nothing
 * changes until that Admin approves it on their home page or with the emailed buttons. Requests end after 7 days.
 * Database-backed: see Tests\Concerns\UsesDisposableDatabase.
 */
class AdminChangeRequestsTest extends TestCase
{
    use UsesDisposableDatabase;

    private Department $cpe;

    private Department $ece;

    private User $ana;      // asks

    private User $ben;      // is asked

    protected function setUp(): void
    {
        parent::setUp();
        $this->startDisposableDatabase();
        config(['mail.default' => 'smtp']);     // notifications are faked; "We emailed them" is only said for a mailer that delivers
        $this->travelTo(CarbonImmutable::parse('2026-11-09 08:00', 'Asia/Manila'));
        $this->cpe = $this->makeDepartment('Computer Engineering Test Department');
        $this->ece = $this->makeDepartment('Electronics Engineering Test Department');
        $this->ana = $this->makeAccount($this->cpe, 'admin', ['name' => 'Ana Reyes']);
        $this->ben = $this->makeAccount($this->cpe, 'admin', ['name' => 'Ben Cruz']);
    }

    protected function tearDown(): void
    {
        $this->stopDisposableDatabase();
        parent::tearDown();
    }

    private function details(User $account, array $changes = []): array
    {
        return array_replace(['name' => $account->name, 'email' => $account->email, 'is_active' => $account->is_active ? 1 : null], $changes);
    }

    private function waiting(User $target): AccountChangeRequest
    {
        return AccountChangeRequest::where('target_id', $target->id)->where('status', 'pending')->sole();
    }

    // ---- asking ----

    public function test_changing_another_admin_is_only_a_request_until_they_approve(): void
    {
        $newEmail = 'ben.cruz.'.uniqid().'@gmail.com';
        $this->signedInAs($this->ana)->get('/admins/'.$this->ben->id)->assertOk()
            ->assertSee('Ask Ben Cruz to approve')->assertSee('Nothing changes until they approve it')
            ->assertDontSee('Set password');

        $this->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Benjamin Cruz', 'email' => $newEmail]))
            ->assertRedirect('/admins/'.$this->ben->id)
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Asked Ben Cruz to approve: change the name to “Benjamin Cruz”; change the email to '.$newEmail.'.')
                && str_contains($message, 'Nothing changes until they do.') && str_contains($message, 'We emailed them'));

        // Nothing changed yet
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
        $this->assertNotSame($newEmail, $this->ben->fresh()->email);
        $request = $this->waiting($this->ben);
        $this->assertSame('edit', $request->action);
        $this->assertSame($this->ana->id, $request->requested_by);
        $this->assertTrue($request->expires_at->equalTo(now()->addDays(7)));
        Notification::assertSentTo($this->ben, AccountChangeAsked::class);
        $this->get('/admins/'.$this->ben->id)->assertOk()->assertSee('Waiting for an answer', false)->assertSee('Cancel');

        // Ben sees it on his home page, worded for him, and approves
        $this->signedInAs($this->ben)->get('/admin')->assertOk()
            ->assertSee('Requests about your account')
            ->assertSee('Change your name to “Benjamin Cruz”', false)
            ->assertSee('Change your email to '.$newEmail)
            ->assertSee('Ana Reyes');
        $this->post('/account-requests/'.$request->id.'/approve')
            ->assertRedirect('/admin#account-requests')
            ->assertSessionHas('status', fn ($message) => str_starts_with($message, 'Done.') && str_contains($message, 'Your email is now '.$newEmail));

        $fresh = $this->ben->fresh();
        $this->assertSame('Benjamin Cruz', $fresh->name);
        $this->assertSame($newEmail, $fresh->email);
        $this->assertNull($fresh->email_verified_at, 'a new email is connected again');
        Notification::assertSentTo($fresh, ConnectEmail::class);
        Notification::assertSentTo($this->ana, AccountChangeAnswered::class);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('app', $request->fresh()->answered_via);
        $this->get('/admin')->assertOk()->assertDontSee('Requests about your account');
    }

    public function test_declining_changes_nothing(): void
    {
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Someone Else']))->assertSessionHasNoErrors();
        $request = $this->waiting($this->ben);

        $this->signedInAs($this->ben)->post('/account-requests/'.$request->id.'/decline')
            ->assertRedirect('/admin#account-requests')
            ->assertSessionHas('status', fn ($message) => str_starts_with($message, 'Declined. Nothing about your account changed.'));
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
        $this->assertSame('declined', $request->fresh()->status);
        Notification::assertSentTo($this->ana, AccountChangeAnswered::class);

        // Answering again does nothing
        $this->post('/account-requests/'.$request->id.'/approve')->assertSessionHas('problem', 'This request was already declined. Nothing was changed.');
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
        $this->signedInAs($this->ana)->get('/admins/'.$this->ben->id)->assertOk()->assertSee('Declined');
    }

    public function test_the_admin_who_asked_can_cancel_while_it_waits_and_nobody_else_can(): void
    {
        $other = $this->makeAccount($this->ece, 'admin', ['name' => 'Other Admin']);
        $this->signedInAs($this->ana)->delete('/admins/'.$this->ben->id)->assertSessionHasNoErrors();
        $request = $this->waiting($this->ben);

        // Ana sees it on Departments too, waiting
        $this->get('/departments')->assertOk()->assertSee('Your requests waiting for an answer')->assertSee('Ben Cruz');

        foreach ([$this->ben, $other] as $account) {
            $this->signedInAs($account)->delete('/account-requests/'.$request->id)->assertNotFound();
        }
        // and nobody but Ben can answer it
        foreach ([$this->ana, $other] as $account) {
            $this->signedInAs($account)->post('/account-requests/'.$request->id.'/approve')->assertNotFound();
            $this->post('/account-requests/'.$request->id.'/decline')->assertNotFound();
        }
        $this->assertSame('pending', $request->fresh()->status);

        $this->signedInAs($this->ana)->from('/admins/'.$this->ben->id)->delete('/account-requests/'.$request->id)
            ->assertRedirect('/admins/'.$this->ben->id)->assertSessionHas('status', 'Cancelled your request to Ben Cruz. Nothing was changed.');
        $this->assertSame('cancelled', $request->fresh()->status);

        $this->signedInAs($this->ben)->post('/account-requests/'.$request->id.'/approve')->assertSessionHas('problem', 'This request was cancelled. Nothing was changed.');
        $this->assertNotNull(User::find($this->ben->id));
    }

    public function test_one_waiting_request_of_each_kind_and_nothing_to_ask_is_refused(): void
    {
        $this->signedInAs($this->ana)->from('/admins/'.$this->ben->id);
        $this->put('/admins/'.$this->ben->id, $this->details($this->ben))
            ->assertSessionHasErrorsIn('details', ['request' => 'Nothing to ask: these are Ben Cruz’s details now.']);

        $this->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'First Name']))->assertSessionHasNoErrors();
        $this->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Second Name']))
            ->assertSessionHasErrorsIn('details', 'request');
        $this->get('/admins/'.$this->ben->id)->assertOk()->assertSee('A request for new details is already waiting for their answer.');

        // Another Admin can't pile on either, but a different kind of request is fine
        $other = $this->makeAccount($this->ece, 'admin', ['name' => 'Other Admin']);
        $this->signedInAs($other)->from('/admins/'.$this->ben->id)
            ->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Third Name']))
            ->assertSessionHasErrorsIn('details', 'request');
        $this->put('/admins/'.$this->ben->id.'/department', ['department_id' => $this->ece->id])->assertSessionHasNoErrors();

        $this->assertSame(2, AccountChangeRequest::where('target_id', $this->ben->id)->where('status', 'pending')->count());
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
    }

    public function test_an_unanswered_request_ends_after_seven_days(): void
    {
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Late Name']))->assertSessionHasNoErrors();
        $request = $this->waiting($this->ben);

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->signedInAs($this->ben)->get('/admin')->assertOk()->assertDontSee('Requests about your account');
        $this->post('/account-requests/'.$request->id.'/approve')
            ->assertSessionHas('problem', fn ($message) => str_contains($message, 'without an answer, so nothing was changed.'));
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
        $this->assertSame('Ended without an answer', $request->fresh()->stateLabel());

        // It no longer counts as waiting: Ana can ask again
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Late Name']))->assertSessionHasNoErrors();
    }

    // ---- the emailed buttons ----

    public function test_the_emailed_buttons_open_a_page_and_only_its_buttons_answer(): void
    {
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Emailed Name']))->assertSessionHasNoErrors();
        $request = $this->waiting($this->ben);

        // The email has both buttons, each a signed link to the page
        $mail = (new AccountChangeAsked($request))->toMail($this->ben);
        $html = (string) $mail->render();
        $this->assertStringContainsString('Approve', $html);
        $this->assertStringContainsString('Decline', $html);
        $this->assertStringContainsString(e($request->emailUrl('approve')), $html);
        $this->assertStringContainsString(e($request->emailUrl('decline')), $html);
        $this->assertStringContainsString('Change your name to “Emailed Name”', $html);

        // Opening the link (as a link checker would, logged out) answers nothing
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $url = $request->emailUrl('approve');
        $this->get($url)->assertOk()->assertSee('Do you agree to this change?')
            ->assertSee('You pressed')->assertSee('Change your name to “Emailed Name”', false);
        $this->assertSame('pending', $request->fresh()->status);

        // A changed or cut link is refused
        $this->get(str_replace('picked=approve', 'picked=decline', $url))->assertForbidden()->assertSee('Nothing was changed.');
        $this->get(route('account-requests.email', ['accountRequest' => $request->id]))->assertForbidden();

        // Pressing the button answers
        $this->from($url)->post($url, ['answer' => 'approve'])->assertRedirect($url);
        $this->assertSame('Emailed Name', $this->ben->fresh()->name);
        $this->assertSame('email', $request->fresh()->answered_via);
        $this->get($url)->assertOk()->assertSee('Approved')->assertDontSee('You pressed');
        $this->assertGuest();
    }

    public function test_the_emailed_link_stops_working_when_the_request_ends(): void
    {
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Too Late']))->assertSessionHasNoErrors();
        $url = $this->waiting($this->ben)->emailUrl('approve');

        $this->travel(8)->days();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertForbidden()->assertSee('a request ends after 7 days without an answer');
        $this->post($url, ['answer' => 'approve'])->assertForbidden();
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
    }

    public function test_a_turned_off_admin_approves_turning_back_on_with_the_emailed_button(): void
    {
        $this->ben->update(['is_active' => false]);
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben->fresh(), ['is_active' => 1]))
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'turn the account back on')
                && str_contains($message, 'their account is turned off, so they answer with the email’s buttons'));
        $request = $this->waiting($this->ben);
        Notification::assertSentTo($this->ben, AccountChangeAsked::class);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['email' => $this->ben->email, 'password' => 'Starting123'])->assertSessionHasErrors('email');
        $url = $request->emailUrl('approve');
        $this->from($url)->post($url, ['answer' => 'approve'])->assertRedirect($url);
        $this->assertTrue($this->ben->fresh()->is_active);
        $this->post('/login', ['email' => $this->ben->email, 'password' => 'Starting123'])->assertRedirect('/admin');
    }

    // ---- what approving does ----

    public function test_approving_a_turn_off_logs_the_admin_out_and_says_when_the_department_has_none_left(): void
    {
        $solo = $this->makeAccount($this->ece, 'admin', ['name' => 'Solo Admin']);       // the only Admin of ECE
        $this->signedInAs($this->ana)->put('/admins/'.$solo->id, $this->details($solo, ['is_active' => null]))
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'turn the account off'));
        $request = $this->waiting($solo);

        $this->signedInAs($solo)->get('/admin')->assertOk()->assertSee('Turn your account off: you won’t be able to log in', false);
        $this->post('/account-requests/'.$request->id.'/approve')
            ->assertRedirect('/login')->assertSessionHas('status', fn ($message) => str_contains($message, 'Your account is turned off'));
        $this->assertGuest();
        $this->assertFalse($solo->fresh()->is_active);
        $this->assertStringContainsString($this->ece->name.' now has no Admin who can log in.', $request->fresh()->outcome);

        // Logging in again is refused, with who to ask
        $this->post('/login', ['email' => $solo->email, 'password' => 'Starting123'])->assertSessionHasErrors('email');
        $this->signedInAs($solo->fresh())->get('/admin')->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'This account is turned off. Ask another Admin to turn it back on: you approve it with the button we email you.']);
        $this->signedInAs($this->ana)->get('/departments')->assertOk()->assertSee('No Admin of this department can log in.');
    }

    public function test_delete_removes_an_admin_with_no_history_and_only_turns_off_one_with_history(): void
    {
        // No history: deleted (approved by email, logged out)
        $this->signedInAs($this->ana)->delete('/admins/'.$this->ben->id)
            ->assertRedirect('/admins/'.$this->ben->id)->assertSessionHas('status', fn ($message) => str_contains($message, 'delete the account'));
        $url = $this->waiting($this->ben)->emailUrl('approve');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post($url, ['answer' => 'approve'])->assertOk()->assertSee('Your account is deleted.');
        $this->assertNull(User::find($this->ben->id));
        Notification::assertSentTo($this->ana, AccountChangeAnswered::class);

        // History (approved a booking): turned off instead, approved in the app
        $carl = $this->makeAccount($this->cpe, 'admin', ['name' => 'Carl Admin']);
        $block = $this->makeBlock();
        $rep = $this->makeAccount($this->cpe, 'rep', ['section_id' => $block->id]);
        $booking = $this->makeBooking($rep, $this->makeRoom($this->cpe), '2026-11-10 13:00', 'Confirmed', ['reviewed_by' => $carl->id]);
        $this->signedInAs($this->ana)->get('/admins/'.$carl->id)->assertOk()->assertSee('so if they approve, the account is turned off instead');
        $this->delete('/admins/'.$carl->id)->assertSessionHasNoErrors();
        $request = $this->waiting($carl);

        $this->signedInAs($carl)->post('/account-requests/'.$request->id.'/approve')
            ->assertRedirect('/login')->assertSessionHas('status', fn ($message) => str_contains($message, 'turned off instead of deleted'));
        $kept = User::find($carl->id);
        $this->assertNotNull($kept);
        $this->assertFalse($kept->is_active);
        $this->assertSame($carl->id, Reservation::find($booking->id)->reviewed_by);
    }

    public function test_moving_by_request_from_the_admins_page_or_the_departments_page(): void
    {
        $block = $this->makeBlock();
        $rep = $this->makeAccount($this->cpe, 'rep', ['section_id' => $block->id]);
        $booking = $this->makeBooking($rep, $this->makeRoom($this->cpe), '2026-11-10 13:00', 'Confirmed', ['reviewed_by' => $this->ben->id]);
        $staff = $this->makeAccount($this->cpe, 'lab_staff');

        // From Ben's page
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id.'/department', ['department_id' => $this->ece->id])
            ->assertRedirect('/admins/'.$this->ben->id)
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'move to the '.$this->ece->name));
        $this->assertSame($this->cpe->id, $this->ben->fresh()->department_id, 'not until Ben approves');

        $request = $this->waiting($this->ben);
        $this->signedInAs($this->ben)->get('/admin')->assertOk()->assertSee('Move you to the '.$this->ece->name);
        $this->post('/account-requests/'.$request->id.'/approve')
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'You now run the '.$this->ece->name));
        $this->assertSame($this->ece->id, $this->ben->fresh()->department_id);
        $this->signedInAs($this->ben->fresh())->get('/admin')->assertOk()->assertSee($this->ece->name)->assertDontSee($this->cpe->name);

        // What he did before stays with the old department
        $this->assertSame($this->ben->id, Reservation::find($booking->id)->reviewed_by);
        $this->get('/bookings/'.$booking->id)->assertNotFound();
        $this->signedInAs($staff)->get('/bookings/'.$booking->id)->assertOk()->assertSee('Ben Cruz');

        // From a department's page: ask an Admin of another department to move here (never yourself)
        $dana = $this->makeAccount($this->cpe, 'admin', ['name' => 'Dana Admin']);
        $this->signedInAs($this->ana)->get('/departments/'.$this->ece->id)->assertOk()
            ->assertSee('Ask an Admin to move here')->assertSee('Dana Admin · now in', false)->assertDontSee('Ana Reyes · now in', false);
        $this->post('/departments/'.$this->ece->id.'/admins/move', ['account_id' => $this->ana->id])
            ->assertSessionHasErrorsIn('move', 'account_id');
        $this->post('/departments/'.$this->ece->id.'/admins/move', ['account_id' => $dana->id])
            ->assertRedirect('/departments/'.$this->ece->id)->assertSessionHas('status', fn ($message) => str_contains($message, 'Asked Dana Admin to approve'));
        $this->assertSame('move', $this->waiting($dana)->action);
        $this->assertSame($this->cpe->id, $dana->fresh()->department_id);
    }

    public function test_the_only_admin_who_can_log_in_is_not_moved_away_from_their_department(): void
    {
        $solo = $this->makeAccount($this->ece, 'admin', ['name' => 'Solo Admin']);

        $this->signedInAs($this->ana)->put('/admins/'.$solo->id.'/department', ['department_id' => $this->cpe->id])
            ->assertSessionHasErrorsIn('move', 'department_id');
        $this->post('/departments/'.$this->cpe->id.'/admins/move', ['account_id' => $solo->id])
            ->assertSessionHasErrorsIn('move', 'account_id');
        $this->assertSame(0, AccountChangeRequest::where('target_id', $solo->id)->count());

        // Not the only one anymore: asking works
        $this->makeAccount($this->ece, 'admin');
        $this->put('/admins/'.$solo->id.'/department', ['department_id' => $this->cpe->id])->assertSessionHasNoErrors();
        $request = $this->waiting($solo);

        // The other one is turned off before the answer: approving no longer moves them
        User::where('department_id', $this->ece->id)->whereKeyNot($solo->id)->update(['is_active' => false]);
        $this->signedInAs($solo)->post('/account-requests/'.$request->id.'/approve')
            ->assertSessionHas('problem', fn ($m) => str_contains($m, 'the only Admin of the '.$this->ece->name));
        $this->assertSame($this->ece->id, $solo->fresh()->department_id);
    }

    public function test_requests_are_checked_again_when_approved(): void
    {
        $email = 'taken.later.'.uniqid().'@gmail.com';
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['email' => $email]))->assertSessionHasNoErrors();
        $request = $this->waiting($this->ben);
        $this->makeAccount($this->cpe, 'lab_staff', ['email' => $email]);       // someone takes the email meanwhile

        $this->signedInAs($this->ben)->post('/account-requests/'.$request->id.'/approve')
            ->assertSessionHas('problem', 'This change can’t be made anymore: Another account already uses that email. Nothing was changed.');
        $this->assertNotSame($email, $this->ben->fresh()->email);
        $this->assertSame('cancelled', $request->fresh()->status);

        // The Admin who asked was turned off meanwhile: the request closes without a change
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Never Mind']))->assertSessionHasNoErrors();
        $request = $this->waiting($this->ben);
        $this->ana->update(['is_active' => false]);
        $this->signedInAs($this->ben)->post('/account-requests/'.$request->id.'/approve')
            ->assertSessionHas('problem', fn ($message) => str_contains($message, 'closed without a change'));
        $this->assertSame('Ben Cruz', $this->ben->fresh()->name);
    }

    // ---- who can be asked ----

    public function test_only_other_admin_accounts_can_be_asked_about(): void
    {
        $block = $this->makeBlock();
        $rep = $this->makeAccount($this->cpe, 'rep', ['section_id' => $block->id]);
        $staff = $this->makeAccount($this->cpe, 'lab_staff');

        $this->signedInAs($this->ana);
        foreach ([$rep, $staff] as $account) {
            $this->get('/admins/'.$account->id)->assertNotFound();
            $this->put('/admins/'.$account->id, ['name' => 'Changed', 'email' => $account->email])->assertNotFound();
            $this->put('/admins/'.$account->id.'/department', ['department_id' => $this->ece->id])->assertNotFound();
            $this->delete('/admins/'.$account->id)->assertNotFound();
            $this->post('/departments/'.$this->ece->id.'/admins/move', ['account_id' => $account->id])
                ->assertSessionHasErrorsIn('move', ['account_id' => 'Pick an Admin from the list.']);
        }
        // Your own account is My account
        $this->get('/admins/'.$this->ana->id)->assertRedirect('/account');
        $this->put('/admins/'.$this->ana->id, $this->details($this->ana, ['name' => 'Self Edit']))->assertNotFound();
        $this->delete('/admins/'.$this->ana->id)->assertNotFound();
        $this->assertSame(0, AccountChangeRequest::count());
        Notification::assertNothingSent();
    }

    public function test_emails_about_requests_only_go_to_connected_emails(): void
    {
        $this->ben->forceFill(['email_verified_at' => null])->save();
        $this->signedInAs($this->ana)->put('/admins/'.$this->ben->id, $this->details($this->ben, ['name' => 'Unconnected']))
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'Their email isn’t connected, so they see it on their home page when they log in.'));
        Notification::assertNotSentTo($this->ben, AccountChangeAsked::class);

        // Turned off and not connected: they could never answer, so it isn't asked
        $this->ben->update(['is_active' => false]);
        $this->from('/admins/'.$this->ben->id)->delete('/admins/'.$this->ben->id)
            ->assertSessionHasErrorsIn('delete', ['request' => 'Ben Cruz’s account is turned off and its email isn’t connected, so they would have no way to answer a request.']);
        $this->assertSame(0, AccountChangeRequest::where('action', 'delete')->count());
    }
}
