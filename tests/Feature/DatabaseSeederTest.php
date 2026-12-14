<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin_and_a_demo_user_with_credit(): void
    {
        config([
            'pixelforge.seed.admin_password' => 'admin-secret',
            'pixelforge.seed.demo_password' => 'demo-secret',
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@example.com')->sole();
        $demo = User::where('email', 'demo@example.com')->sole();
        $this->assertTrue($admin->is_admin);
        $this->assertFalse($demo->is_admin);
        $this->assertTrue(Hash::check('demo-secret', $demo->password));
        $this->assertSame(Money::usdToPico('5.00'), $demo->balancePico());
    }

    public function test_it_refuses_to_seed_without_passwords(): void
    {
        config(['pixelforge.seed.admin_password' => null]);

        $this->expectException(RuntimeException::class);

        $this->seed(DatabaseSeeder::class);
    }
}
