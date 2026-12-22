<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\ValidationException;
use App\Http\Request;

final readonly class HeartbeatRecoverRequest
{
    public const string ALLOWED_SLUG = 'master-papers-sheet';

    public function __construct(
        public string $serviceSlug,
    ) {
    }

    public static function fromRequest(Request $request, RequestValidator $validator): self
    {
        $data = $validator->decodeJsonObject($request, ['service_slug']);
        $slug = $validator->requireString($data, 'service_slug', 64);

        if ($slug !== self::ALLOWED_SLUG) {
            throw new ValidationException(['service_slug' => ['Only "master-papers-sheet" supports heartbeat recovery simulation.']]);
        }

        return new self($slug);
    }
}
