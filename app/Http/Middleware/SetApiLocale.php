<?php

// Keep in sync with api-employee-self-service/app/Http/Middleware/SetApiLocale.php

namespace App\Http\Middleware;

use App\Support\ApiLocale;
use Closure;
use Illuminate\Http\Request;

class SetApiLocale
{
    public function __construct(private ApiLocale $locale)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        return $this->locale->run($request, $next);
    }
}
