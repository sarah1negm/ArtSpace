import { inject } from '@angular/core';
import { Routes, CanActivateFn, Router } from '@angular/router';

const galleryEntryGuard: CanActivateFn = (route) => {
  const fromHome = route.queryParamMap.get('entry') === 'home';
  const justPosted = !!route.queryParamMap.get('posted');
  return fromHome || justPosted || inject(Router).createUrlTree(['/']);
};

export const MARKETPLACE_ROUTES: Routes = [
  {
    path: '',
    pathMatch: 'full',
    canActivate: [galleryEntryGuard],
    loadComponent: () => import('./gallery/gallery').then((m) => m.Gallery),
  },
  { path: 'cart', loadComponent: () => import('./cart/cart').then((m) => m.Cart) },
  { path: ':id', loadComponent: () => import('./details/details').then((m) => m.ArtworkDetails) },
];
