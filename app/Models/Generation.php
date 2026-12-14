<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Carbon\CarbonInterface;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property int $estimate_min_charge_pico
 * @property int $estimate_max_charge_pico
 * @property array<string, string>|null $rates
 * @property array<string, int>|null $usage
 * @property int|null $provider_cost_pico
 * @property int|null $charged_pico
 * @property int $submit_attempts
 * @property string|null $last_submit_error
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $image_url
 * @property Carbon|null $image_url_expires_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
#[Fillable([
    'user_id', 'pixelforge_id', 'status', 'prompt', 'size', 'quality', 'reference_images',
    'estimate_min_charge_pico', 'estimate_max_charge_pico', 'rates', 'usage',
    'provider_cost_pico', 'charged_pico', 'submit_attempts', 'last_submit_error',
    'error_code', 'error_message', 'image_url', 'image_url_expires_at',
    'submitted_at', 'started_at', 'completed_at',
])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'usage' => 'array',
            'estimate_min_charge_pico' => 'integer',
            'estimate_max_charge_pico' => 'integer',
            'provider_cost_pico' => 'integer',
            'charged_pico' => 'integer',
            'submit_attempts' => 'integer',
            'image_url_expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CreditTransaction, $this>
     */
    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function isImageExpired(): bool
    {
        return $this->image_url_expires_at !== null && $this->image_url_expires_at->isPast();
    }

    /**
     * Generations Pixelforge is still working on that haven't heard from it recently.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function staleInFlight(Builder $query, int $seconds): void
    {
        $query->whereIn('status', GenerationStatus::inFlightAtPixelforge())
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<=', now()->subSeconds($seconds));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function completedBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('status', GenerationStatus::Succeeded)
            ->whereBetween('completed_at', [$from, $to]);
    }
}
