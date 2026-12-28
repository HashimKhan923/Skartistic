<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_super')->default(false);
            $table->json('permissions');
            $table->json('scopes');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('designation', 120)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('access_expires_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->boolean('must_change_password')->default(false);
        });

        Schema::create('access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ability', 60)->nullable();
            $table->nullableMorphs('subject');
            $table->timestamp('expires_at')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'revoked_at']);
        });

        // No foreign key on user_id: the log must outlive the account it describes
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('action', 40)->index();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->string('subject_label')->nullable();
            $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('session', 16)->nullable();
            $table->string('signature', 64);
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->string('action', 40)->index();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('label');
            $table->json('payload');
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('outcome', 500)->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('approval_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        // One row per business event that has been handled, so it can never be handled twice
        Schema::create('business_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 190)->unique();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->morphs('subject');
            $table->string('name');
            $table->string('category', 30)->default('other');
            $table->string('path');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'user_id']);
        });

        foreach (['clients', 'projects', 'tasks', 'documents'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete());
        }
        Schema::table('tasks', fn (Blueprint $table) => $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete());
        Schema::table('documents', fn (Blueprint $table) => $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('team_members', fn (Blueprint $table) => $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete());

        $this->seedRoles();
    }

    private function seedRoles(): void
    {
        $now = now();
        foreach (config('access.starter_roles') as $name => $role) {
            DB::table('roles')->insert([
                'name' => $name, 'description' => $role['description'], 'is_super' => $role['super'] ?? false,
                'permissions' => json_encode($role['permissions'] ?? []), 'scopes' => json_encode((object) ($role['scopes'] ?? [])),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        // Everyone who has full access today keeps it
        DB::table('users')->whereIn('role', ['admin', 'super_admin'])->update(['role_id' => DB::table('roles')->where('is_super', true)->value('id')]);
    }

    public function down(): void
    {
        Schema::table('team_members', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        Schema::table('documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_id'));
        Schema::table('tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('assigned_to'));
        foreach (['clients', 'projects', 'tasks', 'documents'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('created_by'));
        }
        foreach (['project_user', 'files', 'business_events', 'approval_comments', 'approvals', 'audit_logs', 'access_grants'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn(['designation', 'status', 'access_expires_at', 'last_login_at', 'must_change_password']);
        });
        Schema::dropIfExists('roles');
    }
};
