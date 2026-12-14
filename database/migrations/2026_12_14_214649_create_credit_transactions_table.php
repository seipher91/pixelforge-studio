<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('generation_id')->nullable()->constrained();
            $table->string('type');
            // Signed picodollars: positive adds to the balance, negative takes from it.
            $table->bigInteger('amount_pico');
            $table->timestamps();

            // A generation can be held, released and settled at most once each.
            // Top-ups have no generation, and NULLs never collide in a unique index.
            $table->unique(['generation_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};
