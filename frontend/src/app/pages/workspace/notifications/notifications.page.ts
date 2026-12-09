// Lists changes detected during successful Google profile pulls.
import { Component, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { finalize, map } from 'rxjs';
import { WorkspaceDatePipe } from '../../../pipes/workspace-date.pipe';
import { ApiService, ChangeHistoryItem } from '../../../services/api.service';
import { summarizeChange } from '../change-history-format';

const editorTabs: Record<string, string> = {
  title: 'About', description: 'About', openingDate: 'About', primaryCategory: 'About', additionalCategories: 'About',
  primaryPhone: 'Contact', additionalPhones: 'Contact', websiteUri: 'Contact',
  address_line1: 'Location', address_line2: 'Location', additionalAddressLines: 'Location', city: 'Location',
  state: 'Location', country: 'Location', postal_code: 'Location', sublocality: 'Location', serviceArea: 'Location',
  status: 'Hours', regularHours: 'Hours', specialHours: 'Hours', moreHours: 'Hours',
};

function notification(item: ChangeHistoryItem) {
  const field = item.field_name ?? '';
  const tab = editorTabs[field] ?? (field.startsWith('attributes/')
    ? (['attributes/url_whatsapp', 'attributes/url_text_messaging'].includes(field) ? 'Contact' : 'More') : null);
  return { ...summarizeChange(item), tab };
}

@Component({
  imports: [RouterLink, WorkspaceDatePipe],
  templateUrl: './notifications.page.html',
})
export class NotificationsPage {
  private readonly api = inject(ApiService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly pageSize = 50;
  readonly items = signal<ReturnType<typeof notification>[]>([]);
  readonly loading = signal(false);
  readonly error = signal('');
  readonly hasMore = signal(false);

  constructor() {
    this.load();
  }

  load(older = false) {
    if (this.loading()) return;
    const before = older ? this.items().at(-1)?.id : undefined;
    this.loading.set(true);
    this.error.set('');
    const query = '/notifications?limit=' + this.pageSize + (before ? '&before_id=' + before : '');
    this.api.get<ChangeHistoryItem[]>(query).pipe(
      map(result => result.data.map(notification)),
      takeUntilDestroyed(this.destroyRef),
      finalize(() => this.loading.set(false)),
    ).subscribe({
      next: rows => {
        this.items.update(items => older ? [...items, ...rows] : rows);
        this.hasMore.set(rows.length === this.pageSize);
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }
}
