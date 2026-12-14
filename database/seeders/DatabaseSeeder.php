<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Billing\CreditLedger;
use App\Support\Money;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * An admin (sees the cost report) and a demo user with some credit.
     * Passwords come from SEED_ADMIN_PASSWORD / SEED_DEMO_PASSWORD, never from code.
     */
    public function run(CreditLedger $ledger): void
    {
        $admin = $this->seedUser('Admin', 'admin');
        $admin->forceFill(['is_admin' => true])->save();

        $demo = $this->seedUser('Demo User', 'demo');

        if ($demo->wasRecentlyCreated) {
            $ledger->topUp($demo, Money::usdToPico('5.00'));
        }
    }

    private function seedUser(string $name, string $role): User
    {
        $password = config("pixelforge.seed.{$role}_password");

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set SEED_'.strtoupper($role).'_PASSWORD in .env before seeding.');
        }

        return User::firstOrCreate(
            ['email' => config()->string("pixelforge.seed.{$role}_email")],
            ['name' => $name, 'password' => $password, 'email_verified_at' => now()],
        );
    }
}
