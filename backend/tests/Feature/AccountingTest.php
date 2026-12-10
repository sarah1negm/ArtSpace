<?php

namespace Tests\Feature;

use App\Models\ArtworkSale;
use App\Models\LedgerEntry;
use App\Models\MonthlyFinancial;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $role): User
    {
        return User::factory()->create(['username' => $role.fake()->unique()->numerify('####'), 'role' => $role]);
    }

    private function staff(int $baseMinor = 100000): StaffMember
    {
        return StaffMember::create(['name' => 'Layla', 'role' => 'Teacher', 'title' => 'Painting', 'base_salary_minor' => $baseMinor]);
    }

    private function sale(User $seller, int $priceMinor, string $soldOn = '2026-12-05', ?string $paidOn = null): ArtworkSale
    {
        return ArtworkSale::create([
            'user_id' => $seller->id, 'artwork_title' => 'Piece '.$priceMinor, 'price_minor' => $priceMinor,
            'sold_on' => $soldOn, 'paid_on' => $paidOn,
        ]);
    }

    public function test_accounting_routes_need_an_accountant_or_admin_session(): void
    {
        $reads = ['dashboard', 'payroll', 'payroll/reports', 'payouts', 'budget'];
        foreach ($reads as $path) {
            $this->getJson('/api/accounting/'.$path)->assertUnauthorized();
        }
        $this->actingAs($this->account('student'));
        foreach ($reads as $path) {
            $this->getJson('/api/accounting/'.$path)->assertForbidden();
        }
        $this->postJson('/api/accounting/payouts/process')->assertForbidden();
        $this->postJson('/api/accounting/payroll/staff', [])->assertForbidden();

        foreach (['accountant', 'admin'] as $role) {
            $this->actingAs($this->account($role));
            foreach ($reads as $path) {
                $this->getJson('/api/accounting/'.$path)->assertOk();
            }
        }
    }

    public function test_net_salary_is_base_plus_allowances_minus_deductions(): void
    {
        $this->actingAs($this->account('accountant'));

        $id = $this->postJson('/api/accounting/payroll/staff', [
            'name' => '  Nadia Samir ', 'role' => 'Teacher', 'title' => 'Drawing', 'baseSalary' => 12500.5,
        ])->assertCreated()->assertJsonPath('name', 'Nadia Samir')->assertJsonPath('netSalary', 12500.5)->json('id');

        $this->postJson("/api/accounting/payroll/staff/$id/adjustments", ['kind' => 'allowance', 'label' => 'Transport', 'amount' => 500])
            ->assertCreated()->assertJsonPath('netSalary', 13000.5);
        $deduction = $this->postJson("/api/accounting/payroll/staff/$id/adjustments", ['kind' => 'deduction', 'label' => 'Tax', 'amount' => 1250.25])
            ->assertCreated()->assertJsonPath('totalDeductions', 1250.25)->assertJsonPath('netSalary', 11750.25)
            ->json('deductions.0.id');

        $this->patchJson("/api/accounting/payroll/staff/$id", ['baseSalary' => 15000])
            ->assertOk()->assertJsonPath('netSalary', 14249.75);
        $this->patchJson("/api/accounting/payroll/adjustments/$deduction", ['amount' => 1000])
            ->assertOk()->assertJsonPath('netSalary', 14500);
        $this->getJson('/api/accounting/payroll')->assertOk()
            ->assertJsonPath('totalPayroll', 14500)->assertJsonPath('staff.0.allowances.0.label', 'Transport');
        $this->assertDatabaseHas('staff_members', ['id' => $id, 'base_salary_minor' => 1500000]);

        $this->deleteJson("/api/accounting/payroll/adjustments/$deduction")->assertNoContent();
        $this->getJson('/api/accounting/payroll')->assertJsonPath('staff.0.netSalary', 15500);
        $this->deleteJson("/api/accounting/payroll/staff/$id")->assertNoContent();
        $this->getJson('/api/accounting/payroll')->assertJsonPath('staff', []);
    }

    public function test_payroll_rejects_bad_input_and_negative_net_salary(): void
    {
        $this->actingAs($this->account('accountant'));
        $staff = $this->staff(100000);

        $this->postJson('/api/accounting/payroll/staff', ['name' => '', 'role' => 'Boss', 'baseSalary' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'role', 'title', 'baseSalary']);
        $this->postJson("/api/accounting/payroll/staff/{$staff->id}/adjustments", ['kind' => 'deduction', 'label' => 'Fine', 'amount' => 1000.01])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson("/api/accounting/payroll/staff/{$staff->id}/adjustments", ['kind' => 'bonus', 'label' => 'x', 'amount' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['kind', 'amount']);
        $this->postJson("/api/accounting/payroll/staff/{$staff->id}/adjustments", ['kind' => 'deduction', 'label' => 'Loan', 'amount' => 600])->assertCreated();
        $this->patchJson("/api/accounting/payroll/staff/{$staff->id}", ['baseSalary' => 500])
            ->assertUnprocessable()->assertJsonValidationErrors('baseSalary');
        $this->assertDatabaseHas('staff_members', ['id' => $staff->id, 'base_salary_minor' => 100000]);
        $this->assertDatabaseCount('staff_adjustments', 1);

        $this->patchJson('/api/accounting/payroll/staff/999', ['baseSalary' => 1])->assertNotFound();
        $this->deleteJson('/api/accounting/payroll/staff/999')->assertNotFound();
        $this->deleteJson('/api/accounting/payroll/adjustments/999')->assertNotFound();
    }

    public function test_monthly_salary_report_is_saved_as_json_and_regenerating_replaces_it(): void
    {
        $this->actingAs($admin = $this->account('admin'));
        $staff = $this->staff(200000);
        $staff->adjustments()->create(['kind' => 'allowance', 'label' => 'Transport', 'amount_minor' => 50000]);
        $staff->adjustments()->create(['kind' => 'deduction', 'label' => 'Tax', 'amount_minor' => 20000]);

        $first = $this->postJson('/api/accounting/payroll/reports', ['month' => '2026-11'])->assertCreated()
            ->assertJsonPath('month', '2026-11')->assertJsonPath('currency', 'EGP')->assertJsonPath('generatedOn', '2026-12-10')
            ->assertJsonPath('totals.baseSalary', 2000)->assertJsonPath('totals.allowances', 500)
            ->assertJsonPath('totals.deductions', 200)->assertJsonPath('totals.netSalary', 2300)
            ->assertJsonPath('employees.0.netSalary', 2300)->json();
        $this->assertDatabaseHas('payroll_reports', ['month' => '2026-11', 'generated_by' => $admin->id]);

        $this->getJson('/api/accounting/payroll/reports/2026-11')->assertOk()->assertExactJson($first);
        $staff->update(['base_salary_minor' => 300000]);
        $this->postJson('/api/accounting/payroll/reports', ['month' => '2026-11'])->assertOk()->assertJsonPath('totals.netSalary', 3300);
        $this->assertDatabaseCount('payroll_reports', 1);
        $this->getJson('/api/accounting/payroll/reports')->assertOk()
            ->assertJsonPath('0.month', '2026-11')->assertJsonPath('0.netSalary', 3300);

        $this->postJson('/api/accounting/payroll/reports', ['month' => '2027-01'])->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->postJson('/api/accounting/payroll/reports', ['month' => '2026-13'])->assertUnprocessable();
        $this->postJson('/api/accounting/payroll/reports', [])->assertUnprocessable();
        $this->getJson('/api/accounting/payroll/reports/2026-10')->assertNotFound();
    }

    public function test_commission_uses_the_shared_integer_contract_and_payouts_are_idempotent(): void
    {
        $this->actingAs($this->account('accountant'));
        $one = User::factory()->create(['name' => 'Seller One', 'username' => 'sellerone', 'role' => 'student']);
        $two = User::factory()->create(['name' => 'Seller Two', 'username' => 'sellertwo', 'role' => 'student']);
        $small = $this->sale($one, 150);                  // 15% of 1.50 EGP is 0.225: the contract rounds to 0.23
        $big = $this->sale($one, 120000);
        $this->sale($two, 80000, '2026-12-01', '2026-12-02');

        $this->getJson('/api/accounting/payouts')->assertOk()
            ->assertJsonPath('commissionRate', 0.15)
            ->assertJsonPath('totalCommission', 300.23)
            ->assertJsonPath('pendingTotal', 1021.27)
            ->assertJsonCount(3, 'sales')->assertJsonCount(2, 'sellers');
        $this->getJson('/api/accounting/payouts')->assertJsonFragment([
            'id' => (string) $small->id, 'commission' => 0.23, 'earnings' => 1.27, 'status' => 'Pending', 'paidOn' => null,
        ]);

        $this->postJson("/api/accounting/payouts/{$big->id}/pay")->assertOk()
            ->assertJsonPath('changed', true)->assertJsonPath('payout.status', 'Paid')->assertJsonPath('payout.paidOn', '2026-12-10');
        $this->postJson("/api/accounting/payouts/{$big->id}/pay")->assertOk()->assertJsonPath('changed', false);
        $this->assertSame('2026-12-10', $big->fresh()->paid_on);
        $this->postJson('/api/accounting/payouts/9999/pay')->assertNotFound();

        $this->postJson('/api/accounting/payouts/process', ['sellerId' => $two->id])->assertOk()->assertJsonPath('processed', 0);
        $this->postJson('/api/accounting/payouts/process', ['sellerId' => 99999])->assertUnprocessable();
        $this->postJson('/api/accounting/payouts/process', ['sellerId' => $one->id])->assertOk()
            ->assertJsonPath('processed', 1)->assertJsonPath('pendingTotal', 0);
        $this->postJson('/api/accounting/payouts/process')->assertOk()->assertJsonPath('processed', 0);
        $this->assertNull(ArtworkSale::whereNull('paid_on')->first());
    }

    public function test_department_budget_calculates_profit_and_manages_entries(): void
    {
        $this->actingAs($this->account('accountant'));
        $seller = $this->account('student');
        $this->sale($seller, 100000, '2026-12-05');       // commission EGP 150.00
        $this->sale($seller, 50000, '2026-09-20');        // commission EGP 75.00, outside December

        $income = $this->postJson('/api/accounting/budget/entries', ['month' => '2026-12', 'type' => 'income', 'label' => 'Opening night', 'amount' => 100])
            ->assertCreated()->assertJsonPath('amount', 100)->json('id');
        $expense = $this->postJson('/api/accounting/budget/entries', ['month' => '2026-12', 'type' => 'expense', 'label' => ' Frames ', 'amount' => 40.5])
            ->assertCreated()->assertJsonPath('label', 'Frames')->json('id');

        $december = fn () => collect($this->getJson('/api/accounting/budget')->assertOk()->json('months'))->firstWhere('month', '2026-12');
        $this->assertEquals(['gross' => 1000, 'commission' => 150, 'otherIncome' => 100, 'income' => 250, 'expenses' => 40.5, 'profit' => 209.5],
            collect($december())->except('month')->all());
        $this->getJson('/api/accounting/budget')->assertJsonPath('totals.commission', 225)
            ->assertJsonPath('totals.profit', 225 + 100 - 40.5)->assertJsonCount(2, 'entries');

        $this->patchJson("/api/accounting/budget/entries/$expense", ['amount' => 50])->assertOk()->assertJsonPath('amount', 50);
        $this->assertEquals(200, $december()['profit']);
        $this->deleteJson("/api/accounting/budget/entries/$income")->assertNoContent();
        $this->assertEquals(100, $december()['profit']);

        $this->postJson('/api/accounting/budget/entries', ['month' => '2020-01', 'type' => 'income', 'label' => 'Old', 'amount' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->postJson('/api/accounting/budget/entries', ['month' => '2026-12', 'type' => 'gift', 'label' => '', 'amount' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'label', 'amount']);
        $this->patchJson('/api/accounting/budget/entries/9999', ['amount' => 5])->assertNotFound();
        LedgerEntry::create(['department' => 'Library', 'month' => '2026-12', 'type' => 'expense', 'label' => 'Books', 'amount_minor' => 100]);
        $this->deleteJson('/api/accounting/budget/entries/'.LedgerEntry::where('department', 'Library')->value('id'))->assertNotFound();
    }

    public function test_dashboard_combines_baseline_live_student_payments_live_sales_budget_and_payroll(): void
    {
        $this->actingAs($this->account('accountant'));
        MonthlyFinancial::create(['month' => '2026-12', 'tuition_minor' => 100000, 'studio_minor' => 20000, 'operating_minor' => 30000]);
        $this->staff(100000);
        LedgerEntry::create(['department' => 'Gallery', 'month' => '2026-12', 'type' => 'expense', 'label' => 'Hosting', 'amount_minor' => 4000]);
        $seller = $this->account('student');
        $this->sale($seller, 100000, '2026-12-03');       // commission 15000, payout still pending

        $now = now();
        $fee = DB::table('student_fees')->insertGetId([
            'user_id' => $seller->id, 'label' => 'Drawing', 'type' => 'Course', 'amount_minor' => 50000,
            'due_date' => '2026-12-31', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $invoice = DB::table('invoices')->insertGetId([
            'student_fee_id' => $fee, 'amount_minor' => 50000, 'issued_on' => '2026-12-01', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('invoice_payments')->insert([
            'invoice_id' => $invoice, 'amount_minor' => 50000, 'paid_on' => '2026-12-04', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $response = $this->getJson('/api/accounting/dashboard')->assertOk()->assertJsonCount(6, 'months')
            ->assertJsonPath('months.0.month', '2026-07')->assertJsonPath('months.5.month', '2026-12');
        $december = $response->json('months.5');
        // income: 1000 + 500 live tuition + 200 studio + 150 commission; expenses: 1000 payroll + 300 operating + 40 gallery
        $this->assertEquals(['tuition' => 1500, 'studio' => 200, 'gallery' => 150, 'income' => 1850, 'payroll' => 1000,
            'operating' => 300, 'galleryExpenses' => 40, 'expenses' => 1340, 'net' => 510], collect($december)->except('month')->all());
        // The other five months have no baseline, so each only carries today's 1000 payroll as an expense.
        $response->assertJsonPath('totals.income', 1850)->assertJsonPath('totals.expenses', 6340)
            ->assertJsonPath('totals.net', -4490)->assertJsonPath('gallery.commission', 150)
            ->assertJsonPath('pendingPayouts', 850)->assertJsonPath('totalPayroll', 1000);
        // Pending payout: 1000 sale price - 150 commission = 850.

        // A saved payroll report for the month replaces today's payroll in that month's expenses.
        $this->postJson('/api/accounting/payroll/reports', ['month' => '2026-12'])->assertCreated();
        $this->staff(500000);
        $this->assertEquals(1000, $this->getJson('/api/accounting/dashboard')->json('months.5.payroll'));
        $this->assertEquals(6000, $this->getJson('/api/accounting/dashboard')->json('months.4.payroll'));
    }
}
