<?php

namespace App\Services;

use App\Models\TrnUserLanguageModel;
use App\Support\ApiLocale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Remembers the language each user last asked the API for, so jobs with no request (the daily reminder) can write in it.
 * Never throws: saving the language must not break the request that triggered it.
 */
class UserLanguageService
{
    // A user's language is written at most once per this many seconds unless it changes.
    public const CACHE_SECONDS = 21600;

    public function __construct(private ApiLocale $locale)
    {
    }

    public static function cache_key(string $nik): string
    {
        return 'ess.user_language.'.$nik;
    }

    public function remember(string $nik, Request $request): void
    {
        try {
            $locale = $this->explicit_locale($request);
            if ($nik === '' || $locale === null) return;

            if (Cache::get(self::cache_key($nik)) === $locale) return;

            $this->store($nik, $locale);
            Cache::put(self::cache_key($nik), $locale, self::CACHE_SECONDS);
        } catch (Throwable $e) {
            Log::warning('user language not saved: '.$e->getMessage());
        }
    }

    /**
     * The language the client really asked for, or null when the header is absent, malformed or names only unsupported
     * languages. ApiLocale::resolve() answers with the fallback in those cases, which must not overwrite a saved choice.
     */
    public function explicit_locale(Request $request): ?string
    {
        $header = trim((string) $request->header('Accept-Language', ''));
        if ($header === '') return null;

        $locale = $this->locale->resolve($request);
        $named = preg_match('/(?:^|,)\s*'.preg_quote($locale, '/').'(?:-[a-z0-9-]+)?\s*(?:;|,|$)/i', $header) === 1;

        return $named ? $locale : null;
    }

    protected function store(string $nik, string $locale): void
    {
        (new TrnUserLanguageModel())->newQuery()->updateOrInsert(['nik' => $nik], ['locale' => $locale, 'updated_at' => Carbon::now()]);
    }
}
