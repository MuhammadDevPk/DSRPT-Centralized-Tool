<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Request;
use App\Support\Config;

final readonly class ResetSimulationRequest
{
    public static function fromRequest(Request $request, RequestValidator $validator, Config $config): self
    {
        $maxBytes = max(256, $config->int('security.request.max_reset_bytes', 4096));
        $validator->decodeJsonObject($request, [], $maxBytes);

        return new self();
    }
}
