<?php

namespace App\Http\Requests;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    public const int MAX_PROMPT_LENGTH = 4000;

    public const int MAX_REFERENCE_IMAGES = 4;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mirrors Pixelforge's own limits, so a bad request never leaves the app.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:'.self::MAX_PROMPT_LENGTH],
            'size' => ['required', Rule::enum(ImageSize::class)],
            'quality' => ['required', Rule::enum(ImageQuality::class)],
            'reference_images' => ['nullable', 'array', 'max:'.self::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['required', 'string', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reference_images.*' => __('reference image URL'),
        ];
    }

    public function prompt(): string
    {
        return $this->validated('prompt');
    }

    public function size(): ImageSize
    {
        return ImageSize::from($this->validated('size'));
    }

    public function quality(): ImageQuality
    {
        return ImageQuality::from($this->validated('quality'));
    }

    /**
     * @return list<string>
     */
    public function referenceImages(): array
    {
        return array_values($this->validated('reference_images', []));
    }

    /**
     * Blank URL rows in the form are not reference images.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'prompt' => trim((string) $this->input('prompt')),
            'reference_images' => array_values(array_filter(
                (array) $this->input('reference_images', []),
                fn (mixed $url): bool => is_string($url) && trim($url) !== '',
            )),
        ]);
    }
}
