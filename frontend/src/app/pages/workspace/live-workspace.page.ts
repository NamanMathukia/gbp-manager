import { ProfileEditorComponent } from './profile-editor/profile-editor.component';
import { FormsModule } from '@angular/forms';
import { DatePipe } from '@angular/common';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Observable, catchError, finalize, forkJoin, of, switchMap, tap } from 'rxjs';
import { ApiService, BusinessItem, ChangeHistoryItem, DashboardSummaryData, ReviewData, ReviewReplyPolicy, PostData } from '../../services/api.service';

interface ConnectedAccount {
  id: number;
  name: string;
  email: string;
  status: string;
  connected_at: string;
}

@Component({
  imports: [DatePipe, RouterLink, FormsModule, ProfileEditorComponent],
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
  readonly posts = signal<PostData[]>([]);
  readonly googleUpdates = signal<{ changes: Partial<BusinessItem>; diff_mask: string; pending_mask: string } | null>(null);
  readonly settingsReady = signal(false);
  policies: ReviewReplyPolicy[] = [];
  automaticAvailable = false;
  automaticConsent: Record<number, boolean> = {};
  showProfileEditor = false;
  profileDraft: { location_name: string; website_url: string; profile_description: string; phone_number: string } | null = null;
  replyDrafts: Record<number, string> = {};
  postDraft = { summary: '', time: '', photo: '', action: 'NONE', actionUrl: '' };
  selectedLocations = new Set<number>();
  showPosts = false;
  reviewRating = 0;
  reviewReplyStatus = '';
  historyStatus = '';
  historySearch = '';
  locationSyncStatus = '';
  settings = { auto_sync_enabled: false, sync_interval_minutes: 60 };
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
        this.profileDraft = null;
        this.showProfileEditor = false;
        this.googleUpdates.set(null);
        this.showPosts = false;
        const id = Number(params.get('location'));
        const businessId = Number(params.get('business')) || undefined;
        const loaders: Record<string, () => Observable<unknown>> = {
          dashboard: () => this.api.getDashboardSummary().pipe(this.assign(this.summary)),
          'google-accounts': () => this.api.get<ConnectedAccount[]>('/accounts').pipe(this.assign(this.accounts)),
          businesses: () => id
            ? this.api.getBusinessDetail(id).pipe(this.assign(this.business, data => data.business))
            : this.api.getBusinesses(params.get('q') ?? undefined).pipe(this.assign(this.businesses)),
          settings: () => forkJoin({ settings: this.api.getSettings(), policies: this.api.getReviewPolicies() })
            .pipe(tap(({ settings, policies }) => {
              this.settings = { auto_sync_enabled: settings.data.auto_sync_enabled,
                sync_interval_minutes: settings.data.sync_interval_minutes };
              this.policies = policies.data.policies;
              this.automaticAvailable = policies.data.live_automatic_available;
              this.settingsReady.set(true);
            })),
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

  reloadProfileSummary(id: number) {
    this.perform(() => this.api.getBusinessDetail(id).pipe(tap(result => this.business.set(result.data.business))));
  }

  editProfile(location: BusinessItem) {
    this.profileDraft = { location_name: location.location_name, website_url: location.website_url ?? '',
      profile_description: location.profile_description ?? '', phone_number: location.phone_number ?? '' };
  }

  saveProfile(id: number) {
    if (!this.profileDraft) return;
    const location = this.business();
    const fields = location ? Object.fromEntries(Object.entries(this.profileDraft).filter(
      ([key, value]) => value !== (location[key as keyof typeof location] ?? ''),
    )) : this.profileDraft;
    if (!Object.keys(fields).length) {
      this.profileDraft = null;
      return;
    }
    this.perform(() => this.api.updateBusiness(id, fields).pipe(tap(result => {
      this.business.set(result.data);
      this.profileDraft = null;
      this.notice.set(result.message);
    })));
  }

  checkGoogleUpdates(id: number) {
    this.perform(() => this.api.get<NonNullable<ReturnType<typeof this.googleUpdates>>>('/businesses/' + id + '/google-updates')
      .pipe(this.assign(this.googleUpdates)));
  }

  reviewGoogleUpdates(location: BusinessItem) {
    const changes = this.googleUpdates()?.changes;
    if (!changes) return;
    this.showProfileEditor = false;
    this.editProfile({ ...location, ...changes });
  }

  syncProfile(id: number) {
    this.perform(() => this.api.post<BusinessItem>('/businesses/' + id + '/sync', {}).pipe(tap(result => {
      this.business.set(result.data);
      this.notice.set(result.message);
    })));
  }

  importReviews(id: number) {
    this.perform(() => this.api.post<{ imported: number }>('/businesses/' + id + '/reviews/import', {})
      .pipe(tap(result => this.notice.set('Reviews imported: ' + result.data.imported))));
  }

  editReply(review: ReviewData) {
    this.replyDrafts[review.id] = review.reply_comment ?? '';
  }

  previewReply(review: ReviewData) {
    this.perform(() => this.api.previewReviewReply(review.id)
      .pipe(tap(result => { this.replyDrafts[review.id] = result.data.draft; })));
  }

  cancelReply(id: number) {
    delete this.replyDrafts[id];
  }

  saveReply(id: number) {
    const comment = this.replyDrafts[id]?.trim();
    if (!comment) return;
    this.perform(() => this.api.replyToReview(id, comment).pipe(tap(result => {
      this.reviews.update(rows => rows.map(row => row.id === id ? { ...row, ...result.data } : row));
      delete this.replyDrafts[id];
      this.notice.set('Reply published to Google.');
    })));
  }

  loadPosts() {
    this.showPosts = !this.showPosts;
    if (this.showPosts) this.perform(() => this.api.getPosts().pipe(this.assign(this.posts)));
  }

  setLocation(id: number, checked: boolean) {
    if (checked) this.selectedLocations.add(id);
    else this.selectedLocations.delete(id);
  }

  createPost() {
    const { summary, time, photo, action, actionUrl } = this.postDraft;
    this.perform(() => this.api.createPost({
      summary, scheduled_at: time ? new Date(time).toISOString() : null,
      media_type: photo ? 'PHOTO' : 'NONE', media_url: photo || undefined,
      call_to_action_type: action, call_to_action_url: actionUrl || undefined,
      business_ids: [...this.selectedLocations],
    }).pipe(tap(result => {
      this.posts.update(items => [result.data, ...items]);
      this.postDraft = { summary: '', time: '', photo: '', action: 'NONE', actionUrl: '' };
      this.selectedLocations.clear();
      this.notice.set(result.message);
    })));
  }

  publishPost(id: number) {
    this.perform(() => this.api.publishPostNow(id).pipe(tap(result => {
      this.posts.update(items => items.map(item => item.id === id ? result.data : item));
      this.notice.set(result.data.status === 'published' ? 'Post published.' : 'Check publication status for each location.');
    })));
  }

  cancelPost(id: number) {
    this.perform(() => this.api.deletePost(id).pipe(tap(() => {
      this.posts.update(items => items.map(item => item.id === id ? { ...item, status: 'cancelled' } : item));
      this.notice.set('Post cancelled.');
    })));
  }

  get visibleBusinesses() {
    return this.businesses().filter(item => !this.locationSyncStatus || item.sync_status === this.locationSyncStatus);
  }

  get visibleReviews() {
    return this.reviews().filter(item => (!this.reviewRating || item.star_rating === this.reviewRating)
      && (!this.reviewReplyStatus || item.reply_status === this.reviewReplyStatus));
  }

  get visibleChanges() {
    const search = this.historySearch.trim().toLowerCase();
    return this.changes().filter(item => (!this.historyStatus || item.status === this.historyStatus)
      && [item.location_name, item.action_type, item.field_name].some(value => value?.toLowerCase().includes(search) || !search));
  }

  exportHistory() {
    const cell = (value: string) => '"' + (/^[\s]*[=+@-]|^[\t\r\n]/.test(value) ? "'" + value : value).replaceAll('"', '""') + '"';
    const rows = this.visibleChanges.map(change => [
      change.created_at, change.location_name || 'Google account', change.action_type,
      change.previous_value ?? '', change.new_value ?? '', change.status,
    ]);
    const csv = [['Timestamp', 'Business', 'Change', 'Previous value', 'New value', 'Status'], ...rows]
      .map(row => row.map(cell).join(',')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    link.download = 'profile-change-history.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  }

  updateReplyMode(policy: ReviewReplyPolicy, mode: ReviewReplyPolicy['mode']) {
    policy.mode = mode;
    if (mode === 'manual') policy.delivery = 'review';
    if (mode !== 'template') policy.template = null;
    this.automaticConsent[policy.rating] = false;
  }

  saveReplyPolicy(policy: ReviewReplyPolicy) {
    this.perform(() => this.api.updateReviewPolicy(policy, !!this.automaticConsent[policy.rating])
      .pipe(tap(result => {
        this.policies = this.policies.map(item => item.rating === policy.rating ? result.data : item);
        this.automaticConsent[policy.rating] = false;
        this.notice.set(`${policy.rating}-star reply preferences saved.`);
      })));
  }

  saveSettings() {
    this.perform(() => this.api.updateSettings(this.settings)
      .pipe(tap(() => this.notice.set('Workspace preferences saved.'))));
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
