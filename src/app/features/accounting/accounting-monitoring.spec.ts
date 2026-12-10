import { TestBed } from '@angular/core/testing';
import { MarketplaceMonitoring } from '../../core/services/marketplace-monitoring';
import { AccountingMetric, AccountingMonitoring } from './accounting-monitoring';

describe('AccountingMonitoring', () => {
  it('sends each Accounting metric through the shared consent-aware LogRocket service', () => {
    const measure = jasmine.createSpy('measure');
    TestBed.configureTestingModule({ providers: [{ provide: MarketplaceMonitoring, useValue: { measure } }] });
    const monitoring = TestBed.inject(AccountingMonitoring);
    const metrics: AccountingMetric[] = [
      'accounting_dashboard_load_ms',
      'accounting_payroll_report_ms',
      'accounting_payout_process_ms',
    ];

    metrics.forEach((metric, index) => monitoring.measure(metric, 100 + index, index !== 1));

    expect(measure.calls.allArgs()).toEqual([
      ['accounting_dashboard_load_ms', 100, true],
      ['accounting_payroll_report_ms', 101, false],
      ['accounting_payout_process_ms', 102, true],
    ]);
  });
});
