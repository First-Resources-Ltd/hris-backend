<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiLocaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        // Symfony's synthetic requests otherwise inject en-us,en;q=0.5 even when no header is supplied.
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => null]);
        config(['api_localization.enabled' => true]);

        $this->app['translator']->addLines(['locale_probe.message' => 'English fixture'], 'en');
        $this->app['translator']->addLines(['locale_probe.message' => 'Indonesian fixture', 'locale_probe.id_only' => 'Indonesian fallback fixture'], 'id');

        Route::match(['GET', 'POST'], '/api/_locale_probe', fn () => response()->json($this->snapshot()));
        Route::get('/_locale_web', fn () => response()->json($this->snapshot()));
        Route::get('/apiary', fn () => response()->json($this->snapshot()));
        Route::options('/api/_locale_cors', fn () => response()->noContent())->middleware('corsAuth');
    }

    #[DataProvider('languageHeaders')]
    public function test_selects_message_language_from_the_header(?string $header, string $locale): void
    {
        $this->getJson('/api/_locale_probe', $header === null ? [] : ['Accept-Language' => $header])->assertOk()->assertJson([
            'locale' => $locale,
            'message' => $locale === 'en' ? 'English fixture' : 'Indonesian fixture',
            'missing_english_message' => 'Indonesian fallback fixture',
        ]);
    }

    public static function languageHeaders(): array
    {
        return [
            'missing' => [null, 'id'],
            'indonesian' => ['id', 'id'],
            'english' => ['en', 'en'],
            'english US' => ['en-US', 'en'],
            'unsupported' => ['fr-FR', 'id'],
            'weighted english' => ['id;q=0.2, en;q=0.9', 'en'],
            'zero quality english' => ['en;q=0, id;q=0.5', 'id'],
            'wildcard only' => ['*', 'id'],
            'malformed language' => ['en_US', 'id'],
            'malformed quality' => ['en;q=invalid', 'id'],
        ];
    }

    public function test_ignores_language_fields_in_the_query_and_body(): void
    {
        $this->postJson('/api/_locale_probe?locale=en&language=en', ['locale' => 'en', 'language' => 'en'])
            ->assertOk()->assertJsonPath('message', 'Indonesian fixture');
    }

    public function test_restores_the_original_context_and_does_not_leak_to_the_next_request(): void
    {
        $before = $this->snapshot();

        $this->getJson('/api/_locale_probe', ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('message', 'English fixture');
        $this->assertSame($before, $this->snapshot());

        $this->getJson('/_locale_web', ['Accept-Language' => 'en'])->assertOk()->assertExactJson($before);
        $this->getJson('/apiary', ['Accept-Language' => 'en'])->assertOk()->assertExactJson($before);
    }

    public function test_preserves_carbon_language_and_timezone_during_an_english_request(): void
    {
        $before = $this->snapshot();

        $this->getJson('/api/_locale_probe', ['Accept-Language' => 'en'])->assertOk()->assertJson([
            'carbon_locale' => $before['carbon_locale'],
            'timezone' => $before['timezone'],
            'day_name' => $before['day_name'],
        ]);
    }

    public function test_disabled_selection_keeps_the_existing_api_context(): void
    {
        config(['api_localization.enabled' => false]);
        $before = $this->snapshot();

        $this->getJson('/api/_locale_probe', ['Accept-Language' => 'en'])->assertOk()->assertExactJson($before);
    }

    public function test_cors_preflight_allows_the_language_header(): void
    {
        $response = $this->options('/api/_locale_cors');

        $response->assertOk();
        $allowed = array_map('trim', explode(',', strtolower($response->headers->get('Access-Control-Allow-Headers'))));
        $this->assertContains('accept-language', $allowed);
    }

    private function snapshot(): array
    {
        return [
            'locale' => $this->app['translator']->getLocale(),
            'app_locale' => $this->app->getLocale(),
            'fallback' => $this->app['translator']->getFallback(),
            'app_fallback' => config('app.fallback_locale'),
            'message' => __('locale_probe.message'),
            'missing_english_message' => __('locale_probe.id_only'),
            'carbon_locale' => Carbon::getLocale(),
            'timezone' => date_default_timezone_get(),
            'day_name' => Carbon::parse('2026-11-03')->isoFormat('dddd'),
        ];
    }
}
