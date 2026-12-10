<?php

namespace App\Http\Controllers;

use App\Models\LedgerEntry;
use App\Services\AccountingLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AccountingBudgetController extends Controller
{
    public function __construct(private readonly AccountingLedger $ledger) {}

    public function index(): array
    {
        return $this->ledger->budget();
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(false));
        $entry = LedgerEntry::create([
            'department' => AccountingLedger::DEPARTMENT,
            'month' => $data['month'],
            'type' => $data['type'],
            'label' => trim($data['label']),
            'amount_minor' => AccountingLedger::toMinor($data['amount']),
        ]);

        return response()->json(AccountingLedger::entry($entry), 201);
    }

    public function update(Request $request, int $id): array
    {
        $entry = $this->find($id);
        $data = $request->validate($this->rules(true));
        $entry->fill(array_filter([
            'month' => $data['month'] ?? null,
            'type' => $data['type'] ?? null,
            'label' => isset($data['label']) ? trim($data['label']) : null,
            'amount_minor' => isset($data['amount']) ? AccountingLedger::toMinor($data['amount']) : null,
        ], fn ($value) => $value !== null))->save();

        return AccountingLedger::entry($entry);
    }

    public function destroy(int $id): Response
    {
        $this->find($id)->delete();

        return response()->noContent();
    }

    private function find(int $id): LedgerEntry
    {
        return LedgerEntry::where('department', AccountingLedger::DEPARTMENT)->findOrFail($id);
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $partial): array
    {
        $sometimes = $partial ? ['sometimes'] : [];

        return [
            'month' => [...$sometimes, 'required', 'date_format:Y-m', Rule::in($this->ledger->months())],
            'type' => [...$sometimes, 'required', Rule::in(['income', 'expense'])],
            'label' => [...$sometimes, 'required', 'string', 'max:120'],
            'amount' => [...$sometimes, 'required', 'numeric', 'min:0.01', 'max:10000000', 'decimal:0,2'],
        ];
    }
}
