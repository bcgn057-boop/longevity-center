<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A clinician's own target for one body-map measurement on one patient,
     * replacing the calculated ideal range. Deleting the row restores the
     * calculated range.
     */
    public function up(): void
    {
        Schema::create('patient_ideal_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->string('metric');
            $table->string('range', 40);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_ideal_ranges');
    }
};
