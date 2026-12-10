<?php

namespace App\Http\Controllers;

use App\Services\AccountingLedger;

class AccountingDashboardController extends Controller
{
    public function __invoke(AccountingLedger $ledger): array
    {
        return $ledger->dashboard();
    }
}
