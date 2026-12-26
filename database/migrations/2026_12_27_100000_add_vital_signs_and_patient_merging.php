<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $t) => $t->string('triage', 10)->nullable()->after('visit_type'));
        // An archived duplicate points to the record that was kept.
        Schema::table('patients', fn (Blueprint $t) => $t->foreignId('merged_into_id')->nullable()->after('status')->constrained('patients'));
        Schema::create('vital_signs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained();
            $t->dateTime('measured_at');
            $t->decimal('temperature', 4, 1)->nullable();
            $t->unsignedSmallInteger('pulse')->nullable();
            $t->unsignedSmallInteger('respiratory_rate')->nullable();
            $t->unsignedSmallInteger('systolic')->nullable();
            $t->unsignedSmallInteger('diastolic')->nullable();
            $t->unsignedSmallInteger('oxygen_saturation')->nullable();
            $t->decimal('weight', 5, 1)->nullable();
            $t->decimal('height', 5, 1)->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('updated_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vital_signs');
        Schema::table('patients', fn (Blueprint $t) => $t->dropConstrainedForeignId('merged_into_id'));
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn('triage'));
    }
};
