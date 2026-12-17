<?php

namespace SameOldNick\OpenObserve\Tests\Fixtures;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Throwable;

class RetriesClientErrors
{
    public function __invoke(Throwable $exception, PendingRequest $request, ?string $method): bool
    {
        return $exception instanceof RequestException && $method === 'POST';
    }
}
