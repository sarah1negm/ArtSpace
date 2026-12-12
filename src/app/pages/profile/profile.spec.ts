import { ComponentFixture, TestBed } from '@angular/core/testing';
import { signal, WritableSignal } from '@angular/core';
import { provideRouter, Router } from '@angular/router';

import { Profile } from './profile';
import { AuthService } from '../../core/services/auth.service';
import { StudentService } from '../../features/student/student.service';
import { User } from '../../core/models/user.model';

describe('Profile', () => {
  let component: Profile;
  let fixture: ComponentFixture<Profile>;
  let user: WritableSignal<User | null>;
  let deleteServerProfile: jasmine.Spy;
  let auth: { currentUser: typeof user; role: () => string | null; sharedLogin: boolean; deleteServerProfile: jasmine.Spy };

  beforeEach(async () => {
    user = signal({
      id: 'student-1', username: 'student1', name: 'Student One', email: 'student@example.test',
      picture: '', passwordHash: '', cardLast4: '1234', preferences: { theme: 'light', newsletter: false }, role: 'student',
    });
    deleteServerProfile = jasmine.createSpy('deleteServerProfile');
    auth = { currentUser: user, role: () => user()?.role ?? null, sharedLogin: true, deleteServerProfile };
    await TestBed.configureTestingModule({
      imports: [Profile],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: auth },
        { provide: StudentService, useValue: { artworks: signal([]), loadStatus: signal('loaded'), storageError: signal('') } },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(Profile);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });

  it('asks for confirmation and the current password before deleting', () => {
    (fixture.nativeElement as HTMLElement).querySelector<HTMLButtonElement>('.danger-btn')!.click();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Delete your account?');
    expect(fixture.nativeElement.querySelector('#delete-password')).not.toBeNull();
    expect(deleteServerProfile).not.toHaveBeenCalled();
  });

  it('shows a server refusal and keeps the signed-in profile', async () => {
    deleteServerProfile.and.resolveTo({ ok: false, error: 'Accounts with sales cannot be deleted.' });
    component.beginDelete();
    component.deletePassword.set('correct-password');
    await component.deleteAccount();
    fixture.detectChanges();
    expect(deleteServerProfile).toHaveBeenCalledOnceWith('correct-password');
    expect(fixture.nativeElement.querySelector('[role="alert"]')?.textContent).toContain('Accounts with sales');
    expect(user()).not.toBeNull();
  });

  it('navigates home after the account is deleted', async () => {
    deleteServerProfile.and.callFake(async () => {
      user.set(null);
      return { ok: true, error: '' };
    });
    const router = TestBed.inject(Router);
    spyOn(router, 'navigateByUrl').and.resolveTo(true);
    component.beginDelete();
    component.deletePassword.set('correct-password');
    await component.deleteAccount();
    expect(user()).toBeNull();
    expect(router.navigateByUrl).toHaveBeenCalledOnceWith('/');
  });
});
