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
    @if (!student.recordsAvailable()) {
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
    <section>
      <h2 id="payment-history-heading">Payment history</h2>
      @if (student.paymentHistory().length) {
        <div class="panel scroll" tabindex="0" role="region" aria-labelledby="payment-history-heading">
          <table aria-labelledby="payment-history-heading">
            <thead>
              <tr>
                <th scope="col">Invoice</th>
                <th scope="col">Fee</th>
                <th scope="col">Payment date</th>
                <th scope="col">Amount</th>
                <th scope="col">Status</th>
              </tr>
            </thead>
            <tbody>
              @for (payment of student.paymentHistory(); track payment.id) {
                <tr>
                  <th scope="row">{{ payment.id }}</th>
                  <td>{{ payment.label }}</td>
                  <td>{{ payment.paidOn | date: 'mediumDate' }}</td>
                  <td>{{ payment.amount | currency: 'EGP' : 'EGP ' }}</td>
                  <td>Paid</td>
                </tr>
              }
            </tbody>
          </table>
        </div>
      } @else {
        <p>No payments yet.</p>
      }
    </section>
    }
  `,
})
export class Fees {
  protected readonly student = inject(StudentService);
}
