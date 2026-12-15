<?php

namespace App\DTOs;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

final readonly class UpdateAssessmentDto
{
    /**
     * @param  array{title?: string, authorized_from?: ?string, authorized_until?: ?string}  $attributes
     */
    public function __construct(public array $attributes) {}

    public static function from(FormRequest $request): self
    {
        $attributes = Arr::only($request->validated(), ['title', 'authorized_from', 'authorized_until']);

        foreach (['authorized_from', 'authorized_until'] as $key) {
            if (array_key_exists($key, $attributes)) {
                $attributes[$key] = CreateAssessmentDto::toUtc($attributes[$key]);
            }
        }

        return new self($attributes);
    }
}
