// Exercises an authenticated workspace action through the normal Angular component and HTTP entry point.
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { environment } from '../../../environments/environment';
import { LiveWorkspacePage } from './live-workspace.page';
import { WorkspaceSession } from '../../services/workspace-session';

describe('LiveWorkspacePage', () => {
  it('imports reviews from the selected business using the authenticated API', async () => {
    const params = convertToParamMap({ location: '7' });
    await TestBed.configureTestingModule({
      imports: [LiveWorkspacePage],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), {
        provide: ActivatedRoute,
        useValue: { snapshot: { data: { screen: 'businesses' }, queryParamMap: params }, queryParamMap: of(params) },
      }],
    }).compileComponents();
    const session = TestBed.inject(WorkspaceSession);
    session.user.set({ email: 'user@example.test', name: 'Test user', csrf: 'test-csrf' });
    const fixture = TestBed.createComponent(LiveWorkspacePage);
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(environment.apiBaseUrl + '/businesses/7').flush({
      success: true, data: { business: { id: 7, location_name: 'Authorized location', sync_status: 'synced' } },
    });
    fixture.detectChanges();
    const buttons = Array.from(fixture.nativeElement.querySelectorAll('button')) as HTMLButtonElement[];
    buttons.find(button => button.textContent?.trim() === 'Import reviews')!.click();
    const request = http.expectOne(environment.apiBaseUrl + '/businesses/7/reviews/import');
    expect(request.request.method).toBe('POST');
    expect(request.request.withCredentials).toBe(true);
    expect(request.request.headers.get('X-CSRF-Token')).toBe('test-csrf');
    request.flush({ success: true, data: { imported: 2 } });
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Reviews imported: 2');
    http.verify();
  });
});
