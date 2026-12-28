<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notify_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('type', 40)->index();
            $table->boolean('builtin')->default(false);
            $table->boolean('active')->default(true);
            $table->string('audience', 10)->default('all'); // all, mine, roles, people
            $table->json('audience_ids')->nullable();
            $table->json('days')->nullable();
            $table->boolean('urgent')->default(false);
            $table->decimal('min_amount', 14, 2)->nullable();
            $table->json('channels');
            $table->string('timing', 10)->default('day');
            $table->unsignedSmallInteger('repeat_days')->nullable();
            $table->unsignedSmallInteger('repeat_max')->default(3);
            $table->unsignedSmallInteger('up_hours')->nullable();
            $table->string('up_audience', 10)->nullable(); // roles, people
            $table->json('up_ids')->nullable();
            $table->timestamp('since')->nullable(); // repetition counts from here, so an old backlog is not sent out at once
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 190);
            $table->string('base', 170)->index();
            $table->string('type', 40);
            $table->string('category', 20);
            $table->string('icon', 30);
            $table->string('tone', 10);
            $table->string('title', 250);
            $table->string('sub', 400)->nullable();
            $table->string('url', 400);
            $table->timestamp('at')->nullable();
            $table->boolean('bell')->default(true);
            $table->boolean('up')->default(false);
            $table->unsignedSmallInteger('repeats')->default(0);
            $table->timestamp('told_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('closed_at')->nullable(); // the matter is settled
            $table->timestamps();
            $table->unique(['user_id', 'key']);
            $table->index(['user_id', 'closed_at', 'archived_at']);
        });
        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('hash', 64)->unique();
            $table->text('endpoint');
            $table->string('name', 100);
            $table->timestamp('last_ok_at')->nullable();
            $table->timestamps();
        });
        Schema::create('notice_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10);
            $table->string('event_key', 60)->unique();
            $table->string('status', 12)->default('queued'); // queued, sent, failed, skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 300)->nullable();
            $table->foreignId('message_id')->nullable()->constrained('email_messages')->nullOnDelete();
            $table->timestamp('next_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_at']);
        });
        Schema::create('job_runs', function (Blueprint $table) {
            $table->string('name', 40)->primary();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ok_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->unsignedInteger('ms')->nullable();
            $table->string('error', 500)->nullable();
        });
        Schema::create('job_failures', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->index();
            $table->string('error', 500);
            $table->timestamp('created_at')->nullable();
        });
        Schema::table('users', fn (Blueprint $table) => $table->json('notify_mutes')->nullable());

        // One rule for each kind of event, showing in the bell as before. Email and phone start switched off.
        foreach (config('notify.types') as $type => $t) {
            DB::table('notify_rules')->insert(['name' => $t[0], 'type' => $type, 'builtin' => true, 'audience' => 'all', 'days' => isset($t['days']) ? json_encode($t['days']) : null, 'channels' => json_encode(['bell']), 'timing' => 'day', 'since' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_mutes'));
        foreach (['job_failures', 'job_runs', 'notice_sends', 'push_devices', 'notices', 'notify_rules'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('settings')->where('key', 'push_keys')->delete();
        foreach (Role::where('is_super', false)->get() as $role) {
            $role->forceFill(['permissions' => array_values(array_filter($role->permissions ?? [], fn ($p) => ! str_starts_with($p, 'automation.')))])->saveQuietly();
        }
    }
};
