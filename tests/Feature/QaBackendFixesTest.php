<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\User;
use App\Support\EmailSetup;
use Tests\TestCase;

/**
 * QA round: pages of a logged-in person are never cached, a form sent after the session ended says why and returns
 * to its page after logging in, /test-db is local only, and success messages follow the mailer.
 * Needs no database: no account is saved.
 */
class QaBackendFixesTest extends TestCase
{
    private function account(): User
    {
        $user = new User(['name' => 'Bea Prieto', 'email' => 'bea@gmail.com', 'role' => 'rep', 'is_active' => true]);
        $user->id = 501;
        $user->setRelation('section', new Section(['name' => 'BSCPE 4-5', 'program' => 'BSCPE']));

        return $user;
    }

    public function test_responses_to_a_logged_in_person_are_not_stored_by_the_browser(): void
    {
        $this->actingAs($this->account())->get('/login')->assertRedirect('/rep')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_responses_to_a_guest_are_left_alone(): void
    {
        $guest = $this->get('/login')->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $guest->headers->get('Cache-Control'));
    }

    public function test_a_form_sent_after_the_session_ended_says_why_and_comes_back_to_its_page(): void
    {
        $this->withHeader('Referer', 'http://localhost/account')->put('/account', ['name' => 'Bea'])
            ->assertRedirect('/login')
            ->assertSessionHas('login_required', 'You were logged out, so that wasn’t saved. Log in and try again.')
            ->assertSessionHas('url.intended', 'http://localhost/account');

        $this->get('/login')->assertOk()->assertSee('You were logged out, so that wasn’t saved. Log in and try again.');
    }

    public function test_a_page_opened_after_the_session_ended_keeps_its_address_and_a_foreign_referer_is_ignored(): void
    {
        $this->get('/account')->assertRedirect('/login')
            ->assertSessionHas('login_required', 'Log in to continue.')
            ->assertSessionHas('url.intended', 'http://localhost/account');

        $this->flushSession();
        $this->withHeader('Referer', 'https://evil.example/account')->put('/account', ['name' => 'Bea'])
            ->assertRedirect('/login')->assertSessionMissing('url.intended');
    }

    public function test_test_db_answers_only_when_the_app_runs_locally(): void
    {
        $this->get('/test-db')->assertNotFound();

        $this->app->instance('env', 'local');
        $this->assertNotSame(404, $this->get('/test-db')->getStatusCode());
    }

    public function test_the_email_note_follows_the_mailer(): void
    {
        config(['mail.default' => 'log']);
        $this->assertStringContainsString('Email isn’t being delivered on this site', EmailSetup::sentNote('a@gmail.com', 'it'));
        $this->assertStringNotContainsString('We emailed', EmailSetup::sentNote('a@gmail.com', 'it'));

        config(['mail.default' => 'smtp']);
        $this->assertStringContainsString('We emailed a@gmail.com a link to connect it.', EmailSetup::sentNote('a@gmail.com', 'it'));
    }
}
