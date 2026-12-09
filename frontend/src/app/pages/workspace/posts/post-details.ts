// Defines Google post data and the calendar helpers shared by the Posts list and editor.
interface GoogleDate { year: number; month: number; day: number }
interface GoogleTime { hours?: number; minutes?: number; seconds?: number }
export interface EventDetails {
  title: string;
  schedule: { startDate: GoogleDate; endDate: GoogleDate; startTime?: GoogleTime; endTime?: GoogleTime };
}
export interface OfferDetails { couponCode?: string; redeemOnlineUrl?: string; termsConditions?: string }
export interface GooglePost {
  name: string;
  topicType: string;
  summary?: string;
  state?: string;
  createTime?: string;
  searchUrl?: string;
  event?: EventDetails;
  offer?: OfferDetails;
  callToAction?: { actionType: string; url?: string };
  media?: { googleUrl?: string; thumbnailUrl?: string; mediaFormat?: string }[];
}
export interface GooglePostList { localPosts?: GooglePost[]; nextPageToken?: string }

export function eventHasTimes(event?: EventDetails): boolean {
  const start = event?.schedule.startTime;
  const end = event?.schedule.endTime;
  if (!start && !end) return false;
  const allDay = (start?.hours ?? 0) === 0 && (start?.minutes ?? 0) === 0 && (start?.seconds ?? 0) === 0
    && end?.hours === 23 && end.minutes === 59 && end.seconds === 59;
  return !allDay;
}

export function postDateValue(date?: GoogleDate, time?: GoogleTime) {
  if (!date) return '';
  const pad = (value: number) => String(value).padStart(2, '0');
  const day = [date.year, pad(date.month), pad(date.day)].join('-');
  return time ? day + 'T' + pad(time.hours ?? 0) + ':' + pad(time.minutes ?? 0) : day;
}


export function googlePostId(post: GooglePost) {
  return post.name.split('/').pop() ?? '';
}

export const postScheduleTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
export const postScheduleTimeZones = [...new Set([
  postScheduleTimeZone, 'UTC', ...(typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : []),
])].sort();

export function savedPostTimeZone(details?: string | null): string {
  const zone = JSON.parse(details ?? '{}').schedule_timezone;
  return typeof zone === 'string' ? zone : postScheduleTimeZone;
}

export function postScheduleInstant(value: string): Date {
  // Existing API responses store UTC in MySQL DATETIME format.
  return new Date(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value) ? value.replace(' ', 'T') + 'Z' : value);
}

export function postScheduleInput(instant: Date, timeZone: string): string {
  if (Number.isNaN(instant.getTime())) return '';
  const formatter = new Intl.DateTimeFormat('en-GB', {
    timeZone, year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  });
  const parts = Object.fromEntries(formatter.formatToParts(instant).map(part => [part.type, part.value]));
  return parts['year'] + '-' + parts['month'] + '-' + parts['day'] + 'T' + parts['hour'] + ':' + parts['minute'];
}
