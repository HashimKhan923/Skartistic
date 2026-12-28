<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('knowledge_folders')->restrictOnDelete();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->boolean('restricted')->default(false); // closed to everyone without a rule of their own
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('knowledge_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained('knowledge_folders')->restrictOnDelete();
            $table->string('kind', 10)->index();
            $table->string('title');
            $table->string('description', 1000)->nullable();
            $table->mediumText('body')->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('hex', 7)->nullable();
            $table->string('language', 30)->nullable();
            $table->string('tags', 500)->nullable(); // ",logo,web," so one tag can be matched exactly
            $table->string('department', 60)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // responsible person
            $table->json('roles')->nullable(); // roles an SOP is meant for; this does not open it to them
            $table->string('status', 10)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('version_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('knowledge_items')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->string('description', 1000)->nullable();
            $table->mediumText('body')->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('hex', 7)->nullable();
            $table->string('path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['item_id', 'version']);
        });

        // One rule: a role or a person, and a folder, one entry, or (both empty) the whole library
        Schema::create('knowledge_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->nullable()->constrained('knowledge_folders')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('knowledge_items')->cascadeOnDelete();
            $table->foreignId('role_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('actions'); // empty means no access
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_favourites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('knowledge_items')->cascadeOnDelete();
            $table->primary(['user_id', 'item_id']);
        });

        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            $new = array_filter(config("access.starter_roles.$role->name.permissions", []), fn ($p) => str_starts_with($p, 'knowledge.'));
            if ($new) {
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique([...(json_decode($role->permissions, true) ?: []), ...$new])))]);
            }
        }
        $this->folders(config('knowledge.start'), null, DB::table('roles')->pluck('id', 'name')->all());
    }

    private function folders(array $list, ?int $parent, array $roles): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ($list as $n => $f) {
            $id = DB::table('knowledge_folders')->insertGetId(['parent_id' => $parent, 'name' => $f[0], 'description' => $f[1], 'restricted' => $f['restricted'] ?? false, 'position' => $n + 1] + $now);
            foreach ($f['rules'] ?? [] as $role => $actions) {
                isset($roles[$role]) && DB::table('knowledge_rules')->insert(['folder_id' => $id, 'role_id' => $roles[$role], 'actions' => json_encode($actions)] + $now);
            }
            foreach ($f['colors'] ?? [] as [$title, $hex]) {
                $item = DB::table('knowledge_items')->insertGetId(['folder_id' => $id, 'kind' => 'color', 'title' => $title, 'hex' => $hex, 'status' => 'official', 'published_at' => now()] + $now);
                $version = DB::table('knowledge_versions')->insertGetId(['item_id' => $item, 'version' => 1, 'title' => $title, 'hex' => $hex, 'created_at' => now()]);
                DB::table('knowledge_items')->where('id', $item)->update(['version_id' => $version]);
            }
            $this->folders($f['children'] ?? [], $id, $roles);
        }
    }

    public function down(): void
    {
        foreach (['knowledge_favourites', 'knowledge_rules', 'knowledge_versions', 'knowledge_items'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('knowledge_folders');
        Schema::enableForeignKeyConstraints();
        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_filter(json_decode($role->permissions, true) ?: [], fn ($p) => ! str_starts_with($p, 'knowledge.'))))]);
        }
        DB::table('approvals')->where('subject_type', 'knowledge_item')->delete();
    }
};
