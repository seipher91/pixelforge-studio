<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property string|null $pixelforge_generation_id
 * @property array<string, mixed> $payload
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['event_id', 'type', 'pixelforge_generation_id', 'payload', 'processed_at'])]
class WebhookEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }

    /**
     * The generation object as it was when the event happened, or null for
     * events about anything else (e.g. a dashboard test "ping").
     *
     * @return array<string, mixed>|null
     */
    public function generationPayload(): ?array
    {
        $object = $this->payload['data']['object'] ?? null;

        return is_array($object) && ($object['object'] ?? null) === 'generation' ? $object : null;
    }
}
