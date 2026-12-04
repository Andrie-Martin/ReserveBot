<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * QA ERR-03 / ERR-05. A form left open after logging out in another tab answers "Page expired" (419), not a
 * bounce to the log in page; a request bigger than the server takes answers "File too big" (413).
 * Needs no database: the account is not saved.
 */
class StaleFormAndBigUploadTest extends TestCase
{
    /** Laravel skips CSRF in the test runner; this turns the skip off, as the real site does */
    private function checkCsrf(): void
    {
        $this->app->instance('env', 'csrf-verification');
        config(['app.debug' => false]);
    }

    public function test_a_stale_form_from_a_logged_out_tab_gets_page_expired(): void
    {
        $this->checkCsrf();

        $this->put('/account', ['_token' => 'old-token'])->assertStatus(419)->assertSee('Page expired');
        $this->post('/account/photo', ['_token' => 'old-token'])->assertStatus(419);
    }

    public function test_logged_out_pages_still_send_you_to_log_in_and_a_valid_token_still_works(): void
    {
        $this->checkCsrf();

        $this->get('/account')->assertRedirect('/login');

        $user = new User(['name' => 'Bea Prieto', 'email' => 'bea@gmail.com', 'role' => 'rep', 'is_active' => true]);
        $user->id = 501;
        $this->actingAs($user)->withSession(['_token' => 'good-token'])
            ->post('/logout', ['_token' => 'good-token'])->assertRedirect('/login');
    }

    public function test_a_request_over_the_server_limit_answers_file_too_big(): void
    {
        config(['app.debug' => false]);

        // The same signal a browser sends: a Content-Length above post_max_size (the body is dropped by PHP)
        $this->call('POST', '/account/photo', [], [], [], ['CONTENT_LENGTH' => 4 * 1024 ** 3])
            ->assertStatus(413)->assertSee('File too big')->assertSee('under 5 MB');
    }
}
