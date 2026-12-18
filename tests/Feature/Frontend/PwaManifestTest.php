<?php

namespace Tests\Feature\Frontend;

use PHPUnit\Framework\TestCase;

final class PwaManifestTest extends TestCase
{
    public function test_manifest_is_installable_and_every_icon_and_precached_file_exists(): void
    {
        $public = dirname(__DIR__, 3).'/public';
        $manifest = json_decode(file_get_contents($public.'/manifest.webmanifest'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $icons = array_column($manifest['icons'], null, 'purpose');
        $this->assertArrayHasKey('maskable', $icons);
        $this->assertContains('512x512', array_column($manifest['icons'], 'sizes'));
        $this->assertContains('192x192', array_column($manifest['icons'], 'sizes'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists($public.$icon['src']);
            if ($icon['sizes'] !== 'any') {
                [$w, $h] = getimagesize($public.$icon['src']);
                $this->assertSame($icon['sizes'], $w.'x'.$h, $icon['src']);
            }
        }

        // The worker's precache list must not point at files that are missing (cache.add of a 404 is silently skipped).
        preg_match('/PRECACHE = \[(.*?)\];/s', file_get_contents($public.'/sw.js'), $list);
        preg_match_all("/'([^']+)'/", $list[1], $paths);
        $this->assertNotEmpty($paths[1]);
        foreach ($paths[1] as $path) {
            $this->assertFileExists($public.$path);
        }
    }
}
