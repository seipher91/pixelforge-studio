<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class UsageReportTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * A generation finished through the real state machine, so costs are computed, not invented.
     */
    private function completedGeneration(User $user, string $createdAt, string $completedAt, string $status = 'succeeded'): Generation
    {
        $generation = $this->heldGeneration($user, attributes: ['created_at' => $createdAt]);

        $this->postWebhook(PixelforgeFixtures::event(
            'evt_'.$generation->id,
            "generation.{$status}",
            $this->remoteFor($generation, $status, ['completed_at' => $completedAt]),
        ))->assertNoContent();

        return $generation->refresh();
    }

    /**
     * @param  array<string, array{0: int, 1: string}>  $days  date => [generations, cost_usd]
     */
    private function fakeUsage(array $days): void
    {
        $data = collect($days)->map(fn (array $day, string $date) => [
            'date' => $date,
            'generations' => $day[0],
            'input_text_tokens' => 0,
            'input_image_tokens' => 0,
            'output_tokens' => 0,
            'reasoning_tokens' => 0,
            'cost_usd' => $day[1],
        ])->values()->all();

        Http::fake(['pixelforge.test/v1/usage*' => Http::response(['object' => 'usage', 'data' => $data, 'total' => []])]);
    }

    public function test_only_admins_can_see_the_report(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();
    }

    public function test_costs_are_billed_on_the_utc_day_the_generation_completed_and_match_pixelforge(): void
    {
        $alice = $this->userWithBalance('5.00');
        $bob = $this->userWithBalance('5.00');

        // Created on the 1st, finished just after midnight UTC: billed on the 2nd.
        $this->completedGeneration($alice, '2026-11-01 23:59:50', '2026-11-02T00:00:05Z');
        $this->completedGeneration($alice, '2026-11-01 10:00:00', '2026-11-01T10:00:20Z');
        $this->completedGeneration($bob, '2026-11-02 09:00:00', '2026-11-02T09:00:30Z');
        // Failed generations cost nothing and aren't billed.
        $this->completedGeneration($bob, '2026-11-02 09:05:00', '2026-11-02T09:05:30Z', 'failed');

        // Each succeeded generation costs 0.305510000 at the fixture's usage and rates.
        $this->fakeUsage([
            '2026-11-01' => [1, '0.305510000'],
            '2026-11-02' => [2, '0.611020000'],
            '2026-11-03' => [0, '0.000000000'],
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-03']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Report')
                ->where('pixelforgeError', null)
                ->where('days.0.date', '2026-11-03')
                ->where('days.0.difference_pico', '0')
                ->where('days.1.date', '2026-11-02')
                ->where('days.1.generations', 2)
                ->where('days.1.provider_cost_pico', '611020000000')
                ->where('days.1.charged_pico', '763775000000')
                ->where('days.1.profit_pico', '152755000000')
                ->where('days.1.pixelforge_cost_pico', '611020000000')
                ->where('days.1.difference_pico', '0')
                ->where('days.2.date', '2026-11-01')
                ->where('days.2.generations', 1)
                ->where('days.2.difference_pico', '0')
                ->where('totals.generations', 3)
                ->where('totals.provider_cost_pico', '916530000000')
                ->where('totals.charged_pico', '1145662500000')
                ->has('users', 3)
                ->where('users.0.date', '2026-11-02'));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'start_date=2026-11-01')
            && str_contains($request->url(), 'end_date=2026-11-03'));
    }

    public function test_a_day_that_does_not_match_pixelforge_is_flagged(): void
    {
        $this->completedGeneration($this->userWithBalance(), '2026-11-01 10:00:00', '2026-11-01T10:00:20Z');
        $this->fakeUsage(['2026-11-01' => [2, '0.611020000']]);

        $this->actingAs($this->admin)
            ->get(route('admin.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-01']))
            ->assertInertia(fn (Assert $page) => $page->where('days.0.difference_pico', '-305510000000'));
    }

    public function test_the_range_is_limited_to_what_pixelforge_accepts(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.report', ['start_date' => '2026-01-01', 'end_date' => '2026-04-03']))
            ->assertSessionHasErrors('end_date');
    }

    public function test_a_start_date_after_the_end_date_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.report', ['start_date' => now('UTC')->addDays(10)->toDateString()]))
            ->assertSessionHasErrors('start_date');
    }

    public function test_the_report_still_renders_when_pixelforge_is_down(): void
    {
        Http::fake(['pixelforge.test/v1/usage*' => Http::response([], 503)]);

        $this->actingAs($this->admin)
            ->get(route('admin.report'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->whereType('pixelforgeError', 'string')
                ->where('days.0.pixelforge_cost_pico', null)
                ->has('days', 30));
    }
}
