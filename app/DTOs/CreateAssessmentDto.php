<?php

namespace App\DTOs;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final readonly class CreateAssessmentDto
{
    public function __construct(
        public string $title,
        public string $apiSpecificationVersionId,
        public ?string $authorizedFrom,
        public ?string $authorizedUntil,
    ) {}

    public static function from(FormRequest $request): self
    {
        return new self(
            title: $request->validated('title'),
            apiSpecificationVersionId: $request->validated('api_specification_version_id'),
            authorizedFrom: self::toUtc($request->validated('authorized_from')),
            authorizedUntil: self::toUtc($request->validated('authorized_until')),
        );
    }

    /**
     * The same instant in UTC, the storage and contract zone (API_CONTRACT);
     * input without an offset is already read as UTC.
     */
    public static function toUtc(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s');
    }
}
