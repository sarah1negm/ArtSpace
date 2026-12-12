<?php

namespace App\Http\Controllers;

use App\Models\PayrollReport;
use App\Models\StaffAdjustment;
use App\Models\StaffMember;
use App\Services\AccountingLedger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountingPayrollController extends Controller
{
    public function __construct(private readonly AccountingLedger $ledger) {}

    public function index(): array
    {
        return $this->ledger->payroll();
    }

    public function storeStaff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in(['Teacher', 'Staff'])],
            'title' => ['required', 'string', 'max:120'],
            'baseSalary' => $this->money(0),
        ]);
        $staff = StaffMember::create([
            'name' => trim($data['name']),
            'role' => $data['role'],
            'title' => trim($data['title']),
            'base_salary_minor' => AccountingLedger::toMinor($data['baseSalary']),
        ]);

        return response()->json(AccountingLedger::line($staff->load('adjustments')), 201);
    }

    public function updateStaff(Request $request, int $id): array
    {
        $staff = StaffMember::findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'role' => ['sometimes', 'required', Rule::in(['Teacher', 'Staff'])],
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'baseSalary' => ['sometimes', ...$this->money(0)],
        ]);

        $this->guarded($staff, function () use ($staff, $data) {
            $staff->fill(array_filter([
                'name' => isset($data['name']) ? trim($data['name']) : null,
                'role' => $data['role'] ?? null,
                'title' => isset($data['title']) ? trim($data['title']) : null,
                'base_salary_minor' => isset($data['baseSalary']) ? AccountingLedger::toMinor($data['baseSalary']) : null,
            ], fn ($value) => $value !== null))->save();
        }, 'baseSalary');

        return $this->staffLine($staff->id);
    }

    public function destroyStaff(int $id): Response
    {
        StaffMember::findOrFail($id)->delete();

        return response()->noContent();
    }

    public function storeAdjustment(Request $request, int $staffId): JsonResponse
    {
        $staff = StaffMember::findOrFail($staffId);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['allowance', 'deduction'])],
            'label' => ['required', 'string', 'max:120'],
            'amount' => $this->money(0.01),
        ]);

        $this->guarded($staff, fn () => StaffAdjustment::create([
            'staff_member_id' => $staff->id,
            'kind' => $data['kind'],
            'label' => trim($data['label']),
            'amount_minor' => AccountingLedger::toMinor($data['amount']),
        ]));

        return response()->json($this->staffLine($staff->id), 201);
    }

    public function updateAdjustment(Request $request, int $id): array
    {
        $adjustment = StaffAdjustment::findOrFail($id);
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:120'],
            'amount' => ['sometimes', ...$this->money(0.01)],
        ]);

        $this->guarded($adjustment->staff, function () use ($adjustment, $data) {
            if (isset($data['label'])) {
                $adjustment->label = trim($data['label']);
            }
            if (isset($data['amount'])) {
                $adjustment->amount_minor = AccountingLedger::toMinor($data['amount']);
            }
            $adjustment->save();
        });

        return $this->staffLine($adjustment->staff_member_id);
    }

    public function destroyAdjustment(int $id): Response
    {
        $adjustment = StaffAdjustment::findOrFail($id);
        $this->guarded($adjustment->staff, fn () => $adjustment->delete());

        return response()->noContent();
    }

    // ---------------------------------------------------------------- monthly JSON reports

    public function reports(): array
    {
        return PayrollReport::orderByDesc('month')->get()->map(fn (PayrollReport $r) => [
            'month' => $r->month,
            'generatedOn' => $r->generated_on,
            'netSalary' => $r->report['totals']['netSalary'] ?? 0,
        ])->all();
    }

    /** Generates (or regenerates) the saved salary report for a month. */
    public function storeReport(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', function ($attribute, $value, $fail) {
                if ($value > now()->format('Y-m')) {
                    $fail('A salary report cannot be generated for a future month.');
                }
            }],
        ]);
        $record = PayrollReport::updateOrCreate(
            ['month' => $data['month']],
            [
                'generated_on' => today()->toDateString(),
                'generated_by' => $request->user()->id,
                'report' => $this->ledger->report($data['month']),
            ],
        );

        return response()->json($record->report, $record->wasRecentlyCreated ? 201 : 200);
    }

    public function showReport(string $month): array
    {
        return PayrollReport::where('month', $month)->firstOrFail()->report;
    }

    // ---------------------------------------------------------------- helpers

    /** @return list<mixed> */
    private function money(float $min): array
    {
        return ['required', 'numeric', 'min:'.$min, 'max:1000000', 'decimal:0,2'];
    }

    private function staffLine(int $id): array
    {
        return AccountingLedger::line(StaffMember::with('adjustments')->findOrFail($id));
    }

    /** Runs a change and rolls it back if it would leave the net salary below zero. */
    private function guarded(StaffMember $staff, Closure $change, string $field = 'amount'): void
    {
        DB::transaction(function () use ($staff, $change, $field) {
            $change();
            if (StaffMember::with('adjustments')->findOrFail($staff->id)->netMinor() < 0) {
                throw ValidationException::withMessages([
                    $field => 'This change would make the net salary negative.',
                ]);
            }
        });
    }
}
