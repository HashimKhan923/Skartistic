<?php

use App\Models\Document;
use App\Support\Finance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money accounts, system accounts and income and expense categories are all accounts of one ledger
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique();
            $table->string('name', 120);
            $table->string('group', 12)->index();
            $table->string('kind', 12)->nullable()->index();
            $table->foreignId('parent_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('currency', 3)->nullable();
            $table->string('number', 60)->nullable();
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('business_name')->nullable();
            $table->string('type', 20)->default('vendor');
            $table->string('contact_person')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->text('services')->nullable();
            $table->text('agreement')->nullable();
            $table->string('status', 12)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('compliance_items', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('category', 20)->index();
            $table->string('authority', 120)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('period', 60)->nullable();
            $table->date('due_date')->nullable()->index();
            $table->string('status', 20)->default('upcoming')->index();
            $table->string('repeat_every', 12)->nullable();
            $table->string('currency', 3)->default('PKR');
            $table->decimal('amount', 15, 2)->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('previous_id')->nullable()->unique()->constrained('compliance_items')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10)->default('expense')->index();
            $table->string('state', 10)->default('confirmed')->index();
            $table->string('title');
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('compliance_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pay_type', 12)->nullable();
            $table->string('currency', 3)->default('PKR');
            $table->decimal('amount', 15, 2);
            $table->decimal('deduction', 15, 2)->default(0);
            $table->string('deduction_type', 10)->nullable();
            $table->decimal('paid', 15, 2)->default(0);
            $table->date('date')->index();
            $table->date('due_date')->nullable()->index();
            $table->string('reference', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('repeat_every', 12)->nullable()->index();
            $table->date('repeat_until')->nullable();
            $table->foreignId('series_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['series_id', 'date']); // one bill per period, however often the job runs
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10)->index(); // receipt, refund, out
            $table->string('request_key', 80)->nullable()->unique();
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('refund_of')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('currency', 3);
            $table->decimal('amount', 15, 2);
            $table->decimal('withheld', 15, 2)->default(0);
            $table->decimal('account_amount', 15, 2);
            $table->date('date')->index();
            $table->string('method', 20)->default('bank');
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('voided_at')->nullable()->index();
            $table->string('void_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12); // credit, debit, write_off
            $table->decimal('amount', 15, 2);
            $table->date('date');
            $table->string('reason');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 60)->nullable();
            $table->string('serial', 120)->nullable();
            $table->string('currency', 3)->default('PKR');
            $table->decimal('price', 15, 2);
            $table->date('purchased_on');
            $table->foreignId('expense_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('condition', 12)->default('good');
            $table->date('warranty_until')->nullable();
            $table->unsignedSmallInteger('life_months')->nullable();
            $table->decimal('salvage', 15, 2)->default(0);
            $table->date('disposed_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('asset_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('note', 500);
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->date('statement_date');
            $table->decimal('statement_balance', 15, 2);
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // document_id has no foreign key: the entry must outlive a deleted invoice
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 120)->nullable()->unique();
            $table->date('date')->index();
            $table->string('type', 20)->index();
            $table->string('description');
            $table->string('method', 20)->nullable();
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('document_id')->nullable()->index();
            $table->foreignId('expense_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('fixed_asset_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->string('fingerprint', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('currency', 3);
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->foreignId('reconciliation_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['account_id', 'currency']);
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->date('month')->nullable()->index(); // empty: the whole project
            $table->foreignId('account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('currency', 3)->default('PKR');
            $table->decimal('amount', 15, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->decimal('received', 15, 2)->default(0);
            $table->decimal('adjusted', 15, 2)->default(0);
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('contract_value', 15, 2)->nullable();
            $table->string('contract_currency', 3)->default('PKR');
        });

        foreach (config('finance.accounts') as $group => $accounts) {
            foreach ($accounts as $key => $name) {
                DB::table('ledger_accounts')->insert(['key' => $key, 'name' => $name, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->extendFinanceRole();
        if (Document::where('type', 'invoice')->exists()) {
            Finance::adoptExistingInvoices();
        }
    }

    private function extendFinanceRole(): void
    {
        $role = DB::table('roles')->where('name', 'Finance')->first();
        if ($role) {
            $permissions = array_values(array_unique(array_merge(json_decode($role->permissions, true) ?: [], config('access.starter_roles.Finance.permissions'))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['contract_value', 'contract_currency']));
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn(['received', 'adjusted']));
        foreach (['budgets', 'journal_lines', 'journal_entries', 'reconciliations', 'asset_logs', 'fixed_assets', 'invoice_adjustments', 'payment_allocations', 'payments', 'expenses', 'compliance_items', 'vendors', 'ledger_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
