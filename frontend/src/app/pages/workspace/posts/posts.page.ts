// Lists Google posts by business and displays local drafts and per-location publication activity.
import { DatePipe } from '@angular/common';
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Observable, finalize, forkJoin, of, switchMap, tap } from 'rxjs';
import { ApiService, BusinessItem, PostData } from '../../../services/api.service';

import {
  EventDetails, GooglePost, GooglePostList, eventHasTimes, googlePostId, postDateValue, postScheduleInstant,
  savedPostTimeZone,
} from './post-details';

@Component({
  imports: [DatePipe, FormsModule, RouterLink],
  templateUrl: './posts.page.html',
})
export class PostsPage {
  private readonly api = inject(ApiService);
  private readonly destroyRef = inject(DestroyRef);
  readonly locations = signal<BusinessItem[]>([]);
  readonly localPosts = signal<PostData[]>([]);
  readonly googlePosts = signal<GooglePost[]>([]);
  readonly busy = signal(false);
  readonly error = signal('');
  readonly notice = signal('');
  readonly types: Record<string, string> = { STANDARD: 'Update', EVENT: 'Event', OFFER: 'Offer', ALERT: 'Alert' };
  readonly googlePostId = googlePostId;
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  locationId = 0;
  nextPageToken = '';

  constructor() {
    const returnLocation = Number(this.route.snapshot.queryParamMap.get('location'));
    const returnedNotice = this.router.currentNavigation()?.extras.state?.['postNotice'];
    this.run(() => forkJoin({ locations: this.api.getBusinesses(), posts: this.api.getPosts() }).pipe(
      tap(({ locations, posts }) => {
        this.locations.set(locations.data);
        this.localPosts.set(posts.data);
        this.locationId = locations.data.some(location => Number(location.id) === returnLocation)
          ? returnLocation : Number(locations.data[0]?.id ?? 0);
        if (typeof returnedNotice === 'string') this.notice.set(returnedNotice);
      }),
      switchMap(() => this.locationId ? this.fetchGoogle() : of(null)),
    ));
  }

  get drafts() {
    return this.localPosts().filter(post => ['draft', 'scheduled', 'publishing', 'failed'].includes(post.status));
  }

  changeLocation() {
    void this.router.navigate([], {
      relativeTo: this.route, queryParams: { location: this.locationId || null }, replaceUrl: true,
    });
    this.loadGoogle();
  }

  loadGoogle(more = false) {
    if (!more) {
      this.googlePosts.set([]);
      this.nextPageToken = '';
    }
    this.run(() => this.locationId ? this.fetchGoogle(more ? this.nextPageToken : '') : of(null));
  }

  private fetchGoogle(pageToken = '') {
    // Google page tokens are specific to the selected business location.
    const query = pageToken ? '?page_token=' + encodeURIComponent(pageToken) : '';
    return this.api.get<GooglePostList>(this.locationPath() + query).pipe(tap(({ data }) => {
      const rows = data.localPosts ?? [];
      this.googlePosts.update(previous => pageToken ? [...previous, ...rows] : rows);
      this.nextPageToken = data.nextPageToken ?? '';
    }));
  }

  scheduledLabel(post: PostData): string {
    if (!post.scheduled_at) return '';
    const timeZone = savedPostTimeZone(post.post_details);
    const label = new Intl.DateTimeFormat(undefined, { timeZone, dateStyle: 'medium', timeStyle: 'short' })
      .format(postScheduleInstant(post.scheduled_at));
    return label + ' (' + timeZone + ')';
  }

  eventDates(event: EventDetails) {
    const { startDate, endDate, startTime, endTime } = event.schedule;
    const timed = eventHasTimes(event);
    const start = postDateValue(startDate, timed ? startTime : undefined).replace('T', ' ');
    const end = postDateValue(endDate, timed ? endTime : undefined).replace('T', ' ');
    return start === end ? start : start + ' to ' + end;
  }

  publish(id: number) {
    this.run(() => this.api.publishPostNow(id).pipe(tap(({ data }) => {
      this.localPosts.update(rows => rows.map(row => row.id === id ? data : row));
      this.notice.set(data.status === 'published' ? 'Google accepted the post.' : 'Check publication status for each location.');
    }), switchMap(() => this.locationId ? this.fetchGoogle() : of(null))));
  }

  deleteDraft(id: number) {
    if (!window.confirm('Delete this unpublished post?')) return;
    this.run(() => this.api.deletePost(id).pipe(tap(() => {
      this.localPosts.update(rows => rows.filter(row => row.id !== id));
      this.notice.set('Unpublished post deleted.');
    })));
  }

  deleteGoogle(post: GooglePost) {
    if (!window.confirm('Delete this post from Google for the selected location?')) return;
    this.run(() => this.api.delete(this.googlePath(post)).pipe(tap(() => {
      this.googlePosts.update(rows => rows.filter(row => row.name !== post.name));
      this.notice.set('Post deleted from Google.');
    })));
  }

  private locationPath() { return '/businesses/' + this.locationId + '/posts'; }
  private googlePath(post: GooglePost) { return this.locationPath() + '/' + encodeURIComponent(googlePostId(post)); }

  private run(operation: () => Observable<unknown>) {
    if (this.busy()) return;
    this.error.set('');
    this.notice.set('');
    this.busy.set(true);
    operation().pipe(finalize(() => this.busy.set(false)), takeUntilDestroyed(this.destroyRef))
      .subscribe({ error: (error: Error) => this.error.set(error.message) });
  }
}
