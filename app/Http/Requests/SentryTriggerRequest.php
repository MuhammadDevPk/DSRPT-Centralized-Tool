<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SentryScenario;
use App\Exceptions\ValidationException;
use App\Http\Request;

final readonly class SentryTriggerRequest
{
    public function __construct(
        public SentryScenario $scenario,
    ) {
    }

    public static function fromRequest(Request $request, RequestValidator $validator): self
    {
        $data = $validator->decodeJsonObject($request, ['scenario']);
        $raw = $validator->requireString($data, 'scenario', 64);
        $scenario = SentryScenario::tryFrom($raw);

        if ($scenario === null) {
            throw new ValidationException(['scenario' => ['Unsupported Sentry simulation scenario.']]);
        }

        return new self($scenario);
    }
}
