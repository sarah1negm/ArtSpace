import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Fees } from './fees';
import { StudentService } from '../student.service';
import { InvoiceDetails } from '../student-api.service';

describe('Student fees payment history', () => {
  const loading = signal(false);
  const recordsAvailable = signal(true);
  const storageError = signal('');
  const outstanding = signal<number | null>(0);
  const fees = signal<unknown[]>([]);
  const paymentHistory = signal<InvoiceDetails[]>([]);
  const retryLoad = jasmine.createSpy('retryLoad');
  const studentStub = {
    loading,
    recordsAvailable,
    storageError,
    outstanding,
    fees,
    paymentHistory,
    retryLoad,
  };

  const payment = (overrides: Partial<InvoiceDetails> = {}): InvoiceDetails => ({
    id: 'INV-DRAWING',
    feeId: 'drawing',
    issuedOn: '2026-09-20',
    paidOn: '2026-09-25',
    label: 'Drawing Fundamentals',
    type: 'Course',
    dueDate: '2026-10-01',
    amount: 1800,
    ...overrides,
  });

  beforeEach(() => {
    loading.set(false);
    recordsAvailable.set(true);
    storageError.set('');
    outstanding.set(0);
    fees.set([]);
    paymentHistory.set([]);
    retryLoad.calls.reset();
    TestBed.configureTestingModule({
      imports: [Fees],
      providers: [provideRouter([]), { provide: StudentService, useValue: studentStub }],
    });
  });

  it('renders payment date, invoice, fee, amount and status from the service data', () => {
    paymentHistory.set([
      payment(),
      payment({ id: 'INV-PRINTMAKING', feeId: 'printmaking', label: 'Printmaking', amount: 1500, paidOn: null }),
    ]);
    const fixture = TestBed.createComponent(Fees);
    fixture.detectChanges();

    const table = fixture.nativeElement.querySelector(
      'section[aria-label="Payment history"] table',
    ) as HTMLTableElement;
    expect(table).toBeTruthy();
    expect(table.querySelectorAll('thead th').length).toBe(5);
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    expect(rows.length).toBe(2);
    expect(rows[0].querySelectorAll('td').length).toBe(5);
    expect(rows[0].querySelector('td:nth-child(1)')?.textContent).toContain('Sep');
    expect(rows[0].querySelector('td:nth-child(4)')?.textContent).toContain('1,800.00');
    expect(rows[0].textContent).toContain('INV-DRAWING');
    expect(rows[0].textContent).toContain('Drawing Fundamentals');
    expect(rows[0].textContent).toContain('Paid');
    expect(rows[1].textContent).toContain('INV-PRINTMAKING');
    expect(rows[1].textContent).toContain('Printmaking');
    expect(rows[1].textContent).toContain('Unpaid');
  });

  it('shows a table empty state when there are no payments', () => {
    const fixture = TestBed.createComponent(Fees);
    fixture.detectChanges();

    const emptyCell = fixture.nativeElement.querySelector(
      'section[aria-label="Payment history"] tbody td',
    ) as HTMLTableCellElement;
    expect(emptyCell.textContent?.trim()).toBe('No payments yet.');
    expect(emptyCell.colSpan).toBe(5);
  });

  it('shows loading without rendering balances or payment records', () => {
    loading.set(true);
    outstanding.set(3900);
    paymentHistory.set([payment()]);
    const fixture = TestBed.createComponent(Fees);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('[role="status"]')?.textContent).toContain('Loading');
    expect(fixture.nativeElement.querySelector('table')).toBeNull();
    expect(fixture.nativeElement.textContent).not.toContain('3,900');
  });

  it('shows unavailable feedback and retries successfully', () => {
    recordsAvailable.set(false);
    storageError.set('Student records could not be read.');
    retryLoad.and.callFake(() => {
      recordsAvailable.set(true);
      storageError.set('');
      paymentHistory.set([payment()]);
    });
    const fixture = TestBed.createComponent(Fees);
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    expect(fixture.nativeElement.querySelector('table')).toBeNull();

    (fixture.nativeElement.querySelector('button') as HTMLButtonElement).click();
    fixture.detectChanges();

    expect(retryLoad).toHaveBeenCalledTimes(1);
    expect(fixture.nativeElement.querySelector('[role="alert"]')).toBeNull();
    expect(fixture.nativeElement.querySelector('section[aria-label="Payment history"] table')).toBeTruthy();
  });

  it('keeps the unavailable state when a retry fails again', () => {
    recordsAvailable.set(false);
    storageError.set('Student records could not be read.');
    retryLoad.and.callFake(() => storageError.set('Student records are still unavailable.'));
    const fixture = TestBed.createComponent(Fees);
    fixture.detectChanges();

    (fixture.nativeElement.querySelector('button') as HTMLButtonElement).click();
    fixture.detectChanges();

    expect(retryLoad).toHaveBeenCalledTimes(1);
    expect(fixture.nativeElement.querySelector('[role="alert"]')?.textContent).toContain('still unavailable');
    expect(fixture.nativeElement.querySelector('table')).toBeNull();
  });

  it('provides a horizontally scrollable region for the responsive payment table', () => {
    const fixture = TestBed.createComponent(Fees);
    fixture.detectChanges();

    const region = fixture.nativeElement.querySelector(
      'section[aria-label="Payment history"] [role="region"]',
    ) as HTMLElement;
    expect(region.classList.contains('scroll')).toBeTrue();
    expect(region.getAttribute('tabindex')).toBe('0');
    expect(region.querySelector('table.payment-history-table')).toBeTruthy();
  });
});
