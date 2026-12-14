<?php

namespace App\Services\Billing;

use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;

/**
 * Credits spent, Pixelforge cost and profit per UTC day and per user, next to
 * what Pixelforge itself billed (GET /v1/usage) for the same days.
 *
 * Like Pixelforge, a generation counts on the UTC day it *completed*, not the
 * day it was created, and only succeeded generations cost anything.
 */
class UsageReport
{
    public function __construct(private readonly PixelforgeClient $pixelforge) {}

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $generations = Generation::query()
            ->completedBetween($startDate->startOfDay(), $endDate->endOfDay())
            ->with('user:id,name,email')
            ->get();

        [$pixelforgeDays, $pixelforgeError] = $this->pixelforgeUsage($startDate, $endDate);

        return [
            'days' => $this->days($generations, $startDate, $endDate, $pixelforgeDays),
            'users' => $this->usersPerDay($generations),
            'totals' => $this->summarise($generations),
            'pixelforgeError' => $pixelforgeError,
        ];
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @param  array<string, array<string, mixed>>|null  $pixelforgeDays
     * @return list<array<string, mixed>>
     */
    private function days(Collection $generations, CarbonImmutable $startDate, CarbonImmutable $endDate, ?array $pixelforgeDays): array
    {
        $byDay = $generations->groupBy(fn (Generation $generation): string => $this->billingDay($generation));
        $days = [];

        foreach (CarbonPeriod::create($startDate, $endDate) as $day) {
            $date = $day->toDateString();
            $ours = $this->summarise($byDay->get($date, collect()));
            $theirs = $pixelforgeDays[$date] ?? null;
            $theirCost = $theirs === null ? null : Money::usdToPico($theirs['cost_usd']);

            $days[] = [
                'date' => $date,
                ...$ours,
                'pixelforge_generations' => $theirs['generations'] ?? null,
                'pixelforge_cost_pico' => $theirCost === null ? null : (string) $theirCost,
                'difference_pico' => $theirCost === null ? null : (string) ((int) $ours['provider_cost_pico'] - $theirCost),
            ];
        }

        return array_reverse($days);
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @return array<int, array<string, mixed>>
     */
    private function usersPerDay(Collection $generations): array
    {
        return $generations
            ->groupBy(fn (Generation $generation): string => $this->billingDay($generation).'|'.$generation->user_id)
            ->map(fn (Collection $group): array => [
                'date' => $this->billingDay($group->first()),
                'user' => $group->first()->user?->only(['id', 'name', 'email']),
                ...$this->summarise($group),
            ])
            ->sortBy([['date', 'desc'], ['charged_pico', 'desc']])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @return array<string, int|string>
     */
    private function summarise(Collection $generations): array
    {
        $charged = (int) $generations->sum('charged_pico');
        $cost = (int) $generations->sum('provider_cost_pico');

        return [
            'generations' => $generations->count(),
            'charged_pico' => (string) $charged,
            'provider_cost_pico' => (string) $cost,
            'profit_pico' => (string) ($charged - $cost),
        ];
    }

    private function billingDay(Generation $generation): string
    {
        return $generation->completed_at?->utc()->toDateString() ?? '';
    }

    /**
     * @return array{0: array<string, array<string, mixed>>|null, 1: string|null}
     */
    private function pixelforgeUsage(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        try {
            $usage = $this->pixelforge->usage($startDate, $endDate);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return [null, __('Pixelforge usage could not be loaded: :message', ['message' => $exception->getMessage()])];
        }

        return [collect($usage['data'])->keyBy('date')->all(), null];
    }
}
