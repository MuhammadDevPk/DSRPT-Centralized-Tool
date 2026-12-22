<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\ValidationException;
use App\Http\Request;
use App\Support\Config;

final readonly class AiFailoverRequest
{
    public function __construct(
        public string $toolId,
    ) {
    }

    public static function fromRequest(Request $request, RequestValidator $validator, Config $config): self
    {
        $data = $validator->decodeJsonObject($request, ['tool_id']);
        $toolId = $validator->requireString($data, 'tool_id', 64);
        $tools = $config->array('ai_gateway.connected_tools');

        if (!array_key_exists($toolId, $tools)) {
            throw new ValidationException(['tool_id' => ['Tool is not registered on the EU AI Gateway allowlist.']]);
        }

        return new self($toolId);
    }
}
