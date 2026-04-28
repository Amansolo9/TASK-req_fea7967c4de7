<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name', 64)->unique();
            $t->string('description', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('key', 96)->unique();
            $t->string('description', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $t->primary(['role_id', 'permission_id']);
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username', 64)->unique();
            $t->string('password_hash', 255);
            $t->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $t->string('status', 16)->default('active');     // active, locked, disabled
            $t->unsignedSmallInteger('failed_login_count')->default(0);
            $t->timestamp('lockout_until')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'lockout_until']);
        });

        Schema::create('data_scopes', function (Blueprint $t) {
            $t->id();
            $t->string('principal_type', 32);  // user, service_account, role
            $t->unsignedBigInteger('principal_id');
            $t->string('campus_or_org_scope', 128)->nullable();
            $t->string('subject_scope', 128)->nullable();
            $t->string('time_range_scope', 128)->nullable(); // e.g. JSON {from,to}
            $t->timestamps();
            $t->index(['principal_type', 'principal_id']);
        });

        Schema::create('auth_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('service_account_id')->nullable();
            $t->string('token_ref', 80)->unique();   // hashed
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'revoked_at']);
        });

        Schema::create('sso_connectors', function (Blueprint $t) {
            $t->id();
            $t->string('connector_type', 16); // ldap, kerberos
            $t->json('config_blob');
            $t->boolean('enabled_flag')->default(false);
            $t->timestamps();
        });

        Schema::create('service_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 96)->unique();
            $t->string('status', 16)->default('active');
            $t->unsignedSmallInteger('throttle_per_minute')->default(60);
            $t->text('credential_ref_encrypted');
            $t->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $t->timestamp('last_rotated_at')->nullable();
            $t->timestamps();
        });

        Schema::create('service_account_rotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_account_id')->constrained('service_accounts')->cascadeOnDelete();
            $t->unsignedBigInteger('rotated_by')->nullable();
            $t->string('reason', 255)->nullable();
            $t->timestamp('rotated_at');
            $t->index('service_account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_account_rotations');
        Schema::dropIfExists('service_accounts');
        Schema::dropIfExists('sso_connectors');
        Schema::dropIfExists('auth_tokens');
        Schema::dropIfExists('data_scopes');
        Schema::dropIfExists('users');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
