import { Injectable } from '@angular/core';

export type SyncStatus = 'Synced' | 'Needs attention' | 'Pending';
export interface Account {
  id: number;
  name: string;
  email: string;
  status: 'Connected' | 'Attention required' | 'Disconnected';
  connectedAt: Date;
}

export interface Business {
  id: number;
  accountId: number;
  name: string;
  category: string;
  location: string;
  phone: string;
  website: string;
  description: string;
  status: SyncStatus;
  syncedAt: Date | null;
}

export interface Change {
  id: number;
  businessId: number;
  field: string;
  previous: string;
  current: string;
  source: 'Platform' | 'Google';
  status: SyncStatus;
  at: Date;
}

export interface Review {
  id: number;
  businessId: number;
  author: string;
  rating: number;
  comment: string;
  reply: string;
}

export interface Post {
  id: number;
  summary: string;
  scheduledAt: string;
  mediaUrl: string;
  media: 'None' | 'Photo' | 'Video';
  destinations: { businessId: number; status: 'Scheduled' | 'Published' | 'Failed' | 'Cancelled' }[];
}

const minutesAgo = (minutes: number) => new Date(Date.now() - minutes * 60_000);

@Injectable({ providedIn: 'root' })
export class DemoWorkspace {
  accounts: Account[] = [
    { id: 1, name: 'Business Owner', email: 'owner@example.com', status: 'Connected', connectedAt: new Date(2025, 0, 8) },
    { id: 2, name: 'Marketing Team', email: 'marketing@example.com', status: 'Connected', connectedAt: new Date(2025, 1, 14) },
    { id: 3, name: 'Clinic Account', email: 'clinic@example.com', status: 'Connected', connectedAt: new Date(2025, 3, 2) },
    { id: 4, name: 'Academy Account', email: 'academy@example.com', status: 'Attention required', connectedAt: new Date(2025, 4, 19) },
  ];

  businesses: Business[] = [
    { id: 1, accountId: 1, name: 'Shree Family Restaurant', category: 'Restaurant', location: 'Mumbai, Maharashtra', phone: '+91 22 2876 4412', website: 'https://shree.example', description: 'Family dining in Mumbai.', status: 'Synced', syncedAt: minutesAgo(12) },
    { id: 2, accountId: 2, name: 'Urban Fitness Studio', category: 'Fitness Centre', location: 'Thane, Maharashtra', phone: '+91 22 2876 4402', website: 'https://urbanfitness.example', description: 'Group fitness and personal training.', status: 'Synced', syncedAt: minutesAgo(28) },
    { id: 3, accountId: 1, name: 'TechPoint Computers', category: 'Computer Store', location: 'Navi Mumbai, Maharashtra', phone: '+91 22 2876 4403', website: 'https://shop.techpoint.example', description: 'Computer sales and repair.', status: 'Synced', syncedAt: minutesAgo(45) },
    { id: 4, accountId: 3, name: 'Green Leaf Dental Clinic', category: 'Dental Clinic', location: 'Pune, Maharashtra', phone: '+91 20 2876 4404', website: 'https://greenleaf.example', description: 'Preventive and family dental care in Pune.', status: 'Synced', syncedAt: minutesAgo(60) },
    { id: 5, accountId: 4, name: 'Bright Horizons Academy', category: 'Learning Centre', location: 'Pune, Maharashtra', phone: '+91 20 2876 4405', website: 'https://brighthorizons.example', description: 'After-school learning and enrichment.', status: 'Needs attention', syncedAt: minutesAgo(180) },
    { id: 6, accountId: 4, name: 'Bright Horizons Juniors', category: 'Preschool', location: 'Pimpri, Maharashtra', phone: '+91 20 2876 4406', website: 'https://brightjuniors.example', description: 'Early learning for preschool children.', status: 'Synced', syncedAt: minutesAgo(190) },
  ];

  changes: Change[] = [
    { id: 1, businessId: 1, field: 'Phone', previous: '+91 22 2876 4400', current: '+91 22 2876 4412', source: 'Platform', status: 'Synced', at: minutesAgo(18) },
    { id: 2, businessId: 2, field: 'Business hours', previous: 'Mon–Fri, 6 AM–9 PM', current: 'Mon–Fri, 5:30 AM–10 PM', source: 'Google', status: 'Synced', at: minutesAgo(46) },
    { id: 3, businessId: 3, field: 'Website', previous: 'https://techpoint.example', current: 'https://shop.techpoint.example', source: 'Platform', status: 'Synced', at: minutesAgo(69) },
    { id: 4, businessId: 4, field: 'Description', previous: 'Family dental care in Pune.', current: 'Preventive and family dental care in Pune.', source: 'Google', status: 'Synced', at: minutesAgo(96) },
    { id: 5, businessId: 5, field: 'Synchronization', previous: 'Synced', current: 'Account needs reauthorization', source: 'Platform', status: 'Needs attention', at: minutesAgo(112) },
  ];

  reviews: Review[] = [
    { id: 1, businessId: 1, author: 'Priya Shah', rating: 5, comment: 'Warm staff and excellent food. We will be back!', reply: '' },
    { id: 2, businessId: 2, author: 'Rohan Patil', rating: 4, comment: 'Great classes and friendly trainers. Evening sessions can get crowded.', reply: '' },
    { id: 3, businessId: 3, author: 'Kavya Rao', rating: 3, comment: 'The repair was good, but it took longer than expected.', reply: '' },
    { id: 4, businessId: 4, author: 'Neha Joshi', rating: 2, comment: 'I waited well past my appointment time.', reply: '' },
    { id: 5, businessId: 5, author: 'Amit Mehta', rating: 1, comment: 'I could not reach anyone to reschedule.', reply: '' },
    { id: 6, businessId: 1, author: 'Mira Desai', rating: 5, comment: 'A lovely spot for a family dinner.', reply: 'Thank you for visiting, Mira!' },
  ];

  posts: Post[] = [{
    id: 1,
    summary: 'Visit us this weekend to explore our seasonal menu and new family specials.',
    scheduledAt: new Date(Date.now() + 86_400_000).toISOString(),
    mediaUrl: '',
    media: 'None',
    destinations: [{ businessId: 1, status: 'Scheduled' }],
  }];

  account(id: number) {
    return this.accounts.find(account => account.id === id);
  }

  businessName(id: number) {
    return this.businesses.find(business => business.id === id)?.name ?? 'Business';
  }

  log(businessId: number, field: string, previous: string, current: string, status: SyncStatus = 'Synced') {
    this.changes.unshift({ id: Math.max(0, ...this.changes.map(change => change.id)) + 1,
      businessId, field, previous, current, source: 'Platform', status, at: new Date() });
  }

  sync(business: Business) {
    const previous = business.status;
    const authorized = this.account(business.accountId)?.status === 'Connected';
    business.status = authorized ? 'Synced' : 'Needs attention';
    if (authorized) business.syncedAt = new Date();
    this.log(business.id, 'Synchronization', previous,
      authorized ? 'Profile synchronized' : 'Account needs reauthorization', business.status);
  }

  saveBusiness(business: Business, draft: Pick<Business, 'phone' | 'website' | 'description'>) {
    const fields = { phone: 'Phone', website: 'Website', description: 'Description' } as const;
    for (const key of ['phone', 'website', 'description'] as const) {
      const value = draft[key].trim();
      if (business[key] === value) continue;
      this.log(business.id, fields[key], business[key], value, 'Pending');
      business[key] = value;
      if (business.status !== 'Needs attention') business.status = 'Pending';
    }
  }

  saveReply(review: Review, reply: string) {
    if (!reply.trim()) return;
    this.log(review.businessId, 'Review reply', review.reply, reply.trim());
    review.reply = reply.trim();
  }

  canDraft(review: Review) {
    return review.rating === 4 || review.rating === 5;
  }

  draftReply(review: Review) {
    return this.canDraft(review) ? `Thank you for sharing your experience, ${review.author.split(' ')[0]}! We appreciate your feedback and hope to see you again.` : null;
  }
}


