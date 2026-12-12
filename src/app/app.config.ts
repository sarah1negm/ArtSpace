import { ApplicationConfig, inject, provideAppInitializer, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter } from '@angular/router';

import { provideHttpClient } from '@angular/common/http';
import { AuthService, USE_SHARED_LOGIN } from './core/services/auth.service';
import { USE_STUDENT_API } from './features/student/student-api.service';
import { routes } from './app.routes';
import { USE_MARKETPLACE_API } from './features/marketplace/marketplace-api.service';
import { LOGROCKET_APP_ID, MarketplaceMonitoring } from './core/services/marketplace-monitoring';
import { USE_ACCOUNTING_API } from './features/accounting/services/accounting.service';
import { environment } from '../environments/environment';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideHttpClient(),
    { provide: USE_SHARED_LOGIN, useValue: true },
    { provide: USE_STUDENT_API, useValue: true },
    { provide: USE_MARKETPLACE_API, useValue: true },
    { provide: USE_ACCOUNTING_API, useValue: true },
    { provide: LOGROCKET_APP_ID, useValue: environment.logRocketAppId },
    provideAppInitializer(() => inject(AuthService).restoreSession()),
    provideAppInitializer(() => { void inject(MarketplaceMonitoring).initialize(); }),
    provideRouter(routes)
  ]
};
