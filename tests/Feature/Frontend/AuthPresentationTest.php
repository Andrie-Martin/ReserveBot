<?php

namespace Tests\Feature\Frontend;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2).'/Support/auth-runtime.php';

final class AuthPresentationTest extends TestCase
{
    protected function tearDown(): void
    {
        \foundationsRelease();
        parent::tearDown();
    }

    public function test_actual_auth_views_preserve_presentation_contracts(): void
    {
        foundationsApplication();
        $this->assertGreaterThan(0, authContracts());
    }

    public function test_login_shows_a_real_screenshot_instead_of_decorative_art(): void
    {
        $root = dirname(__DIR__, 3);
        $css = file_get_contents($root.'/public/css/auth.css');
        $aside = file_get_contents($root.'/resources/views/auth/_aside.blade.php');
        $this->assertMatchesRegularExpression('/<img class="rb-auth-login__preview"[^>]*width="1280" height="800" loading="lazy"[^>]*alt="[^"]+"/s', $aside);
        $this->assertFileExists($root.'/public/images/free-rooms-preview.png');
        $this->assertStringNotContainsString('PURPOSE', strtoupper($aside).'');
        $this->assertStringNotContainsString("content: 'CEA'", $css);
        $this->assertStringNotContainsString('radial-gradient', $css);
    }
}
