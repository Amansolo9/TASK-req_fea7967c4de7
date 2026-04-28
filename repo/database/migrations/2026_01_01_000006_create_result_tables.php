<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('result_subjects', function (Blueprint $t) {
            $t->id();
            $t->string('subject_type', 32);
            $t->unsignedBigInteger('subject_id');
            $t->timestamps();
            $t->unique(['subject_type', 'subject_id']);
        });

        Schema::create('result_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subject_ref_id')->constrained('result_subjects')->cascadeOnDelete();
            $t->string('code', 64);
            $t->string('value_raw', 128);
            $t->double('normalized_value')->nullable();
            $t->string('unit', 32)->nullable();
            $t->string('normalized_unit', 32)->nullable();
            $t->string('reference_range', 64)->nullable();
            $t->timestamp('observed_at');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('entry_method', 16); // manual, csv_import, rest_integration
            $t->string('state', 24)->default('drafted'); // drafted, validated, flagged_outlier, under_review, finalized, rejected, archived
            $t->timestamps();
            $t->index(['state', 'observed_at']);
            $t->index(['code', 'observed_at']);
        });

        Schema::create('result_import_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('filename', 255);
            $t->unsignedInteger('row_count')->default(0);
            $t->string('status', 16)->default('pending');
            $t->timestamps();
        });

        Schema::create('result_import_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained('result_import_batches')->cascadeOnDelete();
            $t->unsignedInteger('row_index');
            $t->json('raw_payload');
            $t->json('validation_errors')->nullable();
            $t->boolean('accepted_flag')->default(false);
            $t->index(['batch_id', 'row_index']);
        });

        Schema::create('result_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('result_entry_id')->constrained('result_entries')->cascadeOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('review_state', 16); // pending, approved, rejected
            $t->text('review_note')->nullable();
            $t->timestamp('signed_off_at')->nullable();
            $t->timestamps();
            $t->index('result_entry_id');
        });

        Schema::create('result_outlier_flags', function (Blueprint $t) {
            $t->id();
            $t->foreignId('result_entry_id')->constrained('result_entries')->cascadeOnDelete();
            $t->double('z_score');
            $t->double('threshold_used');
            $t->timestamp('flagged_at')->useCurrent();
            $t->index('result_entry_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_outlier_flags');
        Schema::dropIfExists('result_reviews');
        Schema::dropIfExists('result_import_rows');
        Schema::dropIfExists('result_import_batches');
        Schema::dropIfExists('result_entries');
        Schema::dropIfExists('result_subjects');
    }
};
