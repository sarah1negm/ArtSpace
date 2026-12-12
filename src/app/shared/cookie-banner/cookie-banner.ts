import { Component, inject, signal } from '@angular/core';
import { StorageService } from '../../core/services/storage.service';
import { MarketplaceMonitoring } from '../../core/services/marketplace-monitoring';

@Component({
  selector: 'app-cookie-banner',
  templateUrl: './cookie-banner.html',
  styleUrl: './cookie-banner.scss',
})
export class CookieBanner {
  private storage = inject(StorageService);
  private monitoring = inject(MarketplaceMonitoring);
  visible = signal(this.storage.getCookie('artspace_consent') === '');
  readonly error = signal('');

  choose(value: 'accepted' | 'declined') {
    this.error.set('');
    if (!this.storage.setCookie('artspace_consent', value, 365)) {
      this.error.set('Your cookie choice could not be saved. Cookies may be blocked. You can keep using Queens Art; allow site cookies and try again to remember your choice.');
      return;
    }
    this.visible.set(false);
    if (value === 'accepted') void this.monitoring.initialize();
  }
}
