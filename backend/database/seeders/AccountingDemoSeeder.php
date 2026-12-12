<?php

namespace Database\Seeders;

use App\Models\AccountingAdjustment;
use App\Models\AccountingLedgerEntry;
use App\Models\AccountingMonthlyBase;
use App\Models\AccountingStaffMember;
use Illuminate\Database\Seeder;
use RuntimeException;

class AccountingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Accounting demo data is available only in local and testing environments.');
        }

        $staff = [
            ['Layla Hassan', 'Teacher', 'Painting', 1400000, [['Transport', 50000], ['Materials', 40000]], [['Income tax', 140000], ['Insurance', 45000]]],
            ['Omar Farouk', 'Teacher', 'Printmaking', 1300000, [['Transport', 50000]], [['Income tax', 130000], ['Insurance', 42000]]],
            ['Nadia Samir', 'Teacher', 'Drawing', 1250000, [['Transport', 50000]], [['Income tax', 125000], ['Insurance', 40000]]],
            ['Karim Adel', 'Teacher', 'Sculpture', 1200000, [['Studio hazard', 60000]], [['Income tax', 120000], ['Insurance', 39000]]],
            ['Mona Said', 'Staff', 'Administrator', 900000, [['Transport', 40000]], [['Income tax', 80000], ['Insurance', 30000]]],
            ['Youssef Ali', 'Staff', 'Studio technician', 750000, [['Overtime', 35000]], [['Income tax', 60000], ['Insurance', 26000]]],
        ];

        foreach ($staff as [$name, $role, $title, $salary, $allowances, $deductions]) {
            $member = AccountingStaffMember::firstOrCreate(
                ['name' => $name],
                ['staff_role' => $role, 'title' => $title, 'base_salary_minor' => $salary],
            );
            foreach ([['allowances', $allowances], ['deductions', $deductions]] as [$kind, $items]) {
                foreach ($items as [$label, $amount]) {
                    AccountingAdjustment::firstOrCreate(
                        ['staff_member_id' => $member->id, 'kind' => $kind, 'label' => $label],
                        ['amount_minor' => $amount],
                    );
                }
            }
        }

        $months = [
            ['2026-06', 4200000, 900000, 600000, 2100000],
            ['2026-07', 3800000, 850000, 750000, 2050000],
            ['2026-08', 3600000, 800000, 520000, 2050000],
            ['2026-09', 6100000, 1200000, 980000, 2200000],
            ['2026-10', 5800000, 1150000, 1240000, 2250000],
            ['2026-11', 5500000, 1100000, 1560000, 2250000],
        ];
        foreach ($months as [$month, $tuition, $studio, $gross, $operating]) {
            AccountingMonthlyBase::firstOrCreate(['month' => $month], [
                'tuition_minor' => $tuition,
                'studio_minor' => $studio,
                'gallery_gross_minor' => $gross,
                'operating_minor' => $operating,
            ]);

            AccountingLedgerEntry::firstOrCreate(
                ['month' => $month, 'type' => 'expense', 'label' => 'Hosting & payment fees'],
                ['amount_minor' => 80000],
            );
            AccountingLedgerEntry::firstOrCreate(
                ['month' => $month, 'type' => 'expense', 'label' => 'Curation & photography'],
                ['amount_minor' => 100000 + (array_search($month, array_column($months, 0), true) * 15000)],
            );
            if ($month === '2026-09') {
                AccountingLedgerEntry::firstOrCreate(
                    ['month' => $month, 'type' => 'income', 'label' => 'Gallery opening tickets'],
                    ['amount_minor' => 150000],
                );
            }
        }
    }
}
