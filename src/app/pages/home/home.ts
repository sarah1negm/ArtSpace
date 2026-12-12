import { Component, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/services/auth.service';
import { ListingsService } from '../../features/marketplace/listings.service';

@Component({
  selector: 'app-home',
  imports: [RouterLink],
  templateUrl: './home.html',
  styleUrl: './home.scss',
})
export class Home {
  auth = inject(AuthService);
  readonly listings = inject(ListingsService);
  readonly studentListings = this.listings.studentListings;

  features = [
    { icon: '🎨', title: 'For students', text: 'Manage your courses and studio fees, and list your artwork for sale.' },
    { icon: '🖼️', title: 'For art lovers', text: 'Browse, search and buy original paintings and prints from student artists.' },
    { icon: '📊', title: 'For the school', text: 'Accounting, payroll, seller payouts and budgets with clear charts.' },
  ];

}
