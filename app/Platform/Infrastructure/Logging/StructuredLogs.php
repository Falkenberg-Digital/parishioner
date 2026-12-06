<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Logging;

use DateTimeZone;
use Illuminate\Log\Logger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Logger as Monolog;

/**
 * Tap of the log channels (ADR-0040 item 3): JSON lines with the time in UTC, completed by
 * `RecordContext`.
 */
final readonly class StructuredLogs
{
    public function __construct(private RecordContext $context) {}

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if (! $monolog instanceof Monolog) {
            return;
        }
        $monolog->setTimezone(new DateTimeZone('UTC'));
        $monolog->pushProcessor($this->context);
        foreach ($monolog->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface) {
                $handler->setFormatter(new JsonFormatter(includeStacktraces: true));
            }
        }
    }
}
