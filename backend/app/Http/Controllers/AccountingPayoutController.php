<?php

namespace App\Http\Controllers;

use App\Models\ArtworkSale;
use App\Services\AccountingLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountingPayoutController extends Controller
{
    public function __construct(private readonly AccountingLedger $ledger) {}

    public function index(): array
    {
        return $this->ledger->payouts();
    }

    /** Simulated payout for one sale. Safe to repeat: an already paid sale is left unchanged. */
    public function pay(int $id): array
    {
        $changed = DB::transaction(function () use ($id) {
            $sale = ArtworkSale::lockForUpdate()->findOrFail($id);
            if ($sale->paid_on !== null) {
                return false;
            }
            $sale->paid_on = today()->toDateString();
            $sale->save();

            return true;
        });

        return [
            'changed' => $changed,
            'payout' => $this->ledger->mapSale($this->ledger->payoutRows($id)->first()),
        ];
    }

    /** Simulated payout for every pending sale, or only one seller's pending sales. */
    public function process(Request $request): array
    {
        $data = $request->validate(['sellerId' => ['nullable', 'integer', 'exists:users,id']]);
        $sellerId = $data['sellerId'] ?? null;

        $processed = DB::transaction(fn () => ArtworkSale::whereNull('paid_on')
            ->when($sellerId !== null, fn ($query) => $query->where('user_id', $sellerId))
            ->update(['paid_on' => today()->toDateString()]));

        return ['processed' => $processed, 'pendingTotal' => $this->ledger->payouts()['pendingTotal']];
    }
}
