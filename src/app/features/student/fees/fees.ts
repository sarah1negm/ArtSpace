import { CurrencyPipe, DatePipe } from '@angular/common';
import { Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { StudentService } from '../student.service';

@Component({
  selector: 'app-student-fees',
  imports: [CurrencyPipe, DatePipe, RouterLink],
  styleUrl: '../student.scss',
  template: `
    <h1>Student fees</h1>
    @if (student.loading()) {
      <p role="status" aria-live="polite">Loading fees and payment history...</p>
    } @else if (!student.recordsAvailable()) {
      <p role="alert">{{ student.storageError() }} Fee balances and payment history are unavailable until recovery succeeds.</p>
      <button type="button" (click)="student.retryLoad()">Retry loading student records</button>
    } @else {
    <p>
      Outstanding balance <strong>{{ student.outstanding() | currency: 'EGP' : 'code' }}</strong>
    </p>
    <div class="panel scroll" tabindex="0" role="region" aria-label="Fees and balances">
      <table>
        <thead>
          <tr>
            <th>Fee</th>
            <th>Type</th>
            <th>Due</th>
            <th>Amount</th>
            <th>Balance</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          @for (fee of student.fees(); track fee.id) {
            <tr>
              <th scope="row">{{ fee.label }}</th>
              <td>{{ fee.type }}</td>
              <td>{{ fee.dueDate | date: 'mediumDate' }}</td>
              <td>{{ fee.amount | currency: 'EGP' : 'code' }}</td>
              <td>{{ fee.balance | currency: 'EGP' : 'code' }}</td>
              <td>{{ fee.invoice ? (fee.invoice.paidOn ? 'Paid' : 'Unpaid') : 'Not invoiced' }}</td>
            </tr>
          }
        </tbody>
      </table>
    </div>
    <p><a routerLink="../invoices">Manage invoices</a></p>
    <section class="panel" aria-label="Payment history">
      <h2>Payment history</h2>
      <div class="scroll" tabindex="0" role="region" aria-label="Payment history records">
        <table class="payment-history-table">
          <thead>
            <tr>
              <th scope="col">Payment date</th>
              <th scope="col">Invoice / reference</th>
              <th scope="col">Fee</th>
              <th scope="col">Amount</th>
              <th scope="col">Status</th>
            </tr>
          </thead>
          <tbody>
            @for (payment of student.paymentHistory(); track payment.id) {
              <tr>
                <td>{{ payment.paidOn | date: 'mediumDate' }}</td>
                <td>{{ payment.id }}</td>
                <td>{{ payment.label }}</td>
                <td>{{ payment.amount | currency: 'EGP' : 'code' }}</td>
                <td>{{ payment.paidOn ? 'Paid' : 'Unpaid' }}</td>
              </tr>
            } @empty {
              <tr>
                <td colspan="5">No payments yet.</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
    </section>
    }
  `,
})
export class Fees {
  protected readonly student = inject(StudentService);
}
