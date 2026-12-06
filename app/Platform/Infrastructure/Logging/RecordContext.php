<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Logging;

use App\Platform\Http\Correlate;
use App\Platform\Tenancy\CurrentTenant;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Log\Context\Repository as Context;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Completes every log record (NFR-OPS-013, NFR-SEC-042, ADR-0040 items 2 to 4): the correlation
 * identifier, the tenant's key and the signed-in account's identifier, never a name or address; a
 * database exception loses its statement and its bindings, which can hold personal data.
 */
final readonly class RecordContext implements ProcessorInterface
{
    public function __construct(private Context $context, private CurrentTenant $tenants, private Auth $auth) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $extra = $record->extra;
        $extra[Correlate::KEY] = Correlate::of($this->context);
        $extra['tenant'] = $this->tenants->find()?->key;
        $guard = $this->auth->guard();
        $extra['account'] = $guard->hasUser() ? $guard->id() : null;

        $context = $record->context;
        $message = $record->message;
        foreach ($context as $key => $value) {
            if ($value instanceof Throwable && ($cleaned = self::withoutQuery($value)) !== $value) {
                $context[$key] = $cleaned;
                // The handler writes the exception's message as the record's message too.
                $message = $cleaned->getMessage();
            }
        }

        return $record->with(message: $message, context: $context, extra: $extra);
    }

    /** A database failure as its class, SQLSTATE and place, without the statement or the values. */
    public static function withoutQuery(Throwable $exception): Throwable
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException) {
                $state = is_array($cause->errorInfo) && is_string($cause->errorInfo[0] ?? null) ? $cause->errorInfo[0] : (string) $cause->getCode();

                return new RuntimeException(sprintf('%s: SQLSTATE[%s] at %s:%d (statement and values removed)', $exception::class, $state, $exception->getFile(), $exception->getLine()));
            }
        }

        return $exception;
    }
}
