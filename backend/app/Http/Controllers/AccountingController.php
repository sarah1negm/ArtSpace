<?php

namespace App\Http\Controllers;

use App\Models\AccountingAdjustment;
use App\Models\AccountingLedgerEntry;
use App\Models\AccountingMonthlyBase;
use App\Models\AccountingStaffMember;
use App\Models\ArtworkSale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountingController extends Controller
{
    public function index(): array
    {
        $staff = AccountingStaffMember::with('adjustments')->orderBy('name')->get()
            ->map(fn (AccountingStaffMember $member) => [
                'id' => (string) $member->id,
                'name' => $member->name,
                'role' => $member->staff_role,
                'title' => $member->title,
                'baseSalary' => $member->base_salary_minor / 100,
                'allowances' => $member->adjustments->where('kind', 'allowances')->values()
                    ->map(fn (AccountingAdjustment $item) => $this->adjustmentData($item))->all(),
                'deductions' => $member->adjustments->where('kind', 'deductions')->values()
                    ->map(fn (AccountingAdjustment $item) => $this->adjustmentData($item))->all(),
            ])->all();

        $sales = ArtworkSale::with('seller')->orderBy('sold_on')->orderBy('id')->get()
            ->map(fn (ArtworkSale $sale) => [
                'id' => (string) $sale->id,
                'studentName' => $sale->seller->name,
                'artworkTitle' => $sale->artwork_title,
                'soldOn' => $sale->sold_on,
                'price' => $sale->price_minor / 100,
                'commissionRate' => config('artspace.commission_percent', 15) / 100,
                'commissionMinor' => intdiv(
                    $sale->price_minor * (int) config('artspace.commission_percent', 15) + 50,
                    100,
                ),
            ])->all();

        $paid = ArtworkSale::whereNotNull('paid_on')->pluck('paid_on', 'id')
            ->map(fn ($date) => (string) $date)->all();

        return [
            'staff' => $staff,
            'ledger' => AccountingLedgerEntry::orderByDesc('month')->orderBy('created_at')->get()
                ->map(fn (AccountingLedgerEntry $entry) => [
                    'id' => (string) $entry->id,
                    'month' => $entry->month,
                    'type' => $entry->type,
                    'label' => $entry->label,
                    'amount' => $entry->amount_minor / 100,
                ])->all(),
            'paid' => (object) $paid,
            'sales' => $sales,
            'monthlyBase' => AccountingMonthlyBase::orderBy('month')->get()->map(fn (AccountingMonthlyBase $row) => [
                'month' => $row->month,
                'tuition' => $row->tuition_minor / 100,
                'studio' => $row->studio_minor / 100,
                'galleryGross' => $row->gallery_gross_minor / 100,
                'operating' => $row->operating_minor / 100,
            ])->all(),
        ];
    }

    public function updateStaff(Request $request, string $id): array
    {
        $data = $request->validate([
            'baseSalary' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'],
        ]);
        $staff = AccountingStaffMember::findOrFail($id);
        $staff->base_salary_minor = (int) round((float) $data['baseSalary'] * 100);
        $staff->save();

        return $this->index();
    }

    public function addAdjustment(Request $request, string $id): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['allowances', 'deductions'])],
            'label' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:10000000'],
        ]);
        $staff = AccountingStaffMember::findOrFail($id);
        $staff->adjustments()->create([
            'kind' => $data['kind'],
            'label' => trim($data['label']),
            'amount_minor' => (int) round((float) $data['amount'] * 100),
        ]);

        return $this->index();
    }

    public function removeAdjustment(string $staffId, string $adjustmentId): array
    {
        AccountingAdjustment::where('staff_member_id', $staffId)->findOrFail($adjustmentId)->delete();

        return $this->index();
    }

    public function addLedgerEntry(Request $request): array
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::in(['income', 'expense'])],
            'label' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:10000000'],
        ]);
        AccountingLedgerEntry::create([
            'month' => $data['month'],
            'type' => $data['type'],
            'label' => trim($data['label']),
            'amount_minor' => (int) round((float) $data['amount'] * 100),
        ]);

        return $this->index();
    }

    public function removeLedgerEntry(string $id): array
    {
        AccountingLedgerEntry::findOrFail($id)->delete();

        return $this->index();
    }

    public function processPayouts(Request $request): array
    {
        $data = $request->validate([
            'saleIds' => ['required', 'array', 'min:1', 'max:100'],
            'saleIds.*' => ['required', 'integer', 'distinct', 'exists:artwork_sales,id'],
        ]);

        DB::transaction(function () use ($data) {
            $sales = ArtworkSale::whereIn('id', $data['saleIds'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($sales->count() === count($data['saleIds']), 404);
            foreach ($sales as $sale) {
                if (! $sale->paid_on) {
                    $sale->paid_on = today()->toDateString();
                    $sale->save();
                }
            }
        });

        return $this->index();
    }

    private function adjustmentData(AccountingAdjustment $item): array
    {
        return [
            'id' => (string) $item->id,
            'label' => $item->label,
            'amount' => $item->amount_minor / 100,
        ];
    }
}
