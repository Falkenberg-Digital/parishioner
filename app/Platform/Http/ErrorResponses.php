<?php

declare(strict_types=1);

namespace App\Platform\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Log\Context\Repository as Context;
use Symfony\Component\HttpFoundation\Response;

/** A JSON error carries the correlation identifier of its request (NFR-SEC-025, ADR-0040 item 5). */
final class ErrorResponses
{
    public static function withCorrelation(Response $response): Response
    {
        if (! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
            return $response;
        }
        $data = $response->getData(true);

        return $response->setData([...(is_array($data) ? $data : ['message' => $data]), Correlate::KEY => Correlate::of(app(Context::class))]);
    }
}
