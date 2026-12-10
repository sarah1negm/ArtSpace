import { InjectionToken } from '@angular/core';

/** True in the running app (Laravel is the source of truth); false in unit tests (browser records). */
export const USE_ACCOUNTING_API = new InjectionToken<boolean>('Use Laravel accounting APIs', {
  providedIn: 'root',
  factory: () => false,
});
