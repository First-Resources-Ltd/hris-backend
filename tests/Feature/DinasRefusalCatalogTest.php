<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class DinasRefusalCatalogTest extends TestCase
{
    public function test_every_refusal_code_in_the_app_has_an_english_and_an_indonesian_message(): void
    {
        $codes = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all("/DinasRefusal::key\\('([a-z0-9_]+)'/", file_get_contents($file->getPathname()), $found);
            foreach ($found[1] as $code) {
                $codes[$code] = true;
            }
        }
        $this->assertNotEmpty($codes);

        foreach (['en', 'id'] as $lang) {
            $catalog = require base_path("lang/$lang/domain.php");
            foreach (array_keys($codes) as $code) {
                $this->assertArrayHasKey("dinas_$code", $catalog, "lang/$lang/domain.php lacks dinas_$code");
                $this->assertNotSame('', trim((string) $catalog["dinas_$code"]));
            }
        }
    }

    public function test_both_languages_keep_the_same_placeholders(): void
    {
        $en = require base_path('lang/en/domain.php');
        $id = require base_path('lang/id/domain.php');
        foreach ($en as $key => $text) {
            if (! str_starts_with($key, 'dinas_') || ! isset($id[$key])) {
                continue;
            }
            preg_match_all('/:[a-z_0-9]+/i', $text, $english);
            preg_match_all('/:[a-z_0-9]+/i', $id[$key], $indonesian);
            $this->assertEqualsCanonicalizing($english[0], $indonesian[0], "placeholders differ for $key");
        }
    }
}
