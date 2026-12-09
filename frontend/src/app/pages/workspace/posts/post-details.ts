interface GoogleDate { year: number; month: number; day: number }
interface GoogleTime { hours?: number; minutes?: number }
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

export function postDateValue(date?: GoogleDate, time?: GoogleTime) {
  if (!date) return '';
  const pad = (value: number) => String(value).padStart(2, '0');
  const day = [date.year, pad(date.month), pad(date.day)].join('-');
  return time ? day + 'T' + pad(time.hours ?? 0) + ':' + pad(time.minutes ?? 0) : day;
}


export function googlePostId(post: GooglePost) {
  return post.name.split('/').pop() ?? '';
}
