<?php

namespace App\Services;

use App\Models\ArtworkSale;
use App\Models\LedgerEntry;
use App\Models\MonthlyFinancial;
use App\Models\PayrollReport;
use App\Models\StaffAdjustment;
use App\Models\StaffMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for every accounting figure.
 *
 * All arithmetic is done in integer piasters and only converted to EGP numbers at the edge,
 * so the Angular app never has to re-calculate money with floating point.
 * Seller commission follows the shared marketplace contract: intdiv(price_minor * percent + 50, 100)
 * per sale, and Gallery income sums those per-sale commissions.
 */
class AccountingLedger
{
    /** Number of months shown on the dashboard, ending with the current month. */
    public const WINDOW = 6;

    public const DEPARTMENT = 'Gallery';

    public static function toMinor(int|float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function egp(int|float $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function commission(int $priceMinor): int
    {
        return intdiv($priceMinor * (int) config('artspace.commission_percent') + 50, 100);
    }

    /** @return list<string> e.g. ['2026-07', ..., '2026-12'] */
    public function months(): array
    {
        $start = now()->startOfMonth();

        return array_map(
            fn (int $back) => $start->copy()->subMonths($back)->format('Y-m'),
            range(self::WINDOW - 1, 0),
        );
    }

    // ---------------------------------------------------------------- payroll

    /** @return Collection<int, StaffMember> */
    public function staffRows(): Collection
    {
        return StaffMember::with('adjustments')->orderBy('id')->get();
    }

    public static function adjustment(StaffAdjustment $adjustment): array
    {
        return [
            'id' => (string) $adjustment->id,
            'label' => $adjustment->label,
            'amount' => self::egp($adjustment->amount_minor),
        ];
    }

    public static function line(StaffMember $staff): array
    {
        $allowances = $staff->adjustments->where('kind', 'allowance');
        $deductions = $staff->adjustments->where('kind', 'deduction');

        return [
            'id' => (string) $staff->id,
            'name' => $staff->name,
            'role' => $staff->role,
            'title' => $staff->title,
            'baseSalary' => self::egp($staff->base_salary_minor),
            'allowances' => $allowances->map(fn ($a) => self::adjustment($a))->values()->all(),
            'totalAllowances' => self::egp((int) $allowances->sum('amount_minor')),
            'deductions' => $deductions->map(fn ($a) => self::adjustment($a))->values()->all(),
            'totalDeductions' => self::egp((int) $deductions->sum('amount_minor')),
            'netSalary' => self::egp($staff->netMinor()),
        ];
    }

    public function payroll(): array
    {
        $rows = $this->staffRows();

        return [
            'staff' => $rows->map(fn ($s) => self::line($s))->values()->all(),
            'totalPayroll' => self::egp($this->netTotalMinor($rows)),
        ];
    }

    private function netTotalMinor(Collection $rows): int
    {
        return (int) $rows->sum(fn (StaffMember $s) => $s->netMinor());
    }

    /** Monthly salary report in the JSON shape the Angular payroll page already understands. */
    public function report(string $month): array
    {
        $rows = $this->staffRows();
        $sum = fn (string $kind) => (int) $rows->sum(
            fn (StaffMember $s) => $s->adjustments->where('kind', $kind)->sum('amount_minor'),
        );
        $base = (int) $rows->sum('base_salary_minor');

        return [
            'month' => $month,
            'generatedOn' => today()->toDateString(),
            'currency' => 'EGP',
            'employees' => $rows->map(fn ($s) => self::line($s))->values()->all(),
            'totals' => [
                'baseSalary' => self::egp($base),
                'allowances' => self::egp($sum('allowance')),
                'deductions' => self::egp($sum('deduction')),
                'netSalary' => self::egp($this->netTotalMinor($rows)),
            ],
        ];
    }

    // ---------------------------------------------------------------- gallery

    /** @return array<string, array<string, int>> keyed by month, all values in piasters */
    private function galleryMinor(): array
    {
        $months = $this->months();
        $first = $months[0].'-01';
        $last = now()->endOfMonth()->toDateString();

        $gross = $commission = $other = $expenses = array_fill_keys($months, 0);
        foreach (ArtworkSale::whereBetween('sold_on', [$first, $last])->get(['price_minor', 'sold_on']) as $sale) {
            $month = substr((string) $sale->sold_on, 0, 7);
            if (! isset($gross[$month])) {
                continue;
            }
            $gross[$month] += $sale->price_minor;
            $commission[$month] += self::commission($sale->price_minor);
        }
        $entries = LedgerEntry::where('department', self::DEPARTMENT)->whereIn('month', $months)->get();
        foreach ($entries as $entry) {
            if ($entry->type === 'income') {
                $other[$entry->month] += $entry->amount_minor;
            } else {
                $expenses[$entry->month] += $entry->amount_minor;
            }
        }

        $result = [];
        foreach ($months as $month) {
            $income = $commission[$month] + $other[$month];
            $result[$month] = [
                'gross' => $gross[$month],
                'commission' => $commission[$month],
                'otherIncome' => $other[$month],
                'income' => $income,
                'expenses' => $expenses[$month],
                'profit' => $income - $expenses[$month],
            ];
        }

        return $result;
    }

    public function gallery(): array
    {
        $minor = $this->galleryMinor();
        $months = [];
        $totals = array_fill_keys(['gross', 'commission', 'income', 'expenses', 'profit'], 0);
        foreach ($minor as $month => $row) {
            $months[] = ['month' => $month] + array_map(fn ($v) => self::egp($v), $row);
            foreach ($totals as $key => $_) {
                $totals[$key] += $row[$key];
            }
        }

        return ['months' => $months, 'totals' => array_map(fn ($v) => self::egp($v), $totals)];
    }

    public function budget(): array
    {
        $entries = LedgerEntry::where('department', self::DEPARTMENT)
            ->orderByDesc('month')->orderByDesc('id')->get()
            ->map(fn (LedgerEntry $e) => self::entry($e))->all();

        return $this->gallery() + ['entries' => $entries];
    }

    public static function entry(LedgerEntry $entry): array
    {
        return [
            'id' => (string) $entry->id,
            'month' => $entry->month,
            'type' => $entry->type,
            'label' => $entry->label,
            'amount' => self::egp($entry->amount_minor),
        ];
    }

    // ---------------------------------------------------------------- school

    public function dashboard(): array
    {
        $months = $this->months();
        $first = $months[0].'-01';
        $last = now()->endOfMonth()->toDateString();
        $gallery = $this->galleryMinor();
        $baseline = MonthlyFinancial::whereIn('month', $months)->get()->keyBy('month');
        $reports = PayrollReport::whereIn('month', $months)->get()->keyBy('month');
        $currentPayroll = $this->netTotalMinor($this->staffRows());

        // Live student payments from the Student Portal (paid invoices) count as income.
        $tuition = $studio = array_fill_keys($months, 0);
        $payments = DB::table('invoice_payments')
            ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->join('student_fees', 'student_fees.id', '=', 'invoices.student_fee_id')
            ->whereBetween('invoice_payments.paid_on', [$first, $last])
            ->get(['invoice_payments.amount_minor', 'invoice_payments.paid_on', 'student_fees.type']);
        foreach ($payments as $payment) {
            $month = substr((string) $payment->paid_on, 0, 7);
            if (! isset($tuition[$month])) {
                continue;
            }
            if ($payment->type === 'Studio') {
                $studio[$month] += (int) $payment->amount_minor;
            } else {
                $tuition[$month] += (int) $payment->amount_minor;
            }
        }

        $rows = [];
        $totals = ['income' => 0, 'expenses' => 0, 'net' => 0];
        $galleryTotals = array_fill_keys(['gross', 'commission', 'income', 'expenses', 'profit'], 0);
        foreach ($months as $month) {
            foreach ($galleryTotals as $key => $_) {
                $galleryTotals[$key] += $gallery[$month][$key];
            }
            $base = $baseline->get($month);
            $tuitionMinor = $tuition[$month] + ($base?->tuition_minor ?? 0);
            $studioMinor = $studio[$month] + ($base?->studio_minor ?? 0);
            $operating = $base?->operating_minor ?? 0;
            // A saved monthly payroll report is the record for that month; otherwise use today's payroll.
            $payroll = isset($reports[$month])
                ? self::toMinor($reports[$month]->report['totals']['netSalary'] ?? 0)
                : $currentPayroll;
            $income = $tuitionMinor + $studioMinor + $gallery[$month]['income'];
            $expenses = $payroll + $operating + $gallery[$month]['expenses'];
            $rows[] = [
                'month' => $month,
                'tuition' => self::egp($tuitionMinor),
                'studio' => self::egp($studioMinor),
                'gallery' => self::egp($gallery[$month]['income']),
                'income' => self::egp($income),
                'payroll' => self::egp($payroll),
                'operating' => self::egp($operating),
                'galleryExpenses' => self::egp($gallery[$month]['expenses']),
                'expenses' => self::egp($expenses),
                'net' => self::egp($income - $expenses),
            ];
            $totals['income'] += $income;
            $totals['expenses'] += $expenses;
            $totals['net'] += $income - $expenses;
        }

        $payouts = $this->payouts();

        return [
            'currency' => 'EGP',
            'months' => $rows,
            'totals' => array_map(fn ($v) => self::egp($v), $totals),
            'gallery' => array_map(fn ($v) => self::egp($v), $galleryTotals),
            'pendingPayouts' => $payouts['pendingTotal'],
            'totalPayroll' => self::egp($currentPayroll),
        ];
    }

    // ---------------------------------------------------------------- seller payouts

    public function mapSale(object $row): array
    {
        $price = (int) $row->price_minor;
        $commission = self::commission($price);

        return [
            'id' => (string) $row->id,
            'sellerId' => (string) $row->user_id,
            'studentName' => $row->seller_name,
            'artworkTitle' => $row->artwork_title,
            'soldOn' => $row->sold_on,
            'price' => self::egp($price),
            'commissionRate' => (int) config('artspace.commission_percent') / 100,
            'commission' => self::egp($commission),
            'earnings' => self::egp($price - $commission),
            'paidOn' => $row->paid_on,
            'status' => $row->paid_on ? 'Paid' : 'Pending',
        ];
    }

    public function payoutRows(?int $id = null): Collection
    {
        return DB::table('artwork_sales')
            ->join('users', 'users.id', '=', 'artwork_sales.user_id')
            ->when($id !== null, fn ($query) => $query->where('artwork_sales.id', $id))
            ->orderByDesc('artwork_sales.sold_on')->orderByDesc('artwork_sales.id')
            ->get([
                'artwork_sales.id', 'artwork_sales.user_id', 'artwork_sales.artwork_title',
                'artwork_sales.price_minor', 'artwork_sales.sold_on', 'artwork_sales.paid_on',
                'users.name as seller_name',
            ]);
    }

    public function payouts(): array
    {
        $sales = [];
        $sellers = [];
        $totalCommission = $pending = 0;
        foreach ($this->payoutRows() as $row) {
            $sale = $this->mapSale($row);
            $sales[] = $sale;
            $price = (int) $row->price_minor;
            $commission = self::commission($price);
            $earnings = $price - $commission;
            $seller = $sellers[$row->user_id] ?? [
                'sellerId' => (string) $row->user_id, 'studentName' => $row->seller_name, 'sales' => 0,
                'gross' => 0, 'commission' => 0, 'earnings' => 0, 'pending' => 0, 'paid' => 0,
            ];
            $seller['sales']++;
            $seller['gross'] += $price;
            $seller['commission'] += $commission;
            $seller['earnings'] += $earnings;
            $seller[$row->paid_on ? 'paid' : 'pending'] += $earnings;
            $sellers[$row->user_id] = $seller;
            $totalCommission += $commission;
            $pending += $row->paid_on ? 0 : $earnings;
        }

        return [
            'commissionRate' => (int) config('artspace.commission_percent') / 100,
            'totalCommission' => self::egp($totalCommission),
            'pendingTotal' => self::egp($pending),
            'sellers' => array_values(array_map(fn (array $s) => [
                'sellerId' => $s['sellerId'],
                'studentName' => $s['studentName'],
                'sales' => $s['sales'],
                'gross' => self::egp($s['gross']),
                'commission' => self::egp($s['commission']),
                'earnings' => self::egp($s['earnings']),
                'pending' => self::egp($s['pending']),
                'paid' => self::egp($s['paid']),
            ], $sellers)),
            'sales' => $sales,
        ];
    }
}
