<?php

namespace Tests\Feature;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\InteractsWithPixelforge;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class GenerationFlowTest extends TestCase
{
    use InteractsWithPixelforge, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    private function fakePricing(): void
    {
        Http::fake(['pixelforge.test/v1/pricing' => Http::response(PixelforgeFixtures::pricing())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function workedExample(): array
    {
        return [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png', ''],
        ];
    }

    public function test_guests_cannot_generate(): void
    {
        $this->get(route('generations.create'))->assertRedirect(route('login'));
        $this->post(route('generations.store'), $this->workedExample())->assertRedirect(route('login'));
    }

    public function test_the_form_gets_live_pricing_from_pixelforge(): void
    {
        $this->fakePricing();
        $this->actingAs(User::factory()->create())
            ->get(route('generations.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Create')
                ->where('pricing.rates.output_tokens', '40.00')
                ->where('pricing.textTokenVarianceBasisPoints', 1500)
                ->where('markupPercent', 25)
                ->where('auth.balancePico', '0'));
    }

    public function test_the_form_still_renders_when_pricing_is_unavailable(): void
    {
        Http::fake(['pixelforge.test/v1/pricing' => Http::response([], 500)]);

        $this->actingAs(User::factory()->create())
            ->get(route('generations.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('pricing', null));
    }

    public function test_submitting_holds_the_maximum_estimate_and_queues_the_job(): void
    {
        $this->fakePricing();
        $user = $this->userWithBalance('5.00');

        $this->actingAs($user)
            ->post(route('generations.store'), $this->workedExample())
            ->assertRedirect(route('generations.index'));

        $generation = Generation::sole();
        $this->assertSame(GenerationStatus::PendingSubmit, $generation->status);
        $this->assertSame(['https://example.com/a.png', 'https://example.com/b.png'], $generation->reference_images);
        // The worked example from the docs, plus 25%.
        $this->assertSame('0.467343750', Money::picoToUsd($generation->estimate_max_charge_pico));
        $this->assertSame(
            -$generation->estimate_max_charge_pico,
            $generation->creditTransactions()->where('type', CreditTransactionType::Hold)->value('amount_pico'),
        );
        $this->assertSame(Money::usdToPico('5.00') - Money::usdToPico('0.46734375'), $user->balancePico());

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($generation));
    }

    public function test_submitting_while_pixelforge_is_unreachable_returns_a_readable_error(): void
    {
        Http::fake(['pixelforge.test/v1/pricing' => Http::failedConnection()]);
        $user = $this->userWithBalance('5.00');

        $this->actingAs($user)
            ->from(route('generations.create'))
            ->post(route('generations.store'), $this->workedExample())
            ->assertRedirect(route('generations.create'))
            ->assertSessionHasErrors('pixelforge');

        $this->assertDatabaseCount('generations', 0);
        $this->assertSame(Money::usdToPico('5.00'), $user->balancePico());
    }

    public function test_a_balance_that_cannot_cover_the_maximum_blocks_the_generation(): void
    {
        $this->fakePricing();
        $user = $this->userWithBalance('0.46');

        $this->actingAs($user)
            ->post(route('generations.store'), $this->workedExample())
            ->assertSessionHasErrors('balance');

        $this->assertDatabaseCount('generations', 0);
        $this->assertSame(Money::usdToPico('0.46'), $user->balancePico());
        Queue::assertNothingPushed();
    }

    public function test_a_balance_that_exactly_covers_the_maximum_is_enough(): void
    {
        $this->fakePricing();
        $user = $this->userWithBalance('0.46734375');

        $this->actingAs($user)->post(route('generations.store'), $this->workedExample())->assertSessionHasNoErrors();

        $this->assertSame(0, $user->balancePico());
    }

    public function test_the_request_is_validated_against_pixelforge_limits(): void
    {
        $user = $this->userWithBalance();

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => str_repeat('x', 4001),
            'size' => '800x600',
            'quality' => 'ultra',
            'reference_images' => ['ftp://example.com/a.png', 'b', 'c', 'd', 'e'],
        ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images', 'reference_images.0']);

        $this->assertDatabaseCount('generations', 0);
    }

    public function test_history_shows_only_the_users_own_generations(): void
    {
        $user = $this->userWithBalance();
        $mine = $this->heldGeneration($user);
        $this->heldGeneration($this->userWithBalance());

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Index')
                ->has('generations.data', 1)
                ->where('generations.data.0.id', $mine->id)
                ->where('generations.data.0.status', 'queued'));
    }

    public function test_an_expired_image_is_not_sent_to_the_browser(): void
    {
        $user = $this->userWithBalance();
        $this->heldGeneration($user, attributes: [
            'status' => GenerationStatus::Succeeded,
            'image_url' => 'https://pixelforge.test/images/old.png',
            'image_url_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('generations.data.0.image_url', null)
                ->where('generations.data.0.image_expired', true));
    }

    public function test_buying_credits_adds_a_top_up(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'))->assertRedirect();

        $this->assertSame(Money::usdToPico('5.00'), $user->balancePico());
    }
}
