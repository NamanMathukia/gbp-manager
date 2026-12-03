import { DatePipe } from '@angular/common';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Observable, catchError, finalize, of, switchMap, tap } from 'rxjs';
import { ApiService, BusinessItem, ChangeHistoryItem, DashboardSummaryData, ReviewData } from './services/api.service';

interface ConnectedAccount {
  id: number;
  name: string;
  email: string;
  status: string;
  connected_at: string;
}

@Component({
  imports: [DatePipe, RouterLink],
  templateUrl: './live-workspace.page.html',
})
export class LiveWorkspacePage {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(ApiService);
  private readonly destroyRef = inject(DestroyRef);
  readonly screen = this.route.snapshot.data['screen'];
  readonly summary = signal<DashboardSummaryData | null>(null);
  readonly accounts = signal<ConnectedAccount[]>([]);
  readonly businesses = signal<BusinessItem[]>([]);
  readonly business = signal<BusinessItem | null>(null);
  readonly reviews = signal<ReviewData[]>([]);
  readonly changes = signal<ChangeHistoryItem[]>([]);
  readonly error = signal('');
  readonly importError = signal<{ accountId: number; message: string } | null>(null);
  readonly notice = signal('');
  readonly busy = signal(false);
  readonly connecting = signal(false);
  readonly connectUrl = this.api.baseUrl + '/accounts/oauth-redirect';

  constructor() {
    const connection = this.route.snapshot.queryParamMap.get('connection');
    if (connection === 'success') this.notice.set('Google account connected. Import locations to populate your dashboard.');
    if (connection === 'failed') this.notice.set('Google connection failed or was cancelled. Try connecting again.');
    this.route.queryParamMap.pipe(
      switchMap(params => {
        this.error.set('');
        this.busy.set(true);
        this.business.set(null);
        const id = Number(params.get('location'));
        const businessId = Number(params.get('business')) || undefined;
        const loaders: Record<string, () => Observable<unknown>> = {
          dashboard: () => this.api.getDashboardSummary().pipe(this.assign(this.summary)),
          'google-accounts': () => this.api.get<ConnectedAccount[]>('/accounts').pipe(this.assign(this.accounts)),
          businesses: () => id
            ? this.api.getBusinessDetail(id).pipe(this.assign(this.business, data => data.business))
            : this.api.getBusinesses(params.get('q') ?? undefined).pipe(this.assign(this.businesses)),
          reviews: () => this.api.getReviews().pipe(this.assign(this.reviews)),
          'change-history': () => this.api.getChangeHistory({ business_id: businessId }).pipe(this.assign(this.changes)),
        };
        const load = loaders[this.screen];
        return (load ? load() : of(null)).pipe(
          catchError(error => { this.error.set(error.message); return of(null); }),
          finalize(() => this.busy.set(false)),
        );
      }),
      takeUntilDestroyed(),
    ).subscribe();
  }

  private assign<T, R = T>(target: { set(value: R): void }, transform?: (value: T) => R) {
    return tap<{ data: T }>(response => target.set(transform ? transform(response.data) : response.data as unknown as R));
  }

  importLocations(id: number) {
    this.perform(() => this.api.post<{ imported: number }>('/accounts/' + id + '/import', {})
      .pipe(tap(result => this.notice.set('Locations imported: ' + result.data.imported))),
      error => this.importError.set({ accountId: id, message: error.message }));
  }

  disconnect(id: number) {
    this.perform(() => this.api.disconnectGoogleAccount(id).pipe(tap(() => {
      this.accounts.update(accounts => accounts.filter(account => account.id !== id));
      this.notice.set('Account disconnected from this workspace.');
    })));
  }

  private perform(operation: () => Observable<unknown>, onError = (error: Error) => this.error.set(error.message)) {
    if (this.connecting()) return;
    this.connecting.set(true);
    this.importError.set(null);
    this.error.set('');
    this.notice.set('');
    operation().pipe(finalize(() => this.connecting.set(false)), takeUntilDestroyed(this.destroyRef))
      .subscribe({ error: onError });
  }
}
