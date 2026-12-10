import { Injectable, inject } from '@angular/core';
import { MarketplaceMetric, MarketplaceMonitoring } from '../../core/services/marketplace-monitoring';

/**
 * The three Accounting performance metrics sent to LogRocket as custom events.
 * Each event carries only `duration_ms` and `success`. Nothing about payroll, people or
 * money is ever sent.
 *
 * - accounting_dashboard_load_ms: opening Accounting until the four dashboard requests have all returned.
 * - accounting_payroll_report_ms: generating a monthly salary report (request until it is saved and returned).
 * - accounting_payout_process_ms: processing a seller payout (single, per student or all pending).
 */
export type AccountingMetric =
  | 'accounting_dashboard_load_ms'
  | 'accounting_payroll_report_ms'
  | 'accounting_payout_process_ms';

@Injectable({ providedIn: 'root' })
export class AccountingMonitoring {
  // Reuse the shared LogRocket setup (consent check, privacy settings, lazy SDK, event buffer)
  // instead of initialising a second SDK. Its metric type is a closed union owned by Person 2,
  // so the names are cast here rather than editing their file.
  private readonly shared = inject(MarketplaceMonitoring);

  measure(metric: AccountingMetric, started: number, success: boolean): void {
    this.shared.measure(metric as unknown as MarketplaceMetric, started, success);
  }
}
