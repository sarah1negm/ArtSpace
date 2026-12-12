import { ComponentFixture, DeferBlockBehavior, DeferBlockState, TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
import { Home } from './home';
import { StudentService } from '../../features/student/student.service';
import { USE_MARKETPLACE_API } from '../../features/marketplace/marketplace-api.service';

const apiListings = [
  { id: 'art-1', title: 'First artwork', artist: 'Artist One', description: 'One', price: 100, imageUrl: '/api/artwork-images/one.jpg', category: 'Painting' as const },
  { id: 'art-2', title: 'Second artwork', artist: 'Artist Two', description: 'Two', price: 200, imageUrl: '/api/artwork-images/two.jpg', category: 'Print' as const },
  { id: 'art-3', title: 'Third artwork', artist: 'Artist Three', description: 'Three', price: 300, imageUrl: '/api/artwork-images/three.jpg', category: 'Other' as const },
  { id: 'art-4', title: 'Fourth artwork', artist: 'Artist Four', description: 'Four', price: 400, imageUrl: '/api/artwork-images/four.jpg', category: 'Painting' as const },
];

describe('Home', () => {
  let fixture: ComponentFixture<Home>;

  beforeEach(async () => {
    localStorage.clear();
    sessionStorage.clear();
    const studentApi = {
      publicListings: signal(apiListings),
      listingsError: signal(''),
      listingsReady: signal(true),
      retryLoad: jasmine.createSpy('retryLoad'),
    };
    await TestBed.configureTestingModule({
      deferBlockBehavior: DeferBlockBehavior.Manual,
      imports: [Home],
      providers: [
        provideRouter([]),
        { provide: USE_MARKETPLACE_API, useValue: true },
        { provide: StudentService, useValue: studentApi },
      ],
    }).compileComponents();
    fixture = TestBed.createComponent(Home);
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });

  it('shows Login and Sign up buttons when logged out', () => {
    const text = (fixture.nativeElement as HTMLElement).textContent ?? '';
    expect(text).toContain('Login');
    expect(text).toContain('Sign up');
  });

  it('shows at most three API-backed artworks and a See all link', async () => {
    const blocks = await fixture.getDeferBlocks();
    await blocks[0].render(DeferBlockState.Complete);
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;
    const images = element.querySelectorAll<HTMLImageElement>('.previews img');
    expect(images.length).toBe(3);
    expect(Array.from(images).map(image => image.alt)).toEqual([
      'First artwork', 'Second artwork', 'Third artwork',
    ]);
    expect(Array.from(images).map(image => image.getAttribute('src'))).toEqual([
      '/api/artwork-images/one.jpg', '/api/artwork-images/two.jpg', '/api/artwork-images/three.jpg',
    ]);
    const seeAll = element.querySelector<HTMLAnchorElement>('.previews a.btn.primary');
    expect(seeAll?.textContent?.trim()).toBe('See all');
    expect(seeAll?.getAttribute('href')).toBe('/gallery?entry=home');
  });
});
