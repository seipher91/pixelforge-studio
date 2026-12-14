<?php

namespace App\Enums;

enum GenerationStatus: string
{
    // Local states: the generation hasn't been accepted by Pixelforge (yet).
    case PendingSubmit = 'pending_submit';
    case SubmitFailed = 'submit_failed';

    // Pixelforge states.
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Position in the lifecycle. A generation only ever moves to a higher rank,
     * so a late or duplicated event can never move it backwards.
     *
     * SubmitFailed shares rank 0 with PendingSubmit on purpose: we may have given
     * up on a request that Pixelforge actually accepted (e.g. a timeout), and
     * whatever Pixelforge later reports about it must win over our local guess.
     */
    public function rank(): int
    {
        return match ($this) {
            self::PendingSubmit, self::SubmitFailed => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::SubmitFailed], true);
    }

    /**
     * @return list<self>
     */
    public static function inFlightAtPixelforge(): array
    {
        return [self::Queued, self::Processing];
    }
}
