// Turns audit snapshots into labeled field differences while retaining the source records for CSV export.
import { ChangeHistoryItem } from '../../services/api.service';

const fields: Record<string, string> = {
  title: 'Business name', location_name: 'Business name', websiteUri: 'Website', website_url: 'Website',
  description: 'Description', profile_description: 'Description', phone_number: 'Phone number',
  primaryPhone: 'Phone number', additionalPhones: 'Additional phone numbers', storefrontAddress: 'Address',
  addressLines: 'Street address', address_line1: 'Street address', address_line2: 'Address line 2',
  administrativeArea: 'State or region', locality: 'City', sublocality: 'Neighborhood',
  regionCode: 'Country', postalCode: 'Postal code', primary_category: 'Business category',
  primaryCategory: 'Primary category', additionalCategories: 'Additional categories',
  regularHours: 'Opening hours', specialHours: 'Special hours', moreHours: 'Additional hours',
  serviceArea: 'Service area', businessType: 'Service area type', placeInfos: 'Areas served',
  openingDate: 'Opening date', latlng: 'Map pin', status: 'Status', callToAction: 'Post button',
  summary: 'Post text', topicType: 'Post type', couponCode: 'Coupon code', media: 'Attachments', placeName: 'Area',
};

const actions: Record<string, string> = {
  photo_uploaded: 'Business photo submitted',
  google_profile_changed: 'Google profile change detected',
  profile_updated: 'Business profile edited', profile_attributes_updated: 'Business attributes edited',
  profile_synced: 'Business profile synced', scheduled_sync: 'Scheduled profile sync',
  google_location_import: 'Business imported', account_connected: 'Google account connected',
  account_reconnected: 'Google account reconnected', account_disconnected: 'Google account disconnected',
  reviews_imported: 'Reviews imported', review_replied: 'Review reply sent',
  review_automatic_template: 'Review reply sent from template',
  post_draft: 'Post draft saved', post_scheduled: 'Post scheduled', post_cancelled: 'Post draft cancelled',
  post_dispatched: 'Post publication', post_updated: 'Google post edited', post_deleted: 'Google post deleted',
};

const statuses: Record<string, string> = {
  active: 'Connected', revoked: 'Disconnected', draft: 'Draft', scheduled: 'Scheduled', pending: 'Pending',
  failed: 'Failed', cancelled: 'Cancelled', published: 'Published', OPEN: 'Open',
  CLOSED_TEMPORARILY: 'Temporarily closed', CLOSED_PERMANENTLY: 'Permanently closed',
  STANDARD: 'Update', EVENT: 'Event', OFFER: 'Offer', ALERT: 'Alert', PHOTO: 'Photo', VIDEO: 'Video',
  CUSTOMER_LOCATION_ONLY: 'Visits customers', CUSTOMER_AND_BUSINESS_LOCATION: 'Visits customers and accepts visitors',
};

const technicalFields = new Set([
  'id', 'entity_id', 'google_account_id', 'google_location_id', 'google_parent', 'owner_sub',
  'created_at', 'updated_at', 'last_sync_at', 'createTime', 'updateTime', 'languageCode',
  'searchUrl', 'sourceUrl', 'googleUrl', 'thumbnailUrl', 'metadata', 'placeId', 'canReopen',
  'moreHoursTypes', 'serviceTypes', 'languageOptions', 'account', 'resourceName',
]);

export interface FieldChange { field: string; before: string; after: string }

function humanize(value: string): string {
  const words = value.replace(/^attributes\/|^(?:categories\/)?gcid:/, '')
    .replace(/([a-z\d])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').toLowerCase();
  return words.charAt(0).toUpperCase() + words.slice(1);
}

function readValue(value: string | null): unknown {
  if (value === null || !/^[\s]*[\[{]/.test(value)) return value;
  try {
    return JSON.parse(value);
  } catch {
    return value;
  }
}

function object(value: unknown): Record<string, unknown> | undefined {
  return value && typeof value === 'object' && !Array.isArray(value)
    ? value as Record<string, unknown> : undefined;
}

function calendarDate(value: unknown): string {
  const date = object(value);
  if (!date || !date['year']) return typeof value === 'string' ? value : '';
  return [date['year'], date['month'], date['day']]
    .filter(Boolean).map((part, index) => String(part).padStart(index ? 2 : 4, '0')).join('-');
}

function clockTime(value: unknown): string {
  const time = object(value);
  if (!time) return typeof value === 'string' ? value : '';
  return [time['hours'] ?? 0, time['minutes'] ?? 0].map(part => String(part).padStart(2, '0')).join(':');
}

function hours(value: unknown, key: string): string {
  const schedule = object(value);
  const periods = Array.isArray(value) ? value : schedule?.[key === 'specialHours' ? 'specialHourPeriods' : 'periods'];
  if (!Array.isArray(periods)) return '';
  return periods.map(period => {
    const row = object(period);
    if (!row) return '';
    if (key === 'moreHours') {
      return [humanize(String(row['hoursTypeId'] ?? '')), hours(row['periods'], 'regularHours')]
        .filter(Boolean).join(': ');
    }
    const opens = calendarDate(row['startDate']) || humanize(String(row['openDay'] ?? ''));
    const closes = calendarDate(row['endDate']) || humanize(String(row['closeDay'] ?? ''));
    const range = opens && closes && opens !== closes ? opens + ' to ' + closes : opens || closes;
    const times = row['closed'] ? 'Closed' : [clockTime(row['openTime']), clockTime(row['closeTime'])]
      .filter(Boolean).join(' to ');
    return [range, times].filter(Boolean).join(' ');
  }).filter(Boolean).sort().join('\n');
}

function display(value: unknown, key: string): string {
  if (value === null || value === undefined || value === '') return '';
  if (key === 'openingDate' || key === 'startDate' || key === 'endDate') return calendarDate(value);
  if (['regularHours', 'specialHours', 'moreHours'].includes(key)) return hours(value, key);
  if (key === 'openTime' || key === 'closeTime' || key === 'startTime' || key === 'endTime') return clockTime(value);
  if (key === 'primaryCategory' || key === 'additionalCategories') {
    if (Array.isArray(value)) return value.map(item => display(item, 'primaryCategory')).filter(Boolean).sort().join(', ');
    const category = object(value);
    return typeof value === 'string' ? (/^(?:categories\/)?gcid:/.test(value) ? humanize(value) : value)
      : String(category?.['displayName'] ?? humanize(String(category?.['name'] ?? '')));
  }
  if (key === 'media' && Array.isArray(value)) {
    return value.map(item => display(object(item)?.['mediaFormat'] ?? 'Attachment', 'status')).sort().join(', ');
  }
  if (typeof value === 'boolean') return value ? 'Yes' : 'No';
  if (typeof value === 'number') return String(value);
  if (typeof value === 'string') return statuses[value] && ['status', 'businessType', 'topicType', 'mediaFormat'].includes(key)
    ? statuses[value] : value;
  if (Array.isArray(value)) return value.map(item => display(item, key)).filter(Boolean).join(', ');

  return Object.entries(object(value) ?? {}).filter(([name, child]) => !isTechnical(name, child))
    .map(([name, child]) => {
      const text = display(child, name);
      return text ? (fields[name] ?? humanize(name)) + ': ' + text : '';
    }).filter(Boolean).join('\n');
}

function isTechnical(key: string, value: unknown): boolean {
  return technicalFields.has(key) || (key === 'name' && typeof value === 'string'
    && /^(?:accounts|locations|attributes)\//.test(value));
}

function collect(before: unknown, after: unknown, key: string, parent = ''): FieldChange[] {
  if (isTechnical(key, before) || isTechnical(key, after)) return [];
  const left = object(before);
  const right = object(after);
  const label = [parent, fields[key] ?? humanize(key)].filter(Boolean).join(' / ');
  const grouped = ['openingDate', 'startDate', 'endDate', 'openTime', 'closeTime', 'startTime', 'endTime',
    'regularHours', 'specialHours', 'moreHours', 'primaryCategory', 'additionalCategories', 'media'];
  if ((left || right) && (left || before == null) && (right || after == null) && !grouped.includes(key)) {
    return [...new Set([...Object.keys(left ?? {}), ...Object.keys(right ?? {})])].flatMap(field =>
      collect(left?.[field], right?.[field], field, label));
  }

  const oldText = display(before, key);
  const newText = display(after, key);
  if (oldText === newText) {
    if (key !== 'media' || !Array.isArray(before) || !Array.isArray(after)) return [];
    const identifiers = (items: unknown[]) => items.map(item => {
      const attachment = object(item);
      return attachment?.['name'] ?? attachment?.['sourceUrl'] ?? attachment?.['googleUrl'] ?? '';
    }).sort();
    return JSON.stringify(identifiers(before)) === JSON.stringify(identifiers(after)) ? []
      : [{ field: label, before: oldText || 'None', after: newText ? newText + ' (replaced)' : 'None' }];
  }
  if (['primaryCategory', 'additionalCategories'].includes(key) && oldText.toLowerCase() === newText.toLowerCase()) return [];
  // Hours are displayed as a set of periods. Keep only periods that changed.
  if (['regularHours', 'specialHours', 'moreHours'].includes(key)) {
    const oldRows = oldText.split('\n');
    const newRows = newText.split('\n');
    return [{ field: label, before: oldRows.filter(row => !newRows.includes(row)).join('\n') || 'None',
      after: newRows.filter(row => !oldRows.includes(row)).join('\n') || 'None' }];
  }
  return [{ field: label || 'Value', before: oldText || 'None', after: newText || 'None' }];
}

export function summarizeChange(item: ChangeHistoryItem) {
  const actionLabel = actions[item.action_type] ?? humanize(item.action_type);
  const before = readValue(item.previous_value);
  const after = readValue(item.new_value);
  const profile = item.field_name === 'profile' || item.field_name === 'attributes' || item.entity_type === 'post'
    || item.action_type === 'google_profile_changed' || item.action_type === 'profile_updated' || item.action_type === 'profile_attributes_updated';
  let changes: FieldChange[];
  if (profile && (object(before) || object(after))) {
    changes = collect(object(before), object(after), '');
  } else {
    const field = item.field_name ?? (item.entity_type === 'review' ? 'reply' : 'value');
    changes = item.entity_type === 'review' ? collect(item.previous_value, item.new_value, field)
      : collect(before, after, field);
  }
  const note = item.action_type === 'reviews_imported' && item.status === 'success' && /^\d+$/.test(item.new_value ?? '')
    ? item.new_value + (item.new_value === '1' ? ' review imported.' : ' reviews imported.') : item.error_details;
  if (item.action_type === 'reviews_imported') changes = [];

  const statusLabel = item.status === 'pending' && profile ? 'Pending Google confirmation'
    : item.status === 'success' ? 'Successful' : item.status === 'failed' ? 'Failed' : 'Pending';
  return { ...item, actionLabel, changes, note, statusLabel };
}
