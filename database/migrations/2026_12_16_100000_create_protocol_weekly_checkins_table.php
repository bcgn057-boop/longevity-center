<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One check-in per protocol per week: how well the patient followed each
     * type of item over the whole week. Kept, never deleted.
     */
    public function up(): void
    {
        Schema::create('protocol_weekly_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('week');

            // Item type => full | partial | none
            $table->json('ratings');

            $table->dateTime('checked_in_at');
            $table->timestamps();

            $table->unique(['prescription_id', 'week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_weekly_checkins');
    }
};
