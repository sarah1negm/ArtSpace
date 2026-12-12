<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Teachers and staff paid by the school. Money is stored as integer piasters.
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('role', ['Teacher', 'Staff']);
            $table->string('title');
            $table->unsignedInteger('base_salary_minor');
            $table->timestamps();
        });

        Schema::create('staff_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->enum('kind', ['allowance', 'deduction']);
            $table->string('label');
            $table->unsignedInteger('amount_minor');
            $table->timestamps();
        });

        // One saved JSON salary report per month; generating the month again replaces it.
        Schema::create('payroll_reports', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique();
            $table->date('generated_on');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('report');
            $table->timestamps();
        });

        // Department income and expense entries (Gallery today; the column keeps other departments possible).
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->string('department', 40)->default('Gallery');
            $table->string('month', 7);
            $table->enum('type', ['income', 'expense']);
            $table->string('label');
            $table->unsignedInteger('amount_minor');
            $table->timestamps();
            $table->index(['department', 'month']);
        });

        // Historical school figures that have no live source yet. Live student payments
        // (invoice_payments) and live Gallery sales (artwork_sales) are added on top of these.
        Schema::create('monthly_financials', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique();
            $table->unsignedInteger('tuition_minor')->default(0);
            $table->unsignedInteger('studio_minor')->default(0);
            $table->unsignedInteger('operating_minor')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['monthly_financials', 'ledger_entries', 'payroll_reports', 'staff_adjustments', 'staff_members'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
