<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\HeartbeatScenario;
use App\Exceptions\ValidationException;
use App\Http\Request;

final readonly class HeartbeatFailRequest
{
    public function __construct(
        public HeartbeatScenario $scenario,
    ) {
    }

    public static function fromRequest(Request $request, RequestValidator $validator): self
    {
        $data = $validator->decodeJsonObject($request, ['scenario']);
        $raw = $validator->requireString($data, 'scenario', 40);
        $scenario = HeartbeatScenario::tryFrom($raw);

        if ($scenario === null) {
            throw new ValidationException(['scenario' => ['Unsupported heartbeat failure scenario.']]);
        }

        return new self($scenario);
    }
}
