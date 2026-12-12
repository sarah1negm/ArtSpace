<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->enum('staff_role', ['Teacher', 'Staff']);
            $table->string('title');
            $table->unsignedInteger('base_salary_minor');
            $table->timestamps();
        });

        Schema::create('accounting_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('staff_member_id')->constrained('accounting_staff')->cascadeOnDelete();
            $table->enum('kind', ['allowances', 'deductions']);
            $table->string('label');
            $table->unsignedInteger('amount_minor');
            $table->timestamps();
        });

        Schema::create('accounting_ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('month', 7)->index();
            $table->enum('type', ['income', 'expense']);
            $table->string('label');
            $table->unsignedInteger('amount_minor');
            $table->timestamps();
        });

        Schema::create('accounting_monthly_bases', function (Blueprint $table) {
            $table->char('month', 7)->primary();
            $table->unsignedInteger('tuition_minor');
            $table->unsignedInteger('studio_minor');
            $table->unsignedInteger('gallery_gross_minor');
            $table->unsignedInteger('operating_minor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_monthly_bases');
        Schema::dropIfExists('accounting_ledger_entries');
        Schema::dropIfExists('accounting_adjustments');
        Schema::dropIfExists('accounting_staff');
    }
};
