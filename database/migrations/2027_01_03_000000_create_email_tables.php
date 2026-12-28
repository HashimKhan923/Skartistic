<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['email_clicks', 'email_messages', 'email_campaigns', 'email_workflows', 'email_templates', 'email_contact_group', 'email_groups', 'email_contacts', 'email_blocks', 'email_accounts'];

    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 190)->unique();
            $table->string('reply_to', 190)->nullable();
            $table->string('provider', 20)->default('hostinger');
            $table->string('host', 190);
            $table->unsignedSmallInteger('port')->default(465);
            $table->string('imap_host', 190)->nullable();
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('username', 190);
            $table->text('password'); // encrypted by the model
            $table->unsignedInteger('hourly_limit')->default(50);
            $table->unsignedInteger('daily_limit')->default(100);
            $table->boolean('is_default')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamp('last_ok_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('wait_until')->nullable();
            $table->unsignedBigInteger('bounce_uid')->nullable();
            $table->unsignedBigInteger('bounce_validity')->nullable();
            $table->timestamp('bounces_at')->nullable();
            $table->string('bounce_error', 500)->nullable();
            $table->timestamps();
        });
        // Kept apart from the contacts, so deleting and adding a person again does not forget their wish
        Schema::create('email_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('email_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 190)->nullable();
            $table->string('email', 190)->unique();
            $table->string('company', 190)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('category', 20)->default('other')->index();
            $table->string('tags', 500)->nullable();
            $table->string('status', 20)->default('none')->index();
            $table->string('source', 100)->nullable();
            $table->string('consent', 500)->nullable(); // how and when the person agreed
            $table->timestamp('consent_at')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('email_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });
        Schema::create('email_contact_group', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained('email_groups')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('email_contacts')->cascadeOnDelete();
            $table->primary(['group_id', 'contact_id']);
        });
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('category', 20)->default('newsletter');
            $table->string('subject', 200)->nullable();
            $table->string('preheader', 200)->nullable();
            $table->string('mode', 10)->default('blocks'); // or html
            $table->longText('design')->nullable();
            $table->longText('html')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('email_workflows', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('mode', 10)->default('off'); // off, check, auto
            $table->foreignId('template_id')->nullable()->constrained('email_templates')->restrictOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('email_accounts')->nullOnDelete();
            $table->json('days')->nullable();
            $table->timestamps();
        });
        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('email_accounts')->nullOnDelete();
            $table->string('subject', 200)->nullable();
            $table->string('preheader', 200)->nullable();
            $table->string('from_name', 100)->nullable();
            $table->json('audience')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->longText('html')->nullable(); // fixed when it is scheduled or sent
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        // Queue, delivery log and sending history in one place
        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 15); // campaign, client, inside, test
            $table->string('token', 40)->unique();
            $table->string('event_key', 190)->nullable()->unique();
            $table->foreignId('campaign_id')->nullable()->constrained('email_campaigns')->restrictOnDelete();
            $table->string('workflow', 30)->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('email_contacts')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('email_accounts')->nullOnDelete();
            $table->nullableMorphs('subject');
            $table->boolean('money')->default(false);
            $table->string('to_email', 190)->index();
            $table->string('to_name', 190)->nullable();
            $table->string('title', 250)->nullable();
            $table->json('data')->nullable();
            $table->longText('html')->nullable();
            $table->json('attachments')->nullable();
            $table->string('status', 15)->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->unsignedInteger('opens')->default(0);
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['campaign_id', 'to_email']);
            $table->index(['status', 'next_at']);
            $table->index(['account_id', 'sent_at']);
        });
        Schema::create('email_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('email_messages')->cascadeOnDelete();
            $table->string('url', 700);
            $table->timestamp('created_at')->nullable();
        });

        $ids = [];
        foreach (config('email.starters') as $s) {
            $ids[$s['key'] ?? ''] = DB::table('email_templates')->insertGetId(['name' => $s['name'], 'category' => $s['category'], 'subject' => $s['subject'], 'mode' => 'blocks', 'design' => json_encode(\App\Support\EmailDesign::starter($s)), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (config('email.workflows') as $key => $w) {
            DB::table('email_workflows')->insert(['key' => $key, 'template_id' => $ids[$key] ?? null, 'days' => isset($w['days']) ? json_encode($w['days']) : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->permissions(fn (array $have, array $new) => array_values(array_unique([...$have, ...$new])));
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);
        $this->permissions(fn (array $have) => array_values(array_filter($have, fn ($p) => ! str_starts_with($p, 'email.') && ! str_starts_with($p, 'clientmail.'))));
    }

    private function permissions(callable $change): void
    {
        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            $new = array_values(array_filter(config("access.starter_roles.$role->name.permissions", []), fn ($p) => str_starts_with($p, 'email.') || str_starts_with($p, 'clientmail.')));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($change(json_decode($role->permissions, true) ?: [], $new))]);
        }
    }
};
