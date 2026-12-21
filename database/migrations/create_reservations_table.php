<?php

// Published by mantr88/lodgekit.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('guest_id')->constrained('guests')->restrictOnDelete();
            $table->string('reference', 6)->unique();
            $table->string('status');
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->date('departure_date_before_checkout')->nullable();
            $table->unsignedInteger('adults');
            $table->unsignedInteger('children')->default(0);
            $table->unsignedBigInteger('nightly_rate');
            $table->nullableMorphs('created_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
