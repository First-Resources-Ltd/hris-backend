<?php

// Keep in sync with api-employee-self-service/app/Support/ApiLocale.php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Translation\Translator;
use Symfony\Component\HttpFoundation\AcceptHeader;

class ApiLocale
{
    public function __construct(private Repository $config, private Translator $translator)
    {
    }

    public function resolve(Request $request): string
    {
        $fallback = $this->config->get('api_localization.fallback_locale', 'id');
        $header = $request->header('Accept-Language', '');

        // Validate before Symfony's permissive parser casts malformed q values to floats.
        foreach (explode(',', $header) as $part) {
            if (! preg_match('/\A(?:[a-z]{1,8}(?:-[a-z0-9]{1,8})*|\*)(?:[ \t]*;[ \t]*q=(?:0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?))?\z/i', trim($part))) {
                return $fallback;
            }
        }

        foreach (AcceptHeader::fromString($header)->all() as $item) {
            if ($item->getQuality() <= 0) {
                continue;
            }

            $locale = strtolower(explode('-', $item->getValue(), 2)[0]);
            if (in_array($locale, $this->config->get('api_localization.supported_locales', ['id', 'en']), true)) {
                return $locale;
            }
        }

        return $fallback;
    }

    public function run(Request $request, Closure $next): mixed
    {
        if (! $this->config->get('api_localization.enabled', false) || ! $request->is('api', 'api/*')) {
            return $next($request);
        }

        $appLocale = $this->config->get('app.locale');
        $appFallback = $this->config->get('app.fallback_locale');
        $locale = $this->translator->getLocale();
        $fallback = $this->translator->getFallback();

        try {
            $selected = $this->resolve($request);
            $selectedFallback = $this->config->get('api_localization.fallback_locale', 'id');

            // LocaleUpdated also changes Carbon's date language. Scope message translation only.
            $this->config->set(['app.locale' => $selected, 'app.fallback_locale' => $selectedFallback]);
            $this->translator->setLocale($selected);
            $this->translator->setFallback($selectedFallback);

            return $next($request);
        } finally {
            $this->config->set(['app.locale' => $appLocale, 'app.fallback_locale' => $appFallback]);
            $this->translator->setLocale($locale);
            $this->translator->setFallback($fallback);
        }
    }
}
