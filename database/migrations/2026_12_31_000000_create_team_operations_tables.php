<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SECTIONS = ['bugs', 'releases', 'monitoring', 'backups'];

    public function up(): void
    {
        // One row per signed-in browser, whatever number of tabs it has open
        Schema::create('presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session', 16)->unique();
            $table->string('section', 80)->nullable();
            $table->string('browser', 20)->nullable();
            $table->string('device', 20)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('signed_in_at')->nullable();
            $table->timestamp('seen_at')->nullable()->index();
            $table->timestamp('active_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->index(['user_id', 'seen_at']);
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('version', 40);
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->string('type', 10);
            $table->foreignId('developer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('target_date')->nullable()->index();
            $table->timestamp('released_at')->nullable();
            $table->string('status', 16)->default('development')->index();
            $table->json('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'version']);
        });

        Schema::create('release_task', function (Blueprint $table) {
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->primary(['release_id', 'task_id']);
        });

        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->restrictOnDelete();
            $table->string('environment', 12);
            $table->string('version', 40);
            $table->string('status', 12)->default('waiting')->index();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete(); // who carries it out
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('checked', 500)->nullable(); // what was looked at before calling it a success
            $table->text('log')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rollback_reason', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('bugs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('steps')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete(); // empty: the company's own website and dashboard
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->string('type', 14);
            $table->string('priority', 8)->default('medium')->index();
            $table->string('severity', 8)->default('medium');
            $table->string('status', 12)->default('open')->index();
            $table->date('reported_on');
            $table->date('target_date')->nullable()->index();
            $table->string('affected_version', 40)->nullable();
            $table->string('fixed_version', 40)->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('reopened')->default(0);
            $table->foreignId('repeat_of')->nullable()->constrained('bugs')->nullOnDelete();
            $table->foreignId('release_id')->nullable()->constrained()->nullOnDelete(); // the release that carries the fix
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bug_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bug_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // comment or change
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('backup_plans', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('name');
            $table->string('frequency', 8);
            $table->string('time', 5)->default('02:00');
            $table->unsignedSmallInteger('keep')->default(7);
            $table->unsignedSmallInteger('alert_days')->default(2);
            $table->string('location')->nullable(); // for systems whose backups are made elsewhere
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->nullable()->constrained('backup_plans')->nullOnDelete();
            $table->string('kind', 10)->index();
            $table->string('source', 8); // schedule, manual, safety or record
            $table->string('status', 8)->default('running')->index();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedInteger('items')->nullable(); // rows or files
            $table->string('location')->nullable();
            $table->string('file')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('structure', 64)->nullable(); // which database version it belongs to
            $table->timestamp('verified_at')->nullable();
            $table->boolean('verified')->nullable();
            $table->string('check_note', 500)->nullable();
            $table->timestamp('tested_at')->nullable();
            $table->boolean('test_ok')->nullable();
            $table->string('test_note', 500)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->foreignId('downloaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('backup_restores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_id')->constrained()->restrictOnDelete();
            $table->string('reason', 1000);
            $table->string('status', 10)->default('waiting')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('safety_id')->nullable()->constrained('backups')->nullOnDelete(); // the copy made just before
            $table->text('result')->nullable();
            $table->timestamps();
        });

        foreach (config('ops.default_plans') as $plan) {
            DB::table('backup_plans')->insert($plan + ['created_at' => now(), 'updated_at' => now()]);
        }
        $this->extendRoles();
    }

    /** The starter roles get their share of the new sections. */
    private function extendRoles(): void
    {
        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            $starter = config("access.starter_roles.$role->name", []);
            $new = array_filter($starter['permissions'] ?? [], fn ($p) => in_array(explode('.', $p)[0], self::SECTIONS));
            if ($new) {
                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_unique(array_merge(json_decode($role->permissions, true) ?: [], $new)))),
                    'scopes'      => json_encode((object) ((json_decode($role->scopes, true) ?: []) + array_intersect_key($starter['scopes'] ?? [], array_flip(self::SECTIONS)))),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['backup_restores', 'backups', 'backup_plans', 'bug_updates', 'bugs', 'deployments', 'release_task', 'releases', 'presences'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            DB::table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_filter(json_decode($role->permissions, true) ?: [], fn ($p) => ! in_array(explode('.', $p)[0], self::SECTIONS)))),
                'scopes'      => json_encode((object) array_diff_key(json_decode($role->scopes, true) ?: [], array_flip(self::SECTIONS))),
            ]);
        }
        DB::table('approvals')->whereIn('action', ['deploy', 'restore'])->delete();
    }
};
