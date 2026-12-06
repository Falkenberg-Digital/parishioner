<?php

declare(strict_types=1);

namespace App\Platform\Http;

use App\Platform\Audit\AuditTrail;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request that carries a credential where it does not belong (ADR-0042 item 2): a password,
 * a code or a token in the query string, or the session's own name in the query string or the form
 * body, which would let an address or a form choose the session. The refusal is audited with the
 * names of the fields, never their values.
 */
final readonly class RefuseCredentialsInAddress
{
    /** Fields that hold something secret and are only ever sent in a form body. */
    public const array BODY_ONLY = [
        'password',
        'current_password',
        'password_confirmation',
        'code',
        'recovery_code',
        'token',
        'access_token',
        '_token',
    ];

    public function __construct(private AuditTrail $audit) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $fields = self::offending(array_keys($request->query->all()), array_keys($request->request->all()), config()->string('session.cookie'));
        if ($fields === []) {
            return $next($request);
        }
        $this->audit->record('request.refused', 'request', null, null, ['reason' => 'credentials_in_address', 'method' => $request->getMethod(), 'fields' => $fields]);

        abort(400);
    }

    /**
     * The offending field names, sorted: secret fields in the query string, and the session's name
     * anywhere.
     *
     * @param  list<int|string>  $query
     * @param  list<int|string>  $body
     * @return list<string>
     */
    public static function offending(array $query, array $body, string $session): array
    {
        $names = [];
        foreach ($query as $name) {
            $name = strtolower((string) $name);
            if (in_array($name, self::BODY_ONLY, true) || $name === strtolower($session)) {
                $names[] = $name;
            }
        }
        foreach ($body as $name) {
            if (strtolower((string) $name) === strtolower($session)) {
                $names[] = strtolower((string) $name);
            }
        }
        $names = array_unique($names);
        sort($names);

        return $names;
    }
}
