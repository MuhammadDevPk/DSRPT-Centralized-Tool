<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\DataTier;
use InvalidArgumentException;

final readonly class DataTierDto
{
    public function __construct(
        public DataTier $tier,
        public string $examples,
        public bool $permittedInOpsStorage,
        public string $legalBasis,
    ) {
        if ($permittedInOpsStorage !== $tier->permittedInOpsStorage()) {
            throw new InvalidArgumentException(sprintf(
                'DataTierDto storage permission for "%s" must match DataTier policy.',
                $tier->value,
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tier' => $this->tier->value,
            'label' => $this->tier->label(),
            'examples' => $this->examples,
            'permitted_in_ops_storage' => $this->permittedInOpsStorage,
            'legal_basis' => $this->legalBasis,
        ];
    }
}
