import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, computed, effect, inject, signal, untracked } from '@angular/core';
import { firstValueFrom, forkJoin, timeout } from 'rxjs';
import { AuthService } from '../../../core/services/auth.service';
import { AccountingMonitoring } from '../accounting-monitoring';
import {
  GalleryMonth,
  LedgerEntry,
  PayrollLine,
  PayrollReport,
  SchoolMonth,
  SellerSale,
  SellerSummary,
} from '../accounting.models';
import { monthLabel } from './accounting.service';

type Status = 'loading' | 'loaded' | 'unreadable';

interface DashboardData {
  months: Omit<SchoolMonth, 'label'>[];
  totals: { income: number; expenses: number; net: number };
}
interface PayrollData {
  staff: PayrollLine[];
  totalPayroll: number;
}
export interface PayoutRow extends SellerSale {
  sellerId: string;
  commission: number;
  earnings: number;
  paidOn: string | null;
  status: string;
}
interface PayoutData {
  commissionRate: number;
  totalCommission: number;
  pendingTotal: number;
  sellers: SellerSummary[];
  sales: PayoutRow[];
}
interface BudgetData {
  months: Omit<GalleryMonth, 'label'>[];
  totals: { gross: number; commission: number; income: number; expenses: number; profit: number };
  entries: LedgerEntry[];
}
interface AccountingData {
  dashboard: DashboardData;
  payroll: PayrollData;
  payouts: PayoutData;
  budget: BudgetData;
}

type Sent<T> = { ok: true; body: T } | { ok: false };

const EMPTY_TOTALS = { income: 0, expenses: 0, net: 0 };
const EMPTY_GALLERY = { gross: 0, commission: 0, income: 0, expenses: 0, profit: 0 };

/**
 * Accounting data from Laravel. It exposes the same members as the browser-record AccountingService,
 * so the existing pages work unchanged; the route provides this class in its place when
 * USE_ACCOUNTING_API is true. Money arrives from the server already calculated in EGP.
 * Mutations resolve after the server confirms and the figures have been reloaded.
 */
@Injectable({ providedIn: 'root' })
export class AccountingApiService {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly monitoring = inject(AccountingMonitoring);
  private readonly base = '/api/accounting';
  private readonly data = signal<AccountingData | null>(null);
  private readonly status = signal<Status>('loading');
  private readonly error = signal('');
  private readonly revision = signal(0);
  private loadRequest = 0;

  private readonly accountantId = computed(() => {
    const user = this.auth.currentUser();
    return user && (user.role === 'accountant' || user.role === 'admin') ? user.id : null;
  });

  // ---- same surface as AccountingService ----
  readonly loadStatus = this.status.asReadonly();
  readonly recordsAvailable = computed(() => this.status() !== 'unreadable');
  readonly dataRevision = this.revision.asReadonly();
  readonly storageError = computed(() => this.error());

  readonly payroll = computed<PayrollLine[]>(() => this.data()?.payroll.staff ?? []);
  readonly totalPayroll = computed(() => this.data()?.payroll.totalPayroll ?? 0);
  readonly payouts = computed<PayoutRow[]>(() => this.data()?.payouts.sales ?? []);
  readonly sellers = computed<SellerSummary[]>(() => this.data()?.payouts.sellers ?? []);
  readonly pendingPayouts = computed(() => this.data()?.payouts.pendingTotal ?? 0);
  readonly totalCommission = computed(() => this.data()?.payouts.totalCommission ?? 0);
  readonly ledger = computed<LedgerEntry[]>(() => this.data()?.budget.entries ?? []);
  readonly galleryMonthly = computed<GalleryMonth[]>(() =>
    (this.data()?.budget.months ?? []).map((m) => ({ ...m, label: monthLabel(m.month) })),
  );
  readonly galleryTotals = computed(() => this.data()?.budget.totals ?? EMPTY_GALLERY);
  readonly monthly = computed<SchoolMonth[]>(() =>
    (this.data()?.dashboard.months ?? []).map((m) => ({ ...m, label: monthLabel(m.month) })),
  );
  readonly totals = computed(() => this.data()?.dashboard.totals ?? EMPTY_TOTALS);
  private readonly monthList = computed(() => this.monthly().map((m) => m.month));

  get months(): string[] {
    return this.monthList();
  }
  get commissionRate(): number {
    return this.data()?.payouts.commissionRate ?? 0.15;
  }

  constructor() {
    effect(() => {
      const id = this.accountantId();
      untracked(() => {
        this.data.set(null);
        void this.load(id, true);
      });
    });
  }

  retryLoad(): void {
    void this.load(this.accountantId(), true);
  }

  // ---------------- payroll ----------------
  setBaseSalary(staffId: string, amount: number): Promise<boolean> {
    if (!Number.isFinite(amount) || amount < 0) return Promise.resolve(false);
    return this.write('PATCH', `/payroll/staff/${staffId}`, { baseSalary: amount });
  }

  addAdjustment(
    staffId: string,
    kind: 'allowances' | 'deductions',
    label: string,
    amount: number,
  ): Promise<boolean> {
    const clean = label.trim();
    if (!clean || !Number.isFinite(amount) || amount <= 0) return Promise.resolve(false);
    return this.write('POST', `/payroll/staff/${staffId}/adjustments`, {
      kind: kind === 'allowances' ? 'allowance' : 'deduction',
      label: clean,
      amount,
    });
  }

  removeAdjustment(_staffId: string, _kind: 'allowances' | 'deductions', adjId: string): Promise<boolean> {
    return this.write('DELETE', `/payroll/adjustments/${adjId}`);
  }

  async generateReport(month: string): Promise<PayrollReport | null> {
    if (!this.recordsAvailable()) return null;
    this.error.set('');
    const started = performance.now();
    const result = await this.send<PayrollReport>('POST', '/payroll/reports', { month });
    this.monitoring.measure('accounting_payroll_report_ms', started, result.ok);
    if (!result.ok) return null;
    // Refresh the month totals without invalidating the report the page is about to show.
    await this.load(this.accountantId(), false, false);
    return result.body;
  }

  // ---------------- seller payouts ----------------
  async processPayout(saleId: string): Promise<boolean> {
    this.error.set('');
    const started = performance.now();
    const result = await this.send<{ changed: boolean }>('POST', `/payouts/${saleId}/pay`);
    this.monitoring.measure('accounting_payout_process_ms', started, result.ok);
    if (!result.ok) return false;
    await this.load(this.accountantId(), false);
    return result.body.changed;
  }

  processStudentPayouts(studentName: string, sellerId?: string): Promise<number> {
    const id = sellerId ?? this.sellers().find((s) => s.studentName === studentName)?.sellerId;
    return id ? this.processMany({ sellerId: Number(id) }) : Promise.resolve(0);
  }

  processAllPayouts(): Promise<number> {
    return this.processMany({});
  }

  private async processMany(body: object): Promise<number> {
    this.error.set('');
    const started = performance.now();
    const result = await this.send<{ processed: number }>('POST', '/payouts/process', body);
    this.monitoring.measure('accounting_payout_process_ms', started, result.ok);
    if (!result.ok) return 0;
    await this.load(this.accountantId(), false);
    return result.body.processed;
  }

  // ---------------- department budget ----------------
  addLedgerEntry(entry: Omit<LedgerEntry, 'id'>): Promise<boolean> {
    const label = entry.label.trim();
    if (!label || !Number.isFinite(entry.amount) || entry.amount <= 0 || !this.months.includes(entry.month)) {
      return Promise.resolve(false);
    }
    return this.write('POST', '/budget/entries', { ...entry, label });
  }

  removeLedgerEntry(id: string): Promise<boolean> {
    return this.write('DELETE', `/budget/entries/${id}`);
  }

  /** Demo data reset only applies to browser-stored records, never to the Laravel database. */
  reset(): Promise<boolean> {
    return Promise.resolve(false);
  }

  // ---------------- internals ----------------
  private async load(id: string | null, measure: boolean, bump = true): Promise<void> {
    const request = ++this.loadRequest;
    if (!id) {
      this.status.set('loading');
      return;
    }
    const started = performance.now();
    if (measure) this.status.set('loading');
    try {
      const data = await firstValueFrom(
        forkJoin({
          dashboard: this.http.get<DashboardData>(`${this.base}/dashboard`),
          payroll: this.http.get<PayrollData>(`${this.base}/payroll`),
          payouts: this.http.get<PayoutData>(`${this.base}/payouts`),
          budget: this.http.get<BudgetData>(`${this.base}/budget`),
        }).pipe(timeout(20000)),
      );
      if (request !== this.loadRequest || id !== this.accountantId()) return;
      this.data.set(data);
      this.status.set('loaded');
      this.error.set('');
      if (bump) this.revision.update((value) => value + 1);
      if (measure) this.monitoring.measure('accounting_dashboard_load_ms', started, true);
    } catch (error) {
      if (measure) this.monitoring.measure('accounting_dashboard_load_ms', started, false);
      if (request === this.loadRequest) {
        this.status.set('unreadable');
        this.error.set(this.describe(error));
      }
    }
  }

  private async send<T>(method: 'POST' | 'PATCH' | 'DELETE', path: string, body?: object): Promise<Sent<T>> {
    try {
      const result = await firstValueFrom(
        this.http.request<T>(method, this.base + path, { body }).pipe(timeout(20000)),
      );
      return { ok: true, body: result };
    } catch (error) {
      this.error.set(this.describe(error));
      return { ok: false };
    }
  }

  private async write(method: 'POST' | 'PATCH' | 'DELETE', path: string, body?: object): Promise<boolean> {
    this.error.set('');
    const result = await this.send<unknown>(method, path, body);
    if (!result.ok) return false;
    await this.load(this.accountantId(), false);
    return true;
  }

  private describe(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      if (error.status === 0) return 'The accounting server could not be reached. Check that Laravel is running, then retry.';
      if (error.status === 401) return 'Please sign in again.';
      if (error.status === 403) return 'Your account is not allowed to use accounting.';
      if (error.status === 404) return 'That record was not found. It may have been removed. Reload and try again.';
      if (error.status === 422) return error.error?.message ?? 'Check the values you entered.';
      if (error.status === 429) return 'Too many requests. Wait a minute and try again.';
    }
    return 'The accounting server could not complete the request. Try again.';
  }
}
