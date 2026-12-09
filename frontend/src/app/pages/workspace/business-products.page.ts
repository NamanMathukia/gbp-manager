import { Component, DestroyRef, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { ApiService } from '../../services/api.service';

// Defines the small catalog response consumed by this page.
interface Choice { name: string; label: string }
interface Product {
  name: string;
  offerId: string;
  contentLanguage: string;
  feedLabel: string;
  dataSource: string;
  legacyLocal?: boolean;
  productAttributes?: {
    title?: string; description?: string; link?: string; imageLink?: string; productTypes?: string[];
    price?: { amountMicros: string; currencyCode: string }; availability?: string;
  };
}
interface Catalog {
  status: 'needed' | 'declined' | 'failed' | 'expired' | 'connected';
  accounts?: Choice[];
  sources?: Choice[];
  products?: Product[];
  nextPageToken?: string;
}
// New and existing products share the same form model and validation.
function emptyProduct() {
  return {
    offerId: '', contentLanguage: 'en', feedLabel: '', dataSource: '',
    title: '', description: '', category: '', link: '', imageLink: '', price: '',
    currency: '', availability: 'IN_STOCK',
  };
}

@Component({
  imports: [FormsModule, RouterLink],
  templateUrl: './business-products.page.html',
  styleUrl: './business-products.page.scss',
})
export class BusinessProductsPage implements OnInit {
  private readonly api = inject(ApiService);
  private readonly destroy = inject(DestroyRef);
  readonly businessId = Number(inject(ActivatedRoute).snapshot.paramMap.get('businessId'));
  private readonly endpoint = `/businesses/${this.businessId}/products`;
  readonly connection = signal<Catalog['status'] | null>(null);
  readonly accounts = signal<Choice[]>([]);
  readonly sources = signal<Choice[]>([]);
  readonly products = signal<Product[]>([]);
  readonly nextToken = signal('');
  readonly loading = signal(false);
  readonly error = signal('');
  readonly notice = signal('');
  readonly category = signal('');
  readonly location = signal('');
  account = '';
  editing = false;
  draft: ReturnType<typeof emptyProduct> | null = null;

  // Load the location title independently from Merchant access.
  ngOnInit() {
    this.api.getBusinessDetail(this.businessId).pipe(takeUntilDestroyed(this.destroy)).subscribe({
      next: ({ data }) => this.location.set(data.business.location_name),
      error: () => {},
    });
    this.loadAccounts();
  }

  // Fetch the saved consent state on every visit so a prior decline survives refresh and sign-in.
  loadAccounts() {
    this.loading.set(true);
    this.error.set('');
    this.api.get<Catalog>(this.endpoint).pipe(
      takeUntilDestroyed(this.destroy), finalize(() => this.loading.set(false)),
    ).subscribe({
      next: ({ data }) => {
        this.connection.set(data.status);
        this.accounts.set(data.accounts ?? []);
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }

  // The backend creates the one-time OAuth URL and returns the browser to this location.
  authorize() {
    this.loading.set(true);
    this.error.set('');
    this.api.post<{ url: string }>(this.endpoint + '/authorize', {}).pipe(
      takeUntilDestroyed(this.destroy), finalize(() => this.loading.set(false)),
    ).subscribe({
      next: ({ data }) => window.location.assign(data.url),
      error: (error: Error) => this.error.set(error.message),
    });
  }

  // Reset when switching catalogs. Append only when continuing the current Google result.
  loadProducts(token = '') {
    if (this.loading()) return;
    this.draft = null;
    this.error.set('');
    if (!token) {
      this.products.set([]);
      this.sources.set([]);
      this.nextToken.set('');
      this.category.set('');
    }
    if (!this.account) return;
    this.loading.set(true);
    const query = new URLSearchParams({ account: this.account, page_token: token });
    this.api.get<Catalog>(this.endpoint + '?' + query).pipe(
      takeUntilDestroyed(this.destroy), finalize(() => this.loading.set(false)),
    ).subscribe({
      next: ({ data }) => {
        this.connection.set(data.status);
        this.products.set(token ? [...this.products(), ...(data.products ?? [])] : data.products ?? []);
        this.sources.set(data.sources ?? []);
        this.nextToken.set(data.nextPageToken ?? '');
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }

  // Category filtering applies to the products loaded so far.
  categories() {
    return Array.from(new Set(this.products().flatMap(product => product.productAttributes?.productTypes ?? []))).sort();
  }

  visibleProducts() {
    const category = this.category();
    return this.products().filter(product => !category || product.productAttributes?.productTypes?.includes(category));
  }

  // Read-only and legacy offers stay visible. Only products from writable sources get an Edit action.
  canEdit(product: Product) {
    return !product.legacyLocal && this.sources().some(source => source.name === product.dataSource);
  }

  add() {
    this.editing = false;
    this.error.set('');
    this.notice.set('');
    this.draft = { ...emptyProduct(), dataSource: this.sources()[0]?.name ?? '' };
  }

  // Keep SKU, language, feed label and source attached to the same product while editing.
  edit(product: Product) {
    if (!this.canEdit(product)) return;
    this.error.set('');
    this.notice.set('');
    this.editing = true;
    const fields = product.productAttributes;
    this.draft = {
      offerId: product.offerId, contentLanguage: product.contentLanguage, feedLabel: product.feedLabel,
      dataSource: product.dataSource, title: fields?.title ?? '', description: fields?.description ?? '',
      category: fields?.productTypes?.[0] ?? '', link: fields?.link ?? '', imageLink: fields?.imageLink ?? '',
      price: fields?.price ? String(Number(fields.price.amountMicros) / 1_000_000) : '',
      currency: fields?.price?.currencyCode ?? '', availability: fields?.availability ?? 'IN_STOCK',
    };
  }

  // Use separate create and update requests, and retain the form values if Google rejects a write.
  save() {
    if (!this.draft || this.loading()) return;
    this.error.set('');
    this.loading.set(true);
    const data = { account: this.account, ...this.draft };
    const request = this.editing ? this.api.put(this.endpoint, data) : this.api.post(this.endpoint, data);
    request.pipe(takeUntilDestroyed(this.destroy), finalize(() => this.loading.set(false))).subscribe({
      next: ({ message }) => {
        this.notice.set(message);
        this.draft = null;
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }
}
