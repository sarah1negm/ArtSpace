<?php

namespace Database\Seeders;

use App\Models\LedgerEntry;
use App\Models\MonthlyFinancial;
use App\Models\StaffMember;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Local demo data for Accounting: staff with allowances and deductions, historical school
 * figures for the last six months, and Gallery department entries. Safe to run repeatedly.
 * Seller payouts need sales: run StudentDemoSeeder (and checkout in the Marketplace) for those.
 */
class AccountingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Accounting demo data is available only in local and testing environments.');
        }

        DB::transaction(function () {
            $staff = [
                ['Layla Hassan', 'Teacher', 'Painting', 1400000, [['allowance', 'Transport', 50000], ['allowance', 'Materials', 40000], ['deduction', 'Income tax', 140000], ['deduction', 'Insurance', 45000]]],
                ['Omar Farouk', 'Teacher', 'Printmaking', 1300000, [['allowance', 'Transport', 50000], ['deduction', 'Income tax', 130000], ['deduction', 'Insurance', 42000]]],
                ['Nadia Samir', 'Teacher', 'Drawing', 1250000, [['allowance', 'Transport', 50000], ['deduction', 'Income tax', 125000], ['deduction', 'Insurance', 40000]]],
                ['Karim Adel', 'Teacher', 'Sculpture', 1200000, [['allowance', 'Studio hazard', 60000], ['deduction', 'Income tax', 120000], ['deduction', 'Insurance', 39000]]],
                ['Mona Said', 'Staff', 'Administrator', 900000, [['allowance', 'Transport', 40000], ['deduction', 'Income tax', 80000], ['deduction', 'Insurance', 30000]]],
                ['Youssef Ali', 'Staff', 'Studio technician', 750000, [['allowance', 'Overtime', 35000], ['deduction', 'Income tax', 60000], ['deduction', 'Insurance', 26000]]],
            ];
            foreach ($staff as [$name, $role, $title, $base, $adjustments]) {
                $member = StaffMember::firstOrCreate(
                    ['name' => $name],
                    ['role' => $role, 'title' => $title, 'base_salary_minor' => $base],
                );
                if ($member->wasRecentlyCreated) {
                    foreach ($adjustments as [$kind, $label, $amount]) {
                        $member->adjustments()->create(['kind' => $kind, 'label' => $label, 'amount_minor' => $amount]);
                    }
                }
            }

            // [tuition, studio, operating] in piasters, newest month first.
            $history = [
                [5500000, 1100000, 2250000], [5800000, 1150000, 2250000], [6100000, 1200000, 2200000],
                [3600000, 800000, 2050000], [3800000, 850000, 2050000], [4200000, 900000, 2100000],
            ];
            foreach ($history as $back => [$tuition, $studio, $operating]) {
                $month = now()->startOfMonth()->subMonths($back)->format('Y-m');
                MonthlyFinancial::firstOrCreate(
                    ['month' => $month],
                    ['tuition_minor' => $tuition, 'studio_minor' => $studio, 'operating_minor' => $operating],
                );
                foreach ([['Hosting & payment fees', 80000], ['Curation & photography', 100000 + (5 - $back) * 15000]] as [$label, $amount]) {
                    LedgerEntry::firstOrCreate(
                        ['department' => 'Gallery', 'month' => $month, 'type' => 'expense', 'label' => $label],
                        ['amount_minor' => $amount],
                    );
                }
            }
        });
    }
}
