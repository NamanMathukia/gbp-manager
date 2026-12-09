// Verifies the workspace sidebar exposes the expected destinations in order.
import { provideHttpClient } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { AppComponent } from './app.component';

describe('AppComponent', () => {
  it('shows the eight workspace links in the required order', async () => {
    await TestBed.configureTestingModule({
      imports: [AppComponent],
      providers: [provideRouter([]), provideHttpClient()],
    }).compileComponents();

    const fixture = TestBed.createComponent(AppComponent);
    fixture.detectChanges();
    const links = Array.from(fixture.nativeElement.querySelectorAll('nav a')) as HTMLAnchorElement[];

    expect(links.map(link => link.textContent?.trim())).toEqual([
      'Dashboard', 'Businesses', 'Reviews', 'Posts', 'Notifications', 'Change History', 'Google Accounts', 'Settings',
    ]);
    expect(links.map(link => link.getAttribute('href'))).toEqual([
      '/dashboard', '/businesses', '/reviews', '/posts', '/notifications', '/change-history', '/google-accounts', '/settings',
    ]);
  });
});

