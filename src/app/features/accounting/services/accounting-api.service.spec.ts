import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { AuthService } from '../../../core/services/auth.service';
import { MarketplaceMonitoring } from '../../../core/services/marketplace-monitoring';
import { AccountingApiService } from './accounting-api.service';

describe('AccountingApiService (Laravel accounting data)', () => {
  const user = signal<{ id: string; role: string } | null>(null);
  const measure = jasmine.createSpy('measure');
  let http: HttpTestingController;
  let api: AccountingApiService;

  const settled = () => new Promise<void>((resolve) => setTimeout(resolve));
  const month = (m: string) => ({
    month: m, tuition: 100, studio: 10, gallery: 15, income: 125, payroll: 50, operating: 20,
    galleryExpenses: 4, expenses: 74, net: 51,
  });
  const reads = (net = 1000, pending = 850) => ({
    dashboard: { months: [month('2026-11'), month('2026-12')], totals: { income: 250, expenses: 148, net: 102 } },
    payroll: {
      staff: [{
        id: '1', name: 'Layla', role: 'Teacher', title: 'Painting', baseSalary: net,
        allowances: [], totalAllowances: 0, deductions: [], totalDeductions: 0, netSalary: net,
      }],
      totalPayroll: net,
    },
    payouts: {
      commissionRate: 0.15, totalCommission: 150, pendingTotal: pending,
      sellers: [{ sellerId: '7', studentName: 'Seller One', sales: 1, gross: 1000, commission: 150, earnings: 850, pending, paid: 0 }],
      sales: [{
        id: '3', sellerId: '7', studentName: 'Seller One', artworkTitle: 'Harbour', soldOn: '2026-12-05', price: 1000,
        commissionRate: 0.15, commission: 150, earnings: 850, paidOn: null, status: 'Pending',
      }],
    },
    budget: {
      months: [{ month: '2026-12', gross: 1000, commission: 150, otherIncome: 0, income: 150, expenses: 40, profit: 110 }],
      totals: { gross: 1000, commission: 150, income: 150, expenses: 40, profit: 110 },
      entries: [{ id: '9', month: '2026-12', type: 'expense', label: 'Hosting', amount: 40 }],
    },
  });
  const flushReads = (data = reads()) => {
    http.expectOne('/api/accounting/dashboard').flush(data.dashboard);
    http.expectOne('/api/accounting/payroll').flush(data.payroll);
    http.expectOne('/api/accounting/payouts').flush(data.payouts);
    http.expectOne('/api/accounting/budget').flush(data.budget);
  };

  beforeEach(async () => {
    measure.calls.reset();
    user.set({ id: '1', role: 'accountant' });
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: { currentUser: user } },
        { provide: MarketplaceMonitoring, useValue: { measure } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    api = TestBed.inject(AccountingApiService);
    TestBed.tick();
  });

  afterEach(() => http.verify());

  it('loads the dashboard, payroll, payouts and budget from Laravel and records the load metric', async () => {
    flushReads();
    await settled();
    expect(api.loadStatus()).toBe('loaded');
    expect(api.totals().income).toBe(250);
    expect(api.monthly().map((m) => m.month)).toEqual(['2026-11', '2026-12']);
    expect(api.months).toEqual(['2026-11', '2026-12']);
    expect(api.payroll()[0].netSalary).toBe(1000);
    expect(api.totalPayroll()).toBe(1000);
    expect(api.pendingPayouts()).toBe(850);
    expect(api.commissionRate).toBe(0.15);
    expect(api.galleryTotals().profit).toBe(110);
    expect(api.ledger()[0].label).toBe('Hosting');
    expect(measure).toHaveBeenCalledOnceWith('accounting_dashboard_load_ms', jasmine.any(Number), true);
  });

  it('stops using accounting data when the signed-in account is not an accountant or admin', () => {
    http.match((request) => request.url.startsWith('/api/accounting/'));
    user.set({ id: '2', role: 'student' });
    TestBed.tick();
    http.expectNone((request) => request.url.startsWith('/api/accounting/'));
    expect(api.payroll()).toEqual([]);
    expect(api.totals().income).toBe(0);
  });

  it('shows a retryable error and records a failed load when Laravel is unavailable', async () => {
    const requests = http.match((request) => request.url.startsWith('/api/accounting/'));
    expect(requests.length).toBe(4);
    requests[0].flush({ message: 'Server Error' }, { status: 500, statusText: 'Server Error' });
    await settled();
    expect(api.loadStatus()).toBe('unreadable');
    expect(api.recordsAvailable()).toBeFalse();
    expect(api.storageError()).toContain('could not complete');
    expect(measure).toHaveBeenCalledOnceWith('accounting_dashboard_load_ms', jasmine.any(Number), false);

    api.retryLoad();
    flushReads();
    await settled();
    expect(api.loadStatus()).toBe('loaded');
    expect(api.storageError()).toBe('');
  });

  it('saves a salary change on the server, then reloads the recalculated figures', async () => {
    flushReads();
    await settled();
    const revision = api.dataRevision();

    const done = api.setBaseSalary('1', 1500);
    const patch = http.expectOne({ method: 'PATCH', url: '/api/accounting/payroll/staff/1' });
    expect(patch.request.body).toEqual({ baseSalary: 1500 });
    patch.flush({});
    await settled();
    flushReads(reads(1500));
    expect(await done).toBeTrue();
    expect(api.payroll()[0].netSalary).toBe(1500);
    expect(api.dataRevision()).toBeGreaterThan(revision);
  });

  it('sends allowances and deductions with the server field names and removes them by id', async () => {
    flushReads();
    await settled();

    const added = api.addAdjustment('1', 'deductions', ' Tax ', 120.5);
    const post = http.expectOne({ method: 'POST', url: '/api/accounting/payroll/staff/1/adjustments' });
    expect(post.request.body).toEqual({ kind: 'deduction', label: 'Tax', amount: 120.5 });
    post.flush({}, { status: 201, statusText: 'Created' });
    await settled();
    flushReads();
    expect(await added).toBeTrue();

    const removed = api.removeAdjustment('1', 'deductions', '44');
    http.expectOne({ method: 'DELETE', url: '/api/accounting/payroll/adjustments/44' }).flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    flushReads();
    expect(await removed).toBeTrue();
  });

  it('rejects invalid input without calling the server', async () => {
    flushReads();
    await settled();
    expect(await api.setBaseSalary('1', -5)).toBeFalse();
    expect(await api.addAdjustment('1', 'allowances', '  ', 10)).toBeFalse();
    expect(await api.addAdjustment('1', 'allowances', 'Bonus', 0)).toBeFalse();
    expect(await api.addLedgerEntry({ month: '1999-01', type: 'income', label: 'Old', amount: 5 })).toBeFalse();
    expect(await api.addLedgerEntry({ month: '2026-12', type: 'income', label: '', amount: 5 })).toBeFalse();
  });

  it('shows the server validation message and keeps the current data when a write is refused', async () => {
    flushReads();
    await settled();
    const done = api.setBaseSalary('1', 1);
    http.expectOne({ method: 'PATCH', url: '/api/accounting/payroll/staff/1' })
      .flush({ message: 'This change would make the net salary negative.' }, { status: 422, statusText: 'Unprocessable Content' });
    expect(await done).toBeFalse();
    expect(api.storageError()).toBe('This change would make the net salary negative.');
    expect(api.payroll()[0].netSalary).toBe(1000);
    expect(api.loadStatus()).toBe('loaded');
  });

  it('generates the monthly JSON report and keeps the page revision stable so the report stays visible', async () => {
    flushReads();
    await settled();
    const revision = api.dataRevision();
    const report = { month: '2026-12', generatedOn: '2026-12-10', currency: 'EGP' as const, employees: [], totals: { baseSalary: 0, allowances: 0, deductions: 0, netSalary: 0 } };

    const done = api.generateReport('2026-12');
    const post = http.expectOne({ method: 'POST', url: '/api/accounting/payroll/reports' });
    expect(post.request.body).toEqual({ month: '2026-12' });
    post.flush(report, { status: 201, statusText: 'Created' });
    await settled();
    flushReads();
    expect(await done).toEqual(report);
    expect(api.dataRevision()).toBe(revision);
    expect(measure).toHaveBeenCalledWith('accounting_payroll_report_ms', jasmine.any(Number), true);
  });

  it('records a failed report generation', async () => {
    flushReads();
    await settled();
    const done = api.generateReport('2026-12');
    http.expectOne({ method: 'POST', url: '/api/accounting/payroll/reports' }).flush({ message: 'No' }, { status: 500, statusText: 'Error' });
    expect(await done).toBeNull();
    expect(measure).toHaveBeenCalledWith('accounting_payroll_report_ms', jasmine.any(Number), false);
  });

  it('processes one payout, one student\'s payouts and all payouts through the server', async () => {
    flushReads();
    await settled();

    const one = api.processPayout('3');
    http.expectOne({ method: 'POST', url: '/api/accounting/payouts/3/pay' }).flush({ changed: true, payout: {} });
    await settled();
    flushReads(reads(1000, 0));
    expect(await one).toBeTrue();
    expect(api.pendingPayouts()).toBe(0);

    const student = api.processStudentPayouts('Seller One');
    const byStudent = http.expectOne({ method: 'POST', url: '/api/accounting/payouts/process' });
    expect(byStudent.request.body).toEqual({ sellerId: 7 });
    byStudent.flush({ processed: 2, pendingTotal: 0 });
    await settled();
    flushReads();
    expect(await student).toBe(2);

    const all = api.processAllPayouts();
    const process = http.expectOne({ method: 'POST', url: '/api/accounting/payouts/process' });
    expect(process.request.body).toEqual({});
    process.flush({ processed: 3, pendingTotal: 0 });
    await settled();
    flushReads();
    expect(await all).toBe(3);
    expect(await api.processStudentPayouts('Nobody')).toBe(0);
    expect(measure).toHaveBeenCalledWith('accounting_payout_process_ms', jasmine.any(Number), true);
  });

  it('treats an already paid sale as unchanged', async () => {
    flushReads();
    await settled();
    const done = api.processPayout('3');
    http.expectOne({ method: 'POST', url: '/api/accounting/payouts/3/pay' }).flush({ changed: false, payout: {} });
    await settled();
    flushReads();
    expect(await done).toBeFalse();
  });

  it('adds and removes department budget entries on the server', async () => {
    flushReads();
    await settled();
    const added = api.addLedgerEntry({ month: '2026-12', type: 'expense', label: ' Frames ', amount: 40 });
    const post = http.expectOne({ method: 'POST', url: '/api/accounting/budget/entries' });
    expect(post.request.body).toEqual({ month: '2026-12', type: 'expense', label: 'Frames', amount: 40 });
    post.flush({}, { status: 201, statusText: 'Created' });
    await settled();
    flushReads();
    expect(await added).toBeTrue();

    const removed = api.removeLedgerEntry('9');
    http.expectOne({ method: 'DELETE', url: '/api/accounting/budget/entries/9' }).flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    flushReads();
    expect(await removed).toBeTrue();
  });

  it('never resets the Laravel database from the browser', async () => {
    expect(await api.reset()).toBeFalse();
    http.match((request) => request.url.startsWith('/api/accounting/'));
  });
});
