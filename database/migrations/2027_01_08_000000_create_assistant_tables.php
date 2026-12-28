<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('title'); // encrypted
            $table->string('model', 40);
            $table->string('shape', 40);  // instructions and tools it began with
            $table->string('rights', 40); // what the person was allowed to see
            $table->unsignedTinyInteger('step')->default(0);
            $table->boolean('open')->default(false); // an answer is still being worked on
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('ai_chats')->cascadeOnDelete();
            $table->string('role', 10);
            $table->longText('content');          // encrypted, exactly as sent and received
            $table->mediumText('look')->nullable(); // encrypted: what the page shows of it
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('ai_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->unsignedBigInteger('chat_id')->nullable();
            $table->string('model', 60);
            $table->string('state', 10)->default('running');
            $table->boolean('question')->default(false); // the first call of a question
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->decimal('cost', 12, 6)->default(0); // dollars; until the answer arrives, the most it can cost
            $table->string('looked', 300)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
        Schema::create('ai_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('ai_chats')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->longText('data'); // encrypted
            $table->string('status', 10)->default('waiting');
            $table->string('url', 300)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        DB::table('integrations')->where('key', 'assistant')->delete();
        DB::table('settings')->whereIn('key', ['assistant_model', 'assistant_budget', 'assistant_daily'])->delete();
        foreach (['ai_drafts', 'ai_usages', 'ai_messages', 'ai_chats'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
