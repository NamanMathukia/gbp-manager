import { DatePipe, NgTemplateOutlet } from '@angular/common';
import { Component, ElementRef, Injector, ViewChild, afterNextRender, inject } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { IonIcon } from '@ionic/angular';
import { Account, Business, Change, DemoWorkspace, Post, Review } from './demo-workspace';

interface Metric {
  label: string;
  value: number | string;
  note: string;
}

@Component({
  selector: 'app-workspace-page',
  imports: [DatePipe, NgTemplateOutlet, FormsModule, RouterLink, IonIcon],
  templateUrl: './workspace.page.html',
})
export class WorkspacePage {
  @ViewChild('dialog', { static: true }) private dialog!: ElementRef<HTMLDialogElement>;
  readonly data = inject(DemoWorkspace);
  private readonly route = inject(ActivatedRoute);
  private readonly injector = inject(Injector);
  readonly screen = this.route.snapshot.data['screen'];
  query = '';
  businessFilter = 0;
  accountFilter = 0;
  status = '';
  source = '';
  days = 30;
  sort = 'recent';
  rating = 0;
  notice = '';
  modal: 'edit' | 'change' | 'account' | 'connect' | 'disconnect' | 'reply' | 'post' = 'edit';
  business?: Business;
  change?: Change;
  account?: Account;
  review?: Review;
  profileDraft = { phone: '', website: '', description: '' };
  accountDraft = { name: '', email: '' };
  reply = '';
  postDraft = { summary: '', scheduledAt: '', media: 'None' as Post['media'], mediaUrl: '' };
  destinations = new Set<number>();
  postError = '';
  showPosts = false;

  constructor() {
    this.route.queryParamMap.pipe(takeUntilDestroyed()).subscribe(params => {
      this.query = params.get('q') ?? '';
      this.businessFilter = Number(params.get('business')) || 0;
      this.accountFilter = Number(params.get('account')) || 0;
      this.status = params.has('issues') ? 'Needs attention' : '';
      this.notice = '';
      if (this.screen === 'google-accounts' && params.has('connect')) this.openConnect();
    });
  }

  get selectedBusiness() {
    const id = Number(this.route.snapshot.queryParamMap.get('location'));
    return this.data.businesses.find(business => business.id === id);
  }

  get visibleBusinesses() {
    const query = this.query.trim().toLowerCase();
    const items = this.data.businesses.filter(business =>
      (!query || [business.name, business.category, business.location].some(value => value.toLowerCase().includes(query)))
      && (!this.status || business.status === this.status)
      && (!this.accountFilter || business.accountId === this.accountFilter));
    return items.sort((a, b) => this.sort === 'name' ? a.name.localeCompare(b.name)
      : (b.syncedAt?.getTime() ?? 0) - (a.syncedAt?.getTime() ?? 0));
  }

  get visibleChanges() {
    const query = this.query.trim().toLowerCase();
    const earliest = Date.now() - this.days * 86_400_000;
    return this.data.changes.filter(change =>
      (!query || [this.data.businessName(change.businessId), change.field].some(value => value.toLowerCase().includes(query)))
      && (!this.businessFilter || change.businessId === this.businessFilter)
      && (!this.source || change.source === this.source)
      && (!this.status || change.status === this.status)
      && (!this.days || change.at.getTime() >= earliest));
  }

  get visibleReviews() {
    return this.data.reviews.filter(review =>
      (!this.businessFilter || review.businessId === this.businessFilter)
      && (!this.rating || review.rating === this.rating)
      && (!this.status || (this.status === 'replied' ? !!review.reply : !review.reply)));
  }

  get metrics(): Metric[] {
    const { businesses, accounts, changes, reviews } = this.data;
    const active = accounts.filter(account => account.status !== 'Disconnected').length;
    const synced = businesses.filter(business => business.status === 'Synced').length;
    const issues = businesses.filter(business => business.status === 'Needs attention').length;
    const last = Math.max(0, ...businesses.map(business => business.syncedAt?.getTime() ?? 0));
    const lastSync = last ? this.elapsed(new Date(last)) : 'Never';
    switch (this.screen) {
      case 'dashboard':
        return [
          { label: 'Total Businesses', value: businesses.length, note: 'Managed locations' },
          { label: 'Connected Google Accounts', value: active, note: 'Workspace connections' },
          { label: 'Last Successful Sync', value: lastSync, note: 'Latest business update' },
          { label: 'Sync Issues', value: issues, note: issues ? 'Review recommended' : 'All clear' },
        ];
      case 'businesses':
        return [
          { label: 'Total Businesses', value: businesses.length, note: 'Across all accounts' },
          { label: 'Successfully synced', value: synced, note: 'Profiles up to date' },
          { label: 'Sync Issues', value: issues, note: 'Locations requiring attention' },
          { label: 'Last Sync', value: lastSync, note: 'Latest successful sync' },
        ];
      case 'change-history':
        return [
          { label: 'Total changes', value: changes.length, note: 'All recorded updates' },
          { label: 'Platform-originated', value: changes.filter(change => change.source === 'Platform').length, note: 'Entered in this workspace' },
          { label: 'Google-originated', value: changes.filter(change => change.source === 'Google').length, note: 'Detected from Google' },
          { label: 'Failed or pending', value: changes.filter(change => change.status !== 'Synced').length, note: 'Requires attention' },
        ];
      case 'google-accounts':
        return [
          { label: 'Connected accounts', value: active, note: 'Workspace connections' },
          { label: 'Requiring attention', value: accounts.filter(account => account.status === 'Attention required').length, note: 'Reauthorization needed' },
          { label: 'Accessible locations', value: businesses.filter(business => this.connection(business) === 'Connected').length, note: 'Across authorized accounts' },
        ];
      case 'reviews':
        return [
          { label: 'Total reviews', value: reviews.length, note: 'Across all locations' },
          { label: 'Average rating', value: (reviews.reduce((total, review) => total + review.rating, 0) / reviews.length).toFixed(1), note: 'Out of 5 stars' },
          { label: 'Awaiting reply', value: reviews.filter(review => !review.reply).length, note: 'Open conversations' },
          { label: 'Eligible for AI draft', value: reviews.filter(review => !review.reply && this.data.canDraft(review)).length, note: '4- and 5-star reviews' },
        ];
      default:
        return [];
    }
  }

  readonly quickActions = [
    { label: 'Connect Google Account', note: 'Add another account', path: '/google-accounts', query: { connect: 1 }, icon: 'add-outline' },
    { label: 'View Businesses', note: 'Manage all locations', path: '/businesses', query: {}, icon: 'business-outline' },
    { label: 'Review Sync Issues', note: 'Check the affected profiles', path: '/businesses', query: { issues: 1 }, icon: 'sync-outline' },
    { label: 'View Change History', note: 'Review recent activity', path: '/change-history', query: {}, icon: 'time-outline' },
  ];

  initials(name: string) {
    return name.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase();
  }

  elapsed(date: Date | null) {
    if (!date) return 'Never';
    const minutes = Math.max(0, Math.floor((Date.now() - date.getTime()) / 60_000));
    if (minutes === 0) return 'Just now';
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 1440) return `${Math.floor(minutes / 60)} hr ago`;
    return `${Math.floor(minutes / 1440)} days ago`;
  }

  connection(business: Business) {
    return this.data.account(business.accountId)?.status ?? 'Disconnected';
  }

  locations(account: Account) {
    return this.data.businesses.filter(business => business.accountId === account.id);
  }

  accountSync(account: Account) {
    const last = Math.max(0, ...this.locations(account).map(business => business.syncedAt?.getTime() ?? 0));
    return this.elapsed(last ? new Date(last) : null);
  }

  clearFilters() {
    this.query = this.status = this.source = '';
    this.businessFilter = this.accountFilter = 0;
    this.days = 30;
  }

  refresh() {
    this.notice = 'Demo locations are up to date.';
  }

  openEdit(business: Business) {
    this.business = business;
    this.profileDraft = { phone: business.phone, website: business.website, description: business.description };
    this.open('edit');
  }

  saveProfile() {
    if (!this.business) return;
    this.data.saveBusiness(this.business, this.profileDraft);
    this.finish('Profile saved in the demo workspace.');
  }

  sync(business: Business) {
    this.data.sync(business);
    this.notice = business.status === 'Synced' ? 'Demo synchronization completed.' : 'Synchronization requires an authorized Google account.';
  }

  syncHistory(business: Business) {
    return this.data.changes.filter(change => change.businessId === business.id && change.field === 'Synchronization');
  }

  openChange(change: Change) {
    this.change = change;
    this.open('change');
  }

  exportChanges() {
    const cell = (value: string) => {
      const safeValue = /^[\s]*[=+@-]/.test(value) ? "'" + value : value;
      return '"' + safeValue.replaceAll('"', '""') + '"';
    };
    const rows = this.visibleChanges.map(change => [
      change.at.toISOString(), this.data.businessName(change.businessId), change.field,
      change.previous, change.current, change.source, change.status,
    ]);
    const csv = [['Timestamp', 'Business', 'Field', 'Previous value', 'New value', 'Source', 'Status'], ...rows]
      .map(row => row.map(cell).join(',')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    link.download = 'profile-change-history.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  }

  openConnect() {
    this.accountDraft = { name: '', email: '' };
    this.open('connect');
  }

  connectAccount() {
    const email = this.accountDraft.email.trim().toLowerCase();
    const name = this.accountDraft.name.trim();
    if (!name || !email) return;
    const existing = this.data.accounts.find(account => account.email === email);
    if (existing) {
      this.authorize(existing);
      this.finish('Demo account authorized.');
      return;
    }
    this.data.accounts.push({ id: Math.max(0, ...this.data.accounts.map(account => account.id)) + 1,
      name, email, status: 'Connected', connectedAt: new Date() });
    this.finish('Demo account added.');
  }

  authorize(account: Account) {
    account.status = 'Connected';
    account.connectedAt = new Date();
    this.notice = 'Demo account authorized.';
  }

  openAccount(account: Account, disconnect = false) {
    this.account = account;
    this.open(disconnect ? 'disconnect' : 'account');
  }

  disconnect() {
    if (!this.account) return;
    this.account.status = 'Disconnected';
    this.finish('Demo account disconnected.');
  }

  refreshAccount(account: Account) {
    this.notice = account.name + ' is authorized in the demo workspace.';
  }

  openReply(review: Review, draft = false) {
    this.review = review;
    this.reply = draft ? this.data.draftReply(review) ?? '' : review.reply;
    this.open('reply');
  }

  saveReply() {
    if (!this.review || !this.reply.trim()) return;
    this.data.saveReply(this.review, this.reply);
    this.finish('Reply saved in the demo workspace.');
  }

  openPost(businessId?: number) {
    this.postDraft = { summary: '', scheduledAt: '', media: 'None', mediaUrl: '' };
    this.destinations = new Set(businessId ? [businessId] : []);
    this.postError = '';
    this.open('post');
  }

  setDestination(id: number, selected: boolean) {
    if (selected) this.destinations.add(id);
    else this.destinations.delete(id);
  }

  savePost() {
    const { summary, scheduledAt, media, mediaUrl } = this.postDraft;
    if (!summary.trim() || !this.destinations.size) {
      this.postError = 'Enter a post and select at least one business.';
      return;
    }
    if (!(new Date(scheduledAt).getTime() > Date.now())) {
      this.postError = 'Choose a future date and time.';
      return;
    }
    if (media !== 'None' && !this.validMediaUrl(mediaUrl)) {
      this.postError = 'Enter an HTTPS link for the media.';
      return;
    }
    this.data.posts.unshift({ id: Math.max(0, ...this.data.posts.map(post => post.id)) + 1,
      summary: summary.trim(), scheduledAt, media, mediaUrl: media === 'None' ? '' : mediaUrl.trim(),
      destinations: [...this.destinations].map(businessId => ({ businessId, status: 'Scheduled' })) });
    this.showPosts = true;
    this.finish('Post scheduled in the demo workspace.');
  }

  private validMediaUrl(value: string) {
    try {
      const url = new URL(value.trim());
      return url.protocol === 'https:' && !url.username && !url.password;
    } catch {
      return false;
    }
  }

  includesBusiness(post: Post, businessId: number) {
    return !businessId || post.destinations.some(destination => destination.businessId === businessId);
  }

  hasPosts(businessId: number) {
    return this.data.posts.some(post => this.includesBusiness(post, businessId));
  }

  updateDestination(post: Post, destination: Post['destinations'][number], action: 'publish' | 'cancel') {
    if (destination.status !== 'Scheduled' && destination.status !== 'Failed') return;
    if (action === 'cancel') {
      destination.status = 'Cancelled';
      this.notice = 'Demo post cancelled for this location.';
      return;
    }
    const business = this.data.businesses.find(item => item.id === destination.businessId);
    const authorized = business && this.connection(business) === 'Connected';
    destination.status = authorized ? 'Published' : 'Failed';
    this.data.log(destination.businessId, 'Business post', '', post.summary, authorized ? 'Synced' : 'Needs attention');
    this.notice = authorized ? 'Demo post published for this location.' : 'Authorize the Google account and retry publication.';
  }

  close() {
    this.dialog.nativeElement.close();
  }

  private open(modal: WorkspacePage['modal']) {
    this.modal = modal;
    afterNextRender(() => {
      const dialog = this.dialog.nativeElement;
      if (!dialog.open) dialog.showModal();
    }, { injector: this.injector });
  }

  private finish(message: string) {
    this.close();
    this.notice = message;
  }
}




