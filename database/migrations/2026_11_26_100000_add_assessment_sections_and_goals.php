<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Intake forms gain the substance-use section and the functional
     * assessment the patient or clinic records (both encrypted JSON, like
     * the other sections). Patients gain encrypted free-text goals.
     */
    public function up(): void
    {
        Schema::table('patient_intake_forms', function (Blueprint $table) {
            $table->text('substances')->nullable()->after('medications');
            $table->text('functional')->nullable()->after('womens_health');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->text('goals')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('goals'));
        Schema::table('patient_intake_forms', fn (Blueprint $table) => $table->dropColumn(['substances', 'functional']));
    }
};
