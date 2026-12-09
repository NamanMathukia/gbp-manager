// Tests section-specific saves and supported Google chat attributes using HTTP fixtures.
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { environment } from '../../../../environments/environment';
import { ProfileEditorComponent } from './profile-editor.component';

describe('ProfileEditorComponent', () => {
  it('submits only changed fields from the selected section and reads supported chat options', async () => {
    await TestBed.configureTestingModule({
      imports: [ProfileEditorComponent],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    const fixture = TestBed.createComponent(ProfileEditorComponent);
    fixture.componentRef.setInput('businessId', 7);
    fixture.detectChanges();
    const http = TestBed.inject(HttpTestingController);
    const url = environment.apiBaseUrl + '/businesses/7/';
    http.expectOne(url + 'profile-editor').flush({
      success: true, data: { mapPinEditable: false, location: { title: 'Current name' } },
    });
    const editor = fixture.componentInstance;
    editor.draft!.title = 'Updated name';
    editor.draft!.websiteUri = 'https://example.test';
    editor.saveFields();
    const patch = http.expectOne(url + 'profile-editor');
    expect(patch.request.method).toBe('PUT');
    expect(patch.request.body).toEqual({ title: 'Updated name' });
    patch.flush({ success: true, data: { title: 'Updated name' } });
    expect(editor.draft?.websiteUri).toBe('https://example.test');

    editor.setTab('Contact');
    http.expectOne(url + 'profile-attributes').flush({ success: true, data: [
      { id: 'url_whatsapp', label: 'WhatsApp', group: 'Chat', type: 'URI', value: null },
      { id: 'has_parking', label: 'Parking', group: 'Parking', type: 'BOOL', value: null },
    ] });
    expect(editor.visibleAttributes.map(row => row.id)).toEqual(['url_whatsapp']);
    http.verify();
  });

  it('opens a linked Contact tab and loads its editable attributes', async () => {
    await TestBed.configureTestingModule({
      imports: [ProfileEditorComponent], providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    const fixture = TestBed.createComponent(ProfileEditorComponent);
    fixture.componentRef.setInput('businessId', 7);
    fixture.componentRef.setInput('initialTab', 'Contact');
    fixture.detectChanges();

    const http = TestBed.inject(HttpTestingController);
    const endpoint = environment.apiBaseUrl + '/businesses/7/';
    http.expectOne(endpoint + 'profile-editor').flush({
      success: true, data: { mapPinEditable: false, location: { title: 'Example business' } },
    });
    http.expectOne(endpoint + 'profile-attributes').flush({ success: true, data: [] });
    expect(fixture.componentInstance.activeTab).toBe('Contact');
    http.verify();
  });
});
