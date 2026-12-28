<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['contacts', 'audit_leads'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('is_spam')->default(false)->index();
                $table->string('spam_why', 250)->nullable();
                $table->timestamp('spam_checked_at')->nullable(); // a person decided, so the filter leaves it alone
            });
        }
        Schema::table('contacts', fn (Blueprint $table) => $table->string('source', 60)->nullable());
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->boolean('active')->default(false);
            $table->text('config')->nullable(); // encrypted
            $table->timestamp('last_ok_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->timestamps();
        });
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->string('service', 30);
            $table->boolean('ok');
            $table->string('note', 300);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['service', 'id']);
        });
        Schema::table('backups', function (Blueprint $table) {
            $table->string('offsite_key', 300)->nullable();
            $table->timestamp('offsite_at')->nullable();
            $table->unsignedTinyInteger('offsite_tries')->default(0);
        });
        $t = config('notify.types')['integration.failed'];
        // A new installation already has it, because the earlier migration adds every known type
        DB::table('notify_rules')->where('type', 'integration.failed')->exists() || DB::table('notify_rules')->insert(['name' => $t[0], 'type' => 'integration.failed', 'builtin' => true, 'audience' => 'all', 'channels' => json_encode(['bell']), 'timing' => 'day', 'since' => now(), 'created_at' => now(), 'updated_at' => now()]);

        // The Instagram token leaves the plain settings and is kept encrypted
        if ($token = DB::table('settings')->where('key', 'instagram_access_token')->value('value')) {
            DB::table('integrations')->insert(['key' => 'instagram', 'active' => true, 'config' => Crypt::encryptString(json_encode(['token' => $token])), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('settings')->where('key', 'instagram_access_token')->delete();
    }

    public function down(): void
    {
        if ($c = DB::table('integrations')->where('key', 'instagram')->value('config')) {
            DB::table('settings')->insert(['key' => 'instagram_access_token', 'value' => json_decode(Crypt::decryptString($c), true)['token'] ?? '', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('notices')->where('type', 'integration.failed')->delete();
        DB::table('notify_rules')->where('type', 'integration.failed')->delete();
        Schema::table('backups', fn (Blueprint $table) => $table->dropColumn(['offsite_key', 'offsite_at', 'offsite_tries']));
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('integrations');
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('source'));
        foreach (['contacts', 'audit_leads'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex($name.'_is_spam_index');
                $table->dropColumn(['is_spam', 'spam_why', 'spam_checked_at']);
            });
        }
    }
};
