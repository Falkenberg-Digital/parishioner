<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the interface language of the request. The pseudo-locale is accepted only outside
 * production, so the length checks can run against a real system.
 */
final class SetLocale
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $available = array_values(array_filter(config()->array('locales.shipped'), is_string(...)));
        if (! app()->isProduction()) {
            $available[] = config()->string('locales.pseudo');
        }

        $locale = (new LocaleNegotiator($available, config()->string('app.fallback_locale')))
            ->negotiate($request->header('Accept-Language'));
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', str_replace('_', '-', $locale));
        $response->setVary('Accept-Language', false);

        return $response;
    }
}
