<?php

// Published by mantr88/lodgekit.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->string('action');
            $table->string('from_status');
            $table->string('to_status');
            // The staff member is a morph without a foreign key: null outside the panel, and the host
            // application may delete the user later (ADR-0010).
            $table->nullableMorphs('staff');
            $table->timestamp('performed_at');
            $table->index(['reservation_id', 'performed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_actions');
    }
};
