// Loads a draft or Google post and saves only the chosen fields, media, and publish schedule.
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { Observable, finalize, forkJoin, map, of, switchMap, tap } from 'rxjs';
import { ApiService, BusinessItem, PostData } from '../../../services/api.service';
import {
  EventDetails, GooglePost, OfferDetails, eventHasTimes, postDateValue, postScheduleInput, postScheduleInstant,
  postScheduleTimeZone, postScheduleTimeZones, savedPostTimeZone,
} from './post-details';

const newDraft = () => ({
  topic_type: 'STANDARD', summary: '', schedule: '', event_title: '', event_start: '', event_end: '',
  coupon_code: '', redeem_url: '', terms: '', call_to_action_type: 'NONE', call_to_action_url: '',
});

@Component({
  imports: [FormsModule],
  templateUrl: './post-editor.page.html',
})
export class PostEditorPage {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly api = inject(ApiService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly draftId = this.route.snapshot.paramMap.get('draftId');
  private readonly googleLocation = this.route.snapshot.paramMap.get('locationId');
  private readonly googleId = this.route.snapshot.paramMap.get('googleId');
  private readonly returnLocation = Number(this.route.snapshot.queryParamMap.get('location') ?? this.googleLocation);
  private readonly googlePath = '/businesses/' + this.googleLocation + '/posts/' + encodeURIComponent(this.googleId ?? '');
  readonly locations = signal<BusinessItem[]>([]);
  readonly busy = signal(false);
  readonly ready = signal(false);
  readonly error = signal('');
  scheduleTimeZone = postScheduleTimeZone;
  scheduleTimeZones = postScheduleTimeZones;
  readonly selected = new Set<number>();
  readonly actions: Record<string, string> = {
    NONE: 'None', LEARN_MORE: 'Learn more', BOOK: 'Book', ORDER: 'Order', SHOP: 'Shop',
    SIGN_UP: 'Sign up', CALL: 'Call', GET_OFFER: 'Get offer',
  };
  readonly actionIds = Object.keys(this.actions);

  editingLocal?: PostData;
  editingGoogle?: GooglePost;
  draft = newDraft();
  eventTimes = false;
  attachment?: File;
  removeAttachment = false;

  constructor() {
    this.run(() => {
      if (this.googleId) {
        return this.api.get<GooglePost>(this.googlePath).pipe(tap(({ data }) => {
          this.fillGoogleDraft(data);
          this.ready.set(true);
        }));
      }
      const post = this.draftId ? this.api.getPosts().pipe(map(({ data }) =>
        data.find(item => item.id === Number(this.draftId)))) : of(undefined);
      return forkJoin({ locations: this.api.getBusinesses(), post }).pipe(tap(({ locations, post }) => {
        this.locations.set(locations.data);
        if (this.draftId) {
          if (!post || !['draft', 'scheduled'].includes(post.status)) {
            this.error.set('This post is unavailable or can no longer be edited. Return to Posts to see its current status.');
            return;
          }
          this.fillLocalDraft(post);
        } else if (locations.data.some(location => Number(location.id) === this.returnLocation)) {
          this.selected.add(this.returnLocation);
        }
        this.ready.set(true);
      }));
    });
  }

  get hasAttachment() {
    return !!(this.editingLocal?.media_url || this.editingGoogle?.media?.length);
  }

  private fillLocalDraft(post: PostData) {
    this.editingLocal = post;
    const details = JSON.parse(post.post_details ?? '{}') as { topic_type?: string; event?: EventDetails; offer?: OfferDetails };
    this.fillDraft(details.topic_type ?? 'STANDARD', post.summary, details.event, details.offer);
    this.draft.call_to_action_type = post.call_to_action_type ?? 'NONE';
    this.draft.call_to_action_url = post.call_to_action_url ?? '';
    if (post.scheduled_at) {
      this.scheduleTimeZone = savedPostTimeZone(post.post_details);
      if (!this.scheduleTimeZones.includes(this.scheduleTimeZone)) {
        this.scheduleTimeZones = [...this.scheduleTimeZones, this.scheduleTimeZone].sort();
      }
      this.draft.schedule = postScheduleInput(postScheduleInstant(post.scheduled_at), this.scheduleTimeZone);
    }
    this.selected.clear();
    for (const target of post.destinations ?? []) this.selected.add(Number(target.business_id));
  }

  private fillGoogleDraft(post: GooglePost) {
    this.editingGoogle = post;
    this.fillDraft(post.topicType, post.summary ?? '', post.event, post.offer);
    this.draft.call_to_action_type = post.callToAction?.actionType ?? 'NONE';
    this.draft.call_to_action_url = post.callToAction?.url ?? '';
  }

  private fillDraft(type: string, summary: string, event?: EventDetails, offer?: OfferDetails) {
    this.eventTimes = eventHasTimes(event);
    this.draft = {
      ...newDraft(), topic_type: type, summary, event_title: event?.title ?? '',
      event_start: postDateValue(event?.schedule.startDate, this.eventTimes ? event?.schedule.startTime : undefined),
      event_end: postDateValue(event?.schedule.endDate, this.eventTimes ? event?.schedule.endTime : undefined),
      coupon_code: offer?.couponCode ?? '', redeem_url: offer?.redeemOnlineUrl ?? '', terms: offer?.termsConditions ?? '',
    };
  }

  setEventTimes(includeTimes: boolean) {
    this.eventTimes = includeTimes;
    const convert = (value: string) => !value ? '' : value.slice(0, 10) + (includeTimes ? 'T00:00' : '');
    this.draft.event_start = convert(this.draft.event_start);
    this.draft.event_end = convert(this.draft.event_end);
  }

  selectLocation(id: number, selected: boolean) {
    if (selected) this.selected.add(id);
    else this.selected.delete(id);
  }

  chooseFile(event: Event) {
    this.attachment = (event.target as HTMLInputElement).files?.[0];
    if (this.attachment) this.removeAttachment = false;
  }

  cancelEdit() {
    this.returnToPosts();
  }

  private returnToPosts(message?: string) {
    void this.router.navigate(['/posts'], {
      queryParams: { location: this.returnLocation || null },
      state: { postNotice: message },
    });
  }

  save() {
    const post = this.editingGoogle;
    const draftId = this.editingLocal?.id;
    const { schedule, ...content } = this.draft;
    const previous = this.editingLocal;
    const original = previous?.scheduled_at ? postScheduleInstant(previous.scheduled_at) : null;
    // Preserve the exact UTC instant when resaving an unchanged schedule, including legacy offsets.
    const unchanged = original && this.scheduleTimeZone === savedPostTimeZone(previous?.post_details)
      && postScheduleInput(original, this.scheduleTimeZone) === schedule;
    const timing = {
      scheduled_at: unchanged ? original.toISOString() : null,
      scheduled_local_time: schedule && !unchanged ? schedule : null,
      schedule_timezone: schedule ? this.scheduleTimeZone : null,
    };
    const file = this.attachment;
    const form = new FormData();
    if (file) form.append('file', file);
    // Upload first so the post request uses a workspace-owned attachment key.
    const upload: Observable<string | undefined> = file
      ? this.api.post<{ key: string }>('/post-media', form).pipe(map(result => result.data.key))
      : of(undefined);
    this.run(() => upload.pipe(switchMap(media_key => {
      const payload = { ...content, media_key, media_type: this.removeAttachment ? 'NONE' : undefined };
      if (post) {
        return this.api.put<GooglePost>(this.googlePath, { ...payload, fields: this.changedGoogleFields(post) });
      }
      const body = { ...payload, business_ids: [...this.selected], ...timing };
      return (draftId ? this.api.put<PostData>('/posts/' + draftId, body) : this.api.post<PostData>('/posts', body));
    }), tap(result => this.returnToPosts(result.message))));
  }

  private changedGoogleFields(post: GooglePost) {
    const draft = this.draft;
    const fields: string[] = [];
    if (draft.summary !== (post.summary ?? '')) fields.push('summary');
    const event = post.event;
    const timed = eventHasTimes(event);
    if (event && (draft.event_title !== event.title
      || draft.event_start !== postDateValue(event.schedule.startDate, timed ? event.schedule.startTime : undefined)
      || draft.event_end !== postDateValue(event.schedule.endDate, timed ? event.schedule.endTime : undefined))) fields.push('event');
    if (post.topicType === 'OFFER' && (draft.coupon_code !== (post.offer?.couponCode ?? '')
      || draft.redeem_url !== (post.offer?.redeemOnlineUrl ?? '') || draft.terms !== (post.offer?.termsConditions ?? ''))) fields.push('offer');
    if (draft.call_to_action_type !== (post.callToAction?.actionType ?? 'NONE')
      || draft.call_to_action_url !== (post.callToAction?.url ?? '')) fields.push('callToAction');
    if (this.attachment || this.removeAttachment) fields.push('media');
    return fields;
  }

  private run(operation: () => Observable<unknown>) {
    if (this.busy()) return;
    this.error.set('');
    this.busy.set(true);
    operation().pipe(finalize(() => this.busy.set(false)), takeUntilDestroyed(this.destroyRef))
      .subscribe({ error: (error: Error) => this.error.set(error.message) });
  }
}
