<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SECTIONS = ['contracts', 'renewals', 'engagements', 'vendors'];

    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('website')->nullable();
            $table->text('scope')->nullable();
            $table->string('currency', 3)->default('PKR');
            $table->decimal('amount', 15, 2); // for one billing period, before tax
            $table->decimal('tax', 5, 2)->default(0);
            $table->unsignedSmallInteger('every')->default(1);
            $table->string('unit', 5)->default('month');
            $table->date('start_date');
            $table->date('end_date')->nullable()->index();
            $table->date('bill_from'); // earlier periods were settled before the contract was entered here
            $table->date('anchor'); // periods are counted from this day
            $table->unsignedSmallInteger('due_days')->default(7);
            $table->unsignedSmallInteger('lead_days')->default(0);
            $table->string('invoicing', 8)->default('draft');
            $table->string('status', 8)->default('active')->index();
            $table->date('paused_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contract_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('due_on')->index();
            $table->decimal('amount', 15, 2);
            $table->foreignId('document_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('skipped')->nullable(); // the reason when a period is not billed
            $table->timestamps();
            $table->unique(['contract_id', 'starts_on']); // one record per period, however often the job runs
        });

        Schema::create('renewals', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 10)->index();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete(); // empty: the company's own
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('expires_on')->index();
            $table->unsignedSmallInteger('every')->default(1);
            $table->string('unit', 5)->default('year');
            $table->string('currency', 3)->default('PKR');
            $table->decimal('cost', 15, 2)->nullable();
            $table->string('paid_by', 8)->default('company');
            $table->boolean('auto_renew')->default(false);
            $table->json('reminders')->nullable(); // empty: the general reminder days
            $table->string('status', 10)->default('active')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('renewal_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('renewal_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->date('renewed_on');
            $table->string('currency', 3);
            $table->decimal('cost', 15, 2)->default(0);
            $table->string('confirmation', 10); // provider or manual
            $table->string('reference', 120)->nullable();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['renewal_id', 'from_date']); // the same expiry cannot be renewed twice
        });

        Schema::create('engagements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->text('scope')->nullable();
            $table->string('currency', 3)->default('PKR');
            $table->decimal('agreed_cost', 15, 2)->default(0);
            $table->date('start_date');
            $table->date('deadline')->nullable()->index();
            $table->date('pay_by')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('status', 10)->default('planned')->index();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->date('due_date')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('engagement_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('engagement_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });

        $this->extendRoles();
    }

    /** Whoever could use vendors keeps them; the starter roles get their share of the new sections. */
    private function extendRoles(): void
    {
        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            $has = json_decode($role->permissions, true) ?: [];
            $new = array_filter(config("access.starter_roles.$role->name.permissions", []), fn ($p) => in_array(explode('.', $p)[0], self::SECTIONS));
            foreach (['view', 'create', 'edit', 'delete', 'upload', 'download'] as $action) {
                if (in_array("expenses.$action", $has)) {
                    $new[] = "vendors.$action";
                }
            }
            if ($new) {
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique(array_merge($has, $new))))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['engagement_id']);
            $table->dropUnique(['engagement_id']);
            $table->dropColumn('engagement_id');
        });
        foreach (['engagement_updates', 'deliverables', 'engagements', 'renewal_records', 'renewals', 'contract_periods', 'contracts'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (DB::table('roles')->where('is_super', false)->get() as $role) {
            $keep = array_filter(json_decode($role->permissions, true) ?: [], fn ($p) => ! in_array(explode('.', $p)[0], self::SECTIONS));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($keep))]);
        }
    }
};
