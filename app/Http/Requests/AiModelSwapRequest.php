<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\ValidationException;
use App\Http\Request;
use App\Support\Config;

final readonly class AiModelSwapRequest
{
    public function __construct(
        public string $modelId,
    ) {
    }

    public static function fromRequest(Request $request, RequestValidator $validator, Config $config): self
    {
        $data = $validator->decodeJsonObject($request, ['model_id']);
        $modelId = $validator->requireString($data, 'model_id', 64);
        $models = $config->array('ai_gateway.models');

        if (!array_key_exists($modelId, $models)) {
            throw new ValidationException(['model_id' => ['Model is not on the approved EU AI Gateway allowlist.']]);
        }

        return new self($modelId);
    }
}
