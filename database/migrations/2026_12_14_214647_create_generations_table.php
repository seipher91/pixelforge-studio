<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money columns are integer picodollars (1 USD = 10^12 pico), never floats.
     */
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            // Our UUID doubles as the Idempotency-Key and metadata.local_id sent to Pixelforge.
            $table->uuid('id')->primary();
            // Kept when a user deletes their account: the provider still billed these.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pixelforge_id')->nullable()->unique();
            $table->string('status')->index();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            $table->bigInteger('estimate_min_charge_pico');
            $table->bigInteger('estimate_max_charge_pico');

            // Fixed by Pixelforge when the generation is created; we bill with these.
            $table->json('rates')->nullable();
            $table->json('usage')->nullable();
            $table->bigInteger('provider_cost_pico')->nullable();
            $table->bigInteger('charged_pico')->nullable();

            $table->unsignedSmallInteger('submit_attempts')->default(0);
            $table->string('last_submit_error')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            // Pixelforge's own timestamps (UTC). completed_at decides the billing day.
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable()->index();

            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
