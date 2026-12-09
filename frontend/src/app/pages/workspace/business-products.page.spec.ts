import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { vi } from 'vitest';
import { ApiService } from '../../services/api.service';
import { BusinessProductsPage } from './business-products.page';

describe('BusinessProductsPage', () => {
  it('loads a connected catalog and submits the selected product to its original source', async () => {
    const source = 'accounts/456/dataSources/12';
    const api = {
      getBusinessDetail: vi.fn().mockReturnValue(of({ data: { business: { location_name: 'Fixture shop' } } })),
      get: vi.fn()
        .mockReturnValueOnce(of({ data: { status: 'connected', accounts: [{ name: 'accounts/456', label: 'Fixture catalog' }] } }))
        .mockReturnValueOnce(of({ data: {
          status: 'connected', sources: [{ name: source, label: 'API source' }],
          products: [{ name: 'product1', offerId: 'SKU1', contentLanguage: 'en', feedLabel: 'IN',
            dataSource: source, productAttributes: { title: 'Fixture product' } }],
        } })),
      put: vi.fn().mockReturnValue(of({ message: 'Product submitted.' })),
    };
    await TestBed.configureTestingModule({
      imports: [BusinessProductsPage],
      providers: [provideRouter([]), { provide: ApiService, useValue: api }, {
        provide: ActivatedRoute, useValue: { snapshot: { paramMap: convertToParamMap({ businessId: '79' }) } },
      }],
    }).compileComponents();

    const fixture = TestBed.createComponent(BusinessProductsPage);
    fixture.detectChanges();
    await fixture.whenStable();
    const select: HTMLSelectElement = fixture.nativeElement.querySelector('select');
    select.value = 'accounts/456';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    expect(api.get).toHaveBeenLastCalledWith('/businesses/79/products?account=accounts%2F456&page_token=');
    expect(fixture.nativeElement.textContent).toContain('Fixture product');

    const edit = Array.from(fixture.nativeElement.querySelectorAll('button') as NodeListOf<HTMLButtonElement>)
      .find(button => button.textContent?.trim() === 'Edit product')!;
    edit.click();
    fixture.detectChanges();
    expect(fixture.componentInstance.draft?.dataSource).toBe(source);
    fixture.componentInstance.save();
    expect(api.put).toHaveBeenCalledWith('/businesses/79/products', expect.objectContaining({
      account: 'accounts/456', dataSource: source, offerId: 'SKU1',
    }));
  });
});
