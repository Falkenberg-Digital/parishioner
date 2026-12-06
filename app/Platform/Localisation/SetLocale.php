<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the interface language of the request (ADR-0038 item 3): the account's own language among
 * the tenant's enabled ones, else the best match of Accept-Language among them, else English. The
 * pseudo-locale is accepted only outside production, so the length checks can run against a real
 * system.
 */
final readonly class SetLocale
{
    public function __construct(private Regional $regional, private AccountLanguages $languages) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $available = $this->regional->current()->enabled;
        if (! app()->isProduction()) {
            $available[] = config()->string('locales.pseudo');
        }
        $account = $request->user()?->getAuthIdentifier();

        $locale = (new LocaleNegotiator($available, config()->string('app.fallback_locale')))
            ->choose(is_int($account) ? $this->languages->languageOf($account) : null, $request->header('Accept-Language'));
        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', str_replace('_', '-', $locale));
        $response->setVary('Accept-Language', false);

        return $response;
    }
}
