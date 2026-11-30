<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per goal the patient wants to reach, with when it was set,
     * when it is meant to be reached and when it was. The title and notes are
     * encrypted. Progress is a percentage, moved by dated check-ins that are
     * kept, never edited or deleted, so the path to the goal stays on record.
     *
     * The old single free-text goals column is copied across as one goal and
     * then left in place, unused.
     */
    public function up(): void
    {
        Schema::create('patient_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();

            // Encrypted
            $table->text('title');
            $table->text('notes')->nullable();

            $table->string('status')->default('active');
            $table->date('started_on');
            $table->date('target_date')->nullable();
            $table->date('achieved_on')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
        });

        Schema::create('patient_goal_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_goal_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('progress');

            // Encrypted
            $table->text('note')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('patients')->whereNotNull('goals')->orderBy('id')->each(function ($row) {
            try {
                $text = Crypt::decryptString($row->goals);
            } catch (Throwable) {
                return;
            }

            if (trim($text) === '') {
                return;
            }

            DB::table('patient_goals')->insert([
                'patient_id' => $row->id,
                'title' => Crypt::encryptString(__('Goals recorded earlier')),
                'notes' => Crypt::encryptString($text),
                'status' => 'active',
                'started_on' => substr((string) ($row->updated_at ?? now()), 0, 10),
                'progress' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_goal_checkins');
        Schema::dropIfExists('patient_goals');
    }
};
