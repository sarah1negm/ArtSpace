import { inject } from '@angular/core';
import { Routes } from '@angular/router';
import { USE_ACCOUNTING_API } from './accounting-api.token';
import { AccountingApiService } from './services/accounting-api.service';
import { AccountingService } from './services/accounting.service';

export const ACCOUNTING_ROUTES: Routes = [
  {
    path: '',
    providers: [
      {
        // Laravel-backed data in the running app; the root browser-record service otherwise (unit tests).
        provide: AccountingService,
        useFactory: () =>
          inject(USE_ACCOUNTING_API) ? inject(AccountingApiService) : inject(AccountingService, { skipSelf: true }),
      },
    ],
    loadComponent: () => import('./accounting-shell').then((m) => m.AccountingShell),
    children: [
      {
        path: '',
        pathMatch: 'full',
        title: 'Accounting Dashboard | Queens Art',
        loadComponent: () => import('./dashboard/dashboard').then((m) => m.Dashboard),
      },
      {
        path: 'payroll',
        title: 'Staff Payroll | Queens Art',
        loadComponent: () => import('./payroll/payroll').then((m) => m.Payroll),
      },
      {
        path: 'payouts',
        title: 'Seller Payouts | Queens Art',
        loadComponent: () => import('./seller-payouts/seller-payouts').then((m) => m.SellerPayouts),
      },
      {
        path: 'budget',
        title: 'Department Budget | Queens Art',
        loadComponent: () =>
          import('./department-budget/department-budget').then((m) => m.DepartmentBudget),
      },
      { path: '**', redirectTo: '' },
    ],
  },
];
