// Interprets database timestamps as UTC before displaying them in the current browser time zone.
import { formatDate } from '@angular/common';
import { inject, LOCALE_ID, Pipe, PipeTransform } from '@angular/core';

@Pipe({ name: 'workspaceDate' })
export class WorkspaceDatePipe implements PipeTransform {
  private readonly locale = inject(LOCALE_ID);

  transform(value: string | null | undefined, format: string, timezone?: string): string | null {
    if (!value) return null;

    // Workspace DATETIME fields are stored in UTC but serialized without an offset.
    const normalized = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?$/.test(value)
      ? value.replace(' ', 'T') + 'Z'
      : value;
    const instant = new Date(normalized);
    return Number.isNaN(instant.getTime()) ? null : formatDate(instant, format, this.locale, timezone);
  }
}
