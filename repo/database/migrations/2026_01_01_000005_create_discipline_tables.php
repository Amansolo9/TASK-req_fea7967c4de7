<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('disciplinary_types', function (Blueprint $t) {
            $t->id();
            $t->string('name', 96)->unique();
            $t->string('category', 32);   // reward, penalty
            $t->unsignedSmallInteger('default_expiration_days')->default(365);
            $t->boolean('active_flag')->default(true);
            $t->timestamps();
        });

        Schema::create('disciplinary_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subject_user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('type_id')->constrained('disciplinary_types')->cascadeOnDelete();
            $t->unsignedBigInteger('leader_profile_id')->nullable();
            $t->unsignedBigInteger('evaluation_cycle_id')->nullable();
            $t->string('status', 16)->default('active'); // active, appealed, cleared, expired, rejected
            $t->timestamp('expires_at')->nullable();
            $t->text('reason')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['subject_user_id', 'created_at']);
            $t->index(['type_id', 'created_at']);
        });

        Schema::create('disciplinary_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('record_id')->constrained('disciplinary_records')->cascadeOnDelete();
            $t->string('old_status', 16)->nullable();
            $t->string('new_status', 16);
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('reason')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('record_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disciplinary_history');
        Schema::dropIfExists('disciplinary_records');
        Schema::dropIfExists('disciplinary_types');
    }
};
