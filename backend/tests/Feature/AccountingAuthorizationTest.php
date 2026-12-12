<?php

namespace Tests\Feature;

use App\Models\AccountingLedgerEntry;
use App\Models\AccountingStaffMember;
use App\Models\ArtworkSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounting_api_requires_an_accountant_or_admin_session(): void
    {
        $this->getJson('/api/accounting')->assertUnauthorized();
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student)->getJson('/api/accounting')->assertForbidden();
        $this->actingAs($student)->postJson('/api/accounting/ledger', [
            'month' => '2026-12', 'type' => 'expense', 'label' => 'Frames', 'amount' => 100,
        ])->assertForbidden();
        $this->assertDatabaseCount('accounting_ledger_entries', 0);
    }

    public function test_accountants_and_admins_can_read_database_backed_accounting_data(): void
    {
        $member = AccountingStaffMember::create([
            'name' => 'Layla Hassan', 'staff_role' => 'Teacher', 'title' => 'Painting', 'base_salary_minor' => 1400000,
        ]);
        AccountingLedgerEntry::create([
            'month' => '2026-12', 'type' => 'expense', 'label' => 'Frames', 'amount_minor' => 12500,
        ]);

        foreach (['accountant', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->getJson('/api/accounting')->assertOk()
                ->assertJsonPath('staff.0.id', (string) $member->id)
                ->assertJsonPath('staff.0.baseSalary', 14000)
                ->assertJsonPath('ledger.0.amount', 125)
                ->assertJsonStructure(['monthlyBase', 'sales', 'paid']);
        }
    }

    public function test_accountant_mutations_validate_and_persist_payroll_budget_and_payouts(): void
    {
        $seller = User::factory()->create(['role' => 'student']);
        $accountant = User::factory()->create(['role' => 'accountant']);
        $member = AccountingStaffMember::create([
            'name' => 'Layla Hassan', 'staff_role' => 'Teacher', 'title' => 'Painting', 'base_salary_minor' => 1400000,
        ]);
        $sale = ArtworkSale::create([
            'user_id' => $seller->id, 'artwork_title' => 'Blue Courtyard',
            'price_minor' => 80000, 'sold_on' => '2026-12-01',
        ]);

        $this->actingAs($accountant)->patchJson('/api/accounting/staff/'.$member->id, ['baseSalary' => 15000])
            ->assertOk()->assertJsonPath('staff.0.baseSalary', 15000);
        $this->assertDatabaseHas('accounting_staff', ['id' => $member->id, 'base_salary_minor' => 1500000]);

        $this->postJson('/api/accounting/staff/'.$member->id.'/adjustments', [
            'kind' => 'allowances', 'label' => 'Transport', 'amount' => 400,
        ])->assertOk()->assertJsonPath('staff.0.allowances.0.amount', 400);
        $this->postJson('/api/accounting/staff/'.$member->id.'/adjustments', [
            'kind' => 'other', 'label' => 'Invalid', 'amount' => 1,
        ])->assertUnprocessable();

        $this->postJson('/api/accounting/ledger', [
            'month' => '2026-12', 'type' => 'expense', 'label' => 'Frames', 'amount' => 125.5,
        ])->assertOk()->assertJsonPath('ledger.0.amount', 125.5);
        $this->postJson('/api/accounting/ledger', [
            'month' => '2026-13', 'type' => 'expense', 'label' => 'Invalid month', 'amount' => 10,
        ])->assertUnprocessable();

        $this->postJson('/api/accounting/payouts/process', ['saleIds' => [(string) $sale->id]])
            ->assertOk()->assertJsonPath('paid.'.$sale->id, today()->toDateString());
        $this->assertDatabaseHas('artwork_sales', ['id' => $sale->id, 'paid_on' => today()->toDateString()]);
    }
}
