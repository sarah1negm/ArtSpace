import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, InjectionToken, computed, effect, inject, signal, untracked } from '@angular/core';
import { firstValueFrom, Observable } from 'rxjs';
import { loadError } from '../../../core/services/storage-validation';
import { isAccountingState } from '../accounting.validation';
import { StorageService, StoredData } from '../../../core/services/storage.service';
import { COMMISSION_RATE, STORAGE_KEY, initialState } from '../accounting.mock';
import { AuthService } from '../../../core/services/auth.service';
import {
  AccountingState,
  Adjustment,
  GalleryMonth,
  LedgerEntry,
  PayrollLine,
  PayrollReport,
  SchoolMonth,
  SellerSummary,
} from '../accounting.models';

const round2 = (n: number) => Math.round(n * 100) / 100;
const sum = (items: readonly { amount: number }[]) => items.reduce((t, i) => t + i.amount, 0);

export const USE_ACCOUNTING_API = new InjectionToken<boolean>('Use Laravel accounting APIs', {
  providedIn: 'root', factory: () => false,
});

export const monthLabel = (month: string): string => {
  const [y, m] = month.split('-').map(Number);
  return new Date(y, m - 1, 1).toLocaleDateString('en', { month: 'short', year: '2-digit' });
};

@Injectable({ providedIn: 'root' })
export class AccountingService {
  private readonly writeError = signal('');
  private readonly storage = inject(StorageService);
  private readonly apiEnabled = inject(USE_ACCOUNTING_API);
  private readonly http = this.apiEnabled ? inject(HttpClient) : null;
  private readonly auth = this.apiEnabled ? inject(AuthService) : null;
  private readonly loaded = signal<StoredData<AccountingState>>(this.apiEnabled
    ? { status: 'unreadable' }
    : this.storage.loadLocal(STORAGE_KEY, isAccountingState));
  private serverQueue: Promise<void> = Promise.resolve();
  private serverGeneration = 0;
  readonly loadStatus = computed(() => this.loaded().status);
  readonly recordsAvailable = computed(() => this.apiEnabled
    ? this.loadStatus() === 'loaded'
    : ['loaded', 'missing'].includes(this.loadStatus()));
  private readonly revision = signal(0);
  readonly dataRevision = this.revision.asReadonly();
  readonly apiError = signal('');
  readonly storageError = computed(() => this.apiEnabled
    ? this.apiError() || loadError(this.loadStatus(), 'accounting records') || this.writeError()
    : loadError(this.loadStatus(), 'accounting records') || this.writeError());
  private readonly state = computed<AccountingState>(() => {
    const result = this.loaded();
    if (result.status === 'loaded') return result.value;
    // Demo data is only a local development fallback. An authenticated API session
    // must never reveal that fallback after access is revoked or records are unavailable.
    if (!this.apiEnabled && result.status === 'missing') return initialState();
    return { staff: [], ledger: [], paid: {}, monthlyBase: [], sales: [] };
  });

  constructor() {
    if (this.http && this.auth) {
      let identity = '';
      effect(() => {
        const user = this.auth!.currentUser();
        const next = user && ['accountant', 'admin'].includes(user.role) ? `${user.id}:${user.role}` : '';
        if (next === identity) return;
        identity = next;
        untracked(() => {
          const generation = ++this.serverGeneration;
          this.loaded.set({ status: next ? 'unreadable' : 'missing' });
          this.apiError.set('');
          this.writeError.set('');
          this.revision.update(value => value + 1);
          if (next) void this.loadServer(generation);
        });
      });
    }
  }

  retryLoad(): void {
    this.writeError.set('');
    if (this.apiEnabled) {
      void this.loadServer();
      return;
    }
    this.loaded.set(this.storage.loadLocal(STORAGE_KEY, isAccountingState));
    this.revision.update(value => value + 1);
  }

  get months(): string[] { return this.state().monthlyBase.map((m) => m.month); }
  readonly commissionRate = COMMISSION_RATE;

  // ---------------- payroll ----------------
  readonly payroll = computed<PayrollLine[]>(() =>
    this.state().staff.map((s) => {
      const totalAllowances = round2(sum(s.allowances));
      const totalDeductions = round2(sum(s.deductions));
      return {
        id: s.id,
        name: s.name,
        role: s.role,
        title: s.title,
        baseSalary: s.baseSalary,
        allowances: s.allowances,
        totalAllowances,
        deductions: s.deductions,
        totalDeductions,
        netSalary: round2(s.baseSalary + totalAllowances - totalDeductions),
      };
    }),
  );
  readonly totalPayroll = computed(() => round2(this.payroll().reduce((t, l) => t + l.netSalary, 0)));

  // ---------------- seller payouts ----------------
  readonly payouts = computed(() =>
    this.state().sales.map((s) => {
      const commission = s.commissionMinor === undefined ? round2(s.price * s.commissionRate) : s.commissionMinor / 100;
      const paidOn = this.state().paid[s.id] ?? null;
      return { ...s, commission, earnings: round2(s.price - commission), paidOn, status: paidOn ? 'Paid' : 'Pending' };
    }),
  );
  readonly sellers = computed<SellerSummary[]>(() => {
    const map = new Map<string, SellerSummary>();
    for (const p of this.payouts()) {
      const row = map.get(p.studentName) ?? {
        // Browser demo sales have no separate user record, so the stable demo seller name
        // is used as the summary key. Laravel-backed summaries provide the real user ID.
        sellerId: p.studentName,
        studentName: p.studentName, sales: 0, gross: 0, commission: 0, earnings: 0, pending: 0, paid: 0,
      };
      row.sales += 1;
      row.gross = round2(row.gross + p.price);
      row.commission = round2(row.commission + p.commission);
      row.earnings = round2(row.earnings + p.earnings);
      if (p.paidOn) row.paid = round2(row.paid + p.earnings);
      else row.pending = round2(row.pending + p.earnings);
      map.set(p.studentName, row);
    }
    return [...map.values()];
  });
  readonly pendingPayouts = computed(() => round2(this.sellers().reduce((t, s) => t + s.pending, 0)));
  readonly totalCommission = computed(() => round2(this.payouts().reduce((t, p) => t + p.commission, 0)));

  // ---------------- gallery department ----------------
  readonly ledger = computed(() => this.state().ledger);
  readonly galleryMonthly = computed<GalleryMonth[]>(() =>
    this.state().monthlyBase.map((m) => {
      const entries = this.state().ledger.filter((e) => e.month === m.month);
      const commission = round2(m.galleryGross * COMMISSION_RATE);
      const otherIncome = sum(entries.filter((e) => e.type === 'income'));
      const expenses = sum(entries.filter((e) => e.type === 'expense'));
      const income = round2(commission + otherIncome);
      return {
        month: m.month, label: monthLabel(m.month), gross: m.galleryGross, commission,
        otherIncome, income, expenses, profit: round2(income - expenses),
      };
    }),
  );
  readonly galleryTotals = computed(() => {
    const g = this.galleryMonthly();
    const t = (k: 'gross' | 'commission' | 'income' | 'expenses' | 'profit') => round2(g.reduce((a, m) => a + m[k], 0));
    return { gross: t('gross'), commission: t('commission'), income: t('income'), expenses: t('expenses'), profit: t('profit') };
  });

  // ---------------- whole school ----------------
  readonly monthly = computed<SchoolMonth[]>(() => {
    const payroll = this.totalPayroll();
    const gallery = this.galleryMonthly();
    return this.state().monthlyBase.map((m, i) => {
      const g = gallery[i];
      const income = round2(m.tuition + m.studio + g.income);
      const expenses = round2(payroll + m.operating + g.expenses);
      return {
        month: m.month, label: monthLabel(m.month), tuition: m.tuition, studio: m.studio, gallery: g.income,
        income, payroll, operating: m.operating, galleryExpenses: g.expenses, expenses, net: round2(income - expenses),
      };
    });
  });
  readonly totals = computed(() => {
    const m = this.monthly();
    const t = (k: 'income' | 'expenses' | 'net') => round2(m.reduce((a, x) => a + x[k], 0));
    return { income: t('income'), expenses: t('expenses'), net: t('net') };
  });

  // ---------------- payroll actions ----------------
  setBaseSalary(staffId: string, amount: number): boolean {
    this.writeError.set('');
    if (!Number.isFinite(amount) || amount < 0 || !this.state().staff.some(item => item.id === staffId)) return false;
    return this.update((s) => ({
      ...s,
      staff: s.staff.map((m) => (m.id === staffId ? { ...m, baseSalary: round2(amount) } : m)),
    }), this.http ? () => this.http!.patch('/api/accounting/staff/' + encodeURIComponent(staffId), { baseSalary: amount }) : undefined);
  }

  addAdjustment(staffId: string, kind: 'allowances' | 'deductions', label: string, amount: number): boolean {
    this.writeError.set('');
    const clean = label.trim();
    if (!clean || !Number.isFinite(amount) || amount <= 0 || !this.state().staff.some(item => item.id === staffId)) return false;
    const adj: Adjustment = { id: crypto.randomUUID(), label: clean, amount: round2(amount) };
    return this.update((s) => ({
      ...s,
      staff: s.staff.map((m) => (m.id === staffId ? { ...m, [kind]: [...m[kind], adj] } : m)),
    }), this.http ? () => this.http!.post(`/api/accounting/staff/${encodeURIComponent(staffId)}/adjustments`, { kind, label: clean, amount }) : undefined);
  }

  removeAdjustment(staffId: string, kind: 'allowances' | 'deductions', adjId: string): boolean {
    if (!this.state().staff.some(item => item.id === staffId && item[kind].some(adj => adj.id === adjId))) return false;
    return this.update((s) => ({
      ...s,
      staff: s.staff.map((m) =>
        m.id === staffId ? { ...m, [kind]: m[kind].filter((a) => a.id !== adjId) } : m,
      ),
    }), this.http ? () => this.http!.delete(`/api/accounting/staff/${encodeURIComponent(staffId)}/adjustments/${encodeURIComponent(adjId)}`) : undefined);
  }

  generateReport(month: string): PayrollReport | null {
    if (!this.recordsAvailable()) return null;
    const employees = this.payroll();
    const t = (k: 'baseSalary' | 'totalAllowances' | 'totalDeductions' | 'netSalary') =>
      round2(employees.reduce((a, e) => a + e[k], 0));
    return {
      month,
      generatedOn: this.today(),
      currency: 'EGP',
      employees,
      totals: {
        baseSalary: t('baseSalary'), allowances: t('totalAllowances'),
        deductions: t('totalDeductions'), netSalary: t('netSalary'),
      },
    };
  }

  // ---------------- payout actions (simulated) ----------------
  processPayout(saleId: string): boolean {
    this.writeError.set('');
    if (!this.state().sales.some((s) => s.id === saleId) || this.state().paid[saleId]) return false;
    const today = this.today();
    return this.update((s) => ({ ...s, paid: { ...s.paid, [saleId]: today } }),
      this.http ? () => this.http!.post('/api/accounting/payouts/process', { saleIds: [saleId] }) : undefined);
  }

  processStudentPayouts(studentName: string): number {
    return this.processMany(this.payouts().filter((p) => p.studentName === studentName && !p.paidOn));
  }

  processAllPayouts(): number {
    return this.processMany(this.payouts().filter((p) => !p.paidOn));
  }

  // ---------------- department budget actions ----------------
  addLedgerEntry(entry: Omit<LedgerEntry, 'id'>): boolean {
    this.writeError.set('');
    const label = entry.label.trim();
    if (!label || !Number.isFinite(entry.amount) || entry.amount <= 0 || !this.months.includes(entry.month) || !['income', 'expense'].includes(entry.type)) {
      return false;
    }
    return this.update((s) => ({
      ...s,
      ledger: [...s.ledger, { ...entry, label, amount: round2(entry.amount), id: crypto.randomUUID() }],
    }), this.http ? () => this.http!.post('/api/accounting/ledger', { ...entry, label }) : undefined);
  }

  removeLedgerEntry(id: string): boolean {
    if (!this.state().ledger.some(entry => entry.id === id)) return false;
    return this.update((s) => ({ ...s, ledger: s.ledger.filter((e) => e.id !== id) }),
      this.http ? () => this.http!.delete('/api/accounting/ledger/' + encodeURIComponent(id)) : undefined);
  }

  /** Restore the demo data (handy before a presentation). */
  reset(): boolean {
    if (this.apiEnabled) return false;
    return this.update(() => initialState());
  }

  // ---------------- internals ----------------
  private processMany(rows: { id: string }[]): number {
    this.writeError.set('');
    if (!rows.length) return 0;
    const today = this.today();
    const ids = rows.map(row => row.id);
    return this.update((s) => ({ ...s, paid: { ...s.paid, ...Object.fromEntries(ids.map(id => [id, today])) } }),
      this.http ? () => this.http!.post('/api/accounting/payouts/process', { saleIds: ids }) : undefined) ? rows.length : 0;
  }

  private update(fn: (s: AccountingState) => AccountingState, request?: () => Observable<unknown>): boolean {
    this.writeError.set('');
    if (this.apiEnabled && !request) return false;
    if (!(this.apiEnabled ? this.loadStatus() === 'loaded' : ['loaded', 'missing'].includes(this.loadStatus()))) return false;
    const next = fn(this.state());
    if (!this.apiEnabled && !this.storage.setLocal(STORAGE_KEY, next)) {
      this.writeError.set('Your changes could not be saved. Browser storage may be full or blocked. No payroll, payout or budget data was changed. Please free storage or allow site storage, then try again.');
      return false;
    }
    this.loaded.set({ status: 'loaded', value: next });
    this.revision.update(value => value + 1);
    if (this.apiEnabled && request) this.persistServer(request);
    return true;
  }

  private async loadServer(generation = this.serverGeneration): Promise<void> {
    if (!this.http || !this.auth || !['accountant', 'admin'].includes(this.auth.currentUser()?.role ?? '')) return;
    this.apiError.set('');
    try {
      const state = await firstValueFrom(this.http.get<AccountingState>('/api/accounting'));
      if (generation !== this.serverGeneration) return;
      if (!isAccountingState(state)) throw new Error('Invalid accounting response.');
      this.loaded.set({ status: 'loaded', value: state });
      this.revision.update(value => value + 1);
    } catch (error) {
      if (generation !== this.serverGeneration) return;
      this.loaded.set({ status: 'unreadable' });
      this.apiError.set(this.describeApiError(error));
    }
  }

  private persistServer(request: () => Observable<unknown>): void {
    const owner = this.auth?.currentUser()?.id;
    this.serverQueue = this.serverQueue.then(async () => {
      if (!owner || this.auth?.currentUser()?.id !== owner) return;
      try {
        const state = await firstValueFrom(request());
        if (this.auth?.currentUser()?.id !== owner) return;
        if (!isAccountingState(state)) throw new Error('Invalid accounting response.');
        this.loaded.set({ status: 'loaded', value: state });
        this.writeError.set('');
        this.apiError.set('');
        this.revision.update(value => value + 1);
      } catch (error) {
        if (this.auth?.currentUser()?.id !== owner) return;
        this.writeError.set(this.describeApiError(error));
        await this.loadServer();
      }
    });
  }

  private describeApiError(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      if (error.status === 401) return 'Your server session expired. Sign in again.';
      if (error.status === 403) return 'Your account does not have access to accounting records.';
      if ([409, 422].includes(error.status) && typeof error.error?.message === 'string') return error.error.message;
    }
    return 'The accounting server could not complete this request. Retry to reload records.';
  }

  private today(): string {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }
}
