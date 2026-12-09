// Verifies the selected destination is carried through upload and back to its gallery.
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter, Router } from '@angular/router';
import { vi } from 'vitest';
import { environment } from '../../../../environments/environment';
import { BusinessPhotoUploadPage } from './business-photo-upload.page';

describe('BusinessPhotoUploadPage', () => {
  it('submits the photo to the location in the route and returns to its business gallery', async () => {
    const route = { snapshot: {
      paramMap: convertToParamMap({ businessId: '7' }),
      queryParamMap: convertToParamMap({ photoSource: 'customers' }),
    } };
    await TestBed.configureTestingModule({
      imports: [BusinessPhotoUploadPage],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), { provide: ActivatedRoute, useValue: route }],
    }).compileComponents();
    const router = TestBed.inject(Router);
    const navigate = vi.spyOn(router, 'navigate').mockResolvedValue(true);
    const fixture = TestBed.createComponent(BusinessPhotoUploadPage);
    const http = TestBed.inject(HttpTestingController);
    fixture.detectChanges();
    const locationUrl = environment.apiBaseUrl + '/businesses/7';
    http.expectOne(locationUrl).flush({ success: true, data: { business: { id: 7, location_name: 'Example business' } } });
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Example business');

    const page = fixture.componentInstance;
    page.selected = new File(['fixture'], 'photo.png', { type: 'image/png' });
    page.category = 'PRODUCT';
    page.upload();
    const request = http.expectOne(locationUrl + '/photos');
    expect(request.request.method).toBe('POST');
    expect(request.request.body.get('category')).toBe('PRODUCT');
    expect(request.request.body.get('file').name).toBe('photo.png');
    request.flush({ success: true, message: 'Photo submitted.', data: { id: 'photo-1' } });

    expect(navigate).toHaveBeenCalledWith(['/businesses'], {
      queryParams: { location: 7, view: 'photos', photoSource: 'business' },
      state: { photoNotice: 'Photo submitted.' },
      replaceUrl: true,
    });
    http.verify();
  });
});
