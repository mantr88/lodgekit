<?php

// Published by mantr88/lodgekit.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table): void {
            // The free edition holds exactly one property: its primary key can only be 1 (ADR-0006).
            $table->unsignedTinyInteger('id')->primary();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('timezone', 64);
            $table->char('currency', 3);
            $table->unsignedTinyInteger('check_in_hour');
            $table->unsignedTinyInteger('check_out_hour');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'sqlite') {
            // SQLite cannot add a CHECK constraint to an existing table.
            DB::statement(
                "CREATE TRIGGER properties_single_row_insert BEFORE INSERT ON properties WHEN NEW.id <> 1 BEGIN SELECT RAISE(ABORT, 'The free edition holds exactly one property.'); END"
            );
            DB::statement(
                "CREATE TRIGGER properties_single_row_update BEFORE UPDATE OF id ON properties WHEN NEW.id <> 1 BEGIN SELECT RAISE(ABORT, 'The free edition holds exactly one property.'); END"
            );

            return;
        }

        DB::statement('ALTER TABLE properties ADD CONSTRAINT properties_single_row CHECK (id = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
