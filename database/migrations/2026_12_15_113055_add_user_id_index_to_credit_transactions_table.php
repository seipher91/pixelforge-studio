<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The balance is SUM(amount_pico) WHERE user_id = ?, read on every page and under the
    // user's lock. PostgreSQL and SQLite don't index foreign keys on their own.
    public function up(): void
    {
        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->index(['user_id', 'amount_pico']);
        });
    }

    public function down(): void
    {
        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'amount_pico']);
        });
    }
};
