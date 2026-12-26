<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('message', 300);
            $table->string('link_text', 80)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('bg_color', 9)->default('#2c2464');
            $table->string('text_color', 9)->default('#ffffff');
            $table->string('link_color', 9)->default('#d9d5fb');
            $table->string('align', 10)->default('center');
            $table->boolean('is_dismissible')->default(true);
            $table->boolean('is_published')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('trust_groups', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('icon', 40)->default('badge-check');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('trust_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trust_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('subtitle')->nullable();
            $table->string('logo');
            $table->string('url', 500)->nullable();
            $table->boolean('is_published')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // The three headings from the client's reference; logos are added in the dashboard.
        foreach ([['Verified & Listed', 'badge-check'], ['Registered With', 'landmark'], ['Ecosystem', 'network']] as $i => [$title, $icon]) {
            DB::table('trust_groups')->insert(['title' => $title, 'icon' => $icon, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('technologies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('logo');
            $table->timestamps();
        });

        Schema::table('careers', function (Blueprint $table) {
            $table->string('status', 10)->default('open')->after('is_published');
            $table->boolean('show_dot')->default(true)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('careers', fn (Blueprint $table) => $table->dropColumn(['status', 'show_dot']));
        Schema::dropIfExists('technologies');
        Schema::dropIfExists('trust_items');
        Schema::dropIfExists('trust_groups');
        Schema::dropIfExists('announcements');
    }
};
