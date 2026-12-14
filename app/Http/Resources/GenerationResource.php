<?php

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Picodollar amounts are sent as strings: they can exceed what a JavaScript
 * number holds exactly, and the frontend formats them with BigInt.
 *
 * @mixin Generation
 */
class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'is_final' => $this->status->isFinal(),
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images,
            'estimate_min_charge_pico' => (string) $this->estimate_min_charge_pico,
            'estimate_max_charge_pico' => (string) $this->estimate_max_charge_pico,
            'charged_pico' => $this->charged_pico === null ? null : (string) $this->charged_pico,
            'submit_attempts' => $this->submit_attempts,
            'last_submit_error' => $this->last_submit_error,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'image_url' => $this->isImageExpired() ? null : $this->image_url,
            'image_expired' => $this->isImageExpired(),
            'image_url_expires_at' => $this->image_url_expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
