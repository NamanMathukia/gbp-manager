import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Observable, catchError, throwError } from 'rxjs';
import { environment } from '../../environments/environment';

import { WorkspaceSession } from './workspace-session';

export interface ApiResponse<T = any> {
  success: boolean;
  message: string;
  data: T;
}

export interface HealthData {
  service: string;
  status: 'ok' | 'degraded';
  environment: string;
  time_utc: string;
  database: {
    status: 'up' | 'down';
  };
}

export interface DashboardMetricsData {
  total_businesses: number;
  connected_accounts: number;
  last_successful_sync: string | null;
  sync_issues: number;
  recent_changes: number;
}

export interface RecentActivityItem {
  id: number;
  business_id: number;
  google_account_id: number;
  location_name?: string;
  action_type: string;
  entity_type: string;
  entity_id: string | null;
  field_name: string | null;
  old_value: string | null;
  new_value: string | null;
  status: 'pending' | 'success' | 'failed';
  error_message: string | null;
  created_at: string;
}

export interface DashboardSummaryData {
  metrics: DashboardMetricsData;
  recent_activity: RecentActivityItem[];
}

export interface ReviewReplyPolicy {
  rating: 4 | 5;
  mode: 'manual' | 'template' | 'ai';
  delivery: 'review' | 'automatic';
  template: string | null;
}

export interface ReviewData {
  id: number;
  business_id: number;
  google_review_id: string;
  reviewer_name: string;
  reviewer_photo_url: string | null;
  star_rating: number;
  comment: string | null;
  review_created_at: string;
  reply_comment: string | null;
  reply_updated_at: string | null;
  reply_status: 'unanswered' | 'replied' | 'failed';
  ai_eligible: boolean;
  auto_reply_attempted_at?: string | null;
  reply_mode?: ReviewReplyPolicy['mode'];
  ai_reply_generated: number;
  ai_replied_at: string | null;
  location_name?: string;
}

export interface PostDestinationData {
  id: number;
  post_id: number;
  business_id: number;
  location_name?: string;
  status: 'pending' | 'published' | 'failed';
  google_post_id: string | null;
  error_message: string | null;
  published_at: string | null;
}

export interface PostData {
  id: number;
  summary: string;
  call_to_action_type: string | null;
  call_to_action_url: string | null;
  media_type: 'NONE' | 'PHOTO' | 'VIDEO';
  media_url: string | null;
  scheduled_at: string | null;
  status: 'draft' | 'scheduled' | 'publishing' | 'published' | 'failed' | 'cancelled';
  created_at: string;
  destinations?: PostDestinationData[];
}

export interface ChangeHistoryItem {
  id: number;
  business_id: number;
  google_account_id: number;
  location_name?: string;
  action_type: string;
  entity_type: string;
  entity_id: string | null;
  field_name: string | null;
  previous_value: string | null;
  new_value: string | null;
  status: 'success' | 'failed' | 'pending';
  error_details: string | null;
  created_at: string;
}

export interface AppSettings {
  ai_dry_run: boolean;
  ai_allowed_ratings: number[];
  ai_template_5_star: string;
  ai_template_4_star: string;
  sync_interval_minutes: number;
  auto_sync_enabled: boolean;
  token_encryption_cipher: string;
  google_scopes: string[];
}

export interface BusinessItem {
  id: number;
  google_account_id: number;
  google_location_id: string;
  location_name: string;
  primary_category: string | null;
  address_line1: string | null;
  address_line2: string | null;
  city: string | null;
  state: string | null;
  postal_code: string | null;
  country: string | null;
  phone_number: string | null;
  website_url: string | null;
  profile_description: string | null;
  sync_status: 'synced' | 'pending' | 'error';
  last_sync_at: string | null;
  sync_error: string | null;
  account_email?: string;
}

@Injectable({
  providedIn: 'root',
})
export class ApiService {
  private readonly http = inject(HttpClient);
  private readonly session = inject(WorkspaceSession);
  public readonly baseUrl = environment.apiBaseUrl;

  /**
   * Health ping to backend API.
   */
  getHealth(): Observable<ApiResponse<HealthData>> {
    return this.get<HealthData>('/health');
  }

  /**
   * Dashboard 5 mandatory metrics and recent activity.
   */
  getDashboardSummary(): Observable<ApiResponse<DashboardSummaryData>> {
    return this.get<DashboardSummaryData>('/dashboard/summary');
  }

  /**
   * Fetch customer reviews with optional filtering.
   */
  getReviews(params?: { business_id?: number; star_rating?: number; reply_status?: string }): Observable<ApiResponse<ReviewData[]>> {
    let query = '';
    if (params) {
      const q = new URLSearchParams();
      if (params.business_id) q.set('business_id', String(params.business_id));
      if (params.star_rating) q.set('star_rating', String(params.star_rating));
      if (params.reply_status) q.set('reply_status', params.reply_status);
      const qs = q.toString();
      if (qs) query = `?${qs}`;
    }
    return this.get<ReviewData[]>(`/reviews${query}`);
  }

  /**
   * Submit manual review reply.
   */
  replyToReview(reviewId: number, replyComment: string): Observable<ApiResponse<ReviewData>> {
    return this.post<ReviewData>(`/reviews/${reviewId}/reply`, { reply_comment: replyComment });
  }

  /**
   * Test AI automation for a review.
   */
  testAiAutomation(payload: { review_id?: number; star_rating?: number; comment?: string; reviewer_name?: string; dry_run?: boolean }): Observable<ApiResponse<any>> {
    return this.post<any>('/reviews/automate-test', payload);
  }

  /**
   * Fetch business profiles.
   */
  getBusinesses(query?: string): Observable<ApiResponse<BusinessItem[]>> {
    const qs = query ? `?q=${encodeURIComponent(query)}` : '';
    return this.get<BusinessItem[]>(`/businesses${qs}`);
  }

  /**
   * Fetch single business detail & field capabilities.
   */
  getBusinessDetail(id: number): Observable<ApiResponse<{ business: BusinessItem; capabilities: any }>> {
    return this.get<{ business: BusinessItem; capabilities: any }>(`/businesses/${id}`);
  }

  /**
   * Update business profile fields.
   */
  updateBusiness(id: number, fields: Partial<BusinessItem>): Observable<ApiResponse<BusinessItem>> {
    return this.put<BusinessItem>(`/businesses/${id}`, fields);
  }

  /**
   * Trigger in-page business sync.
   */
  syncBusiness(id: number): Observable<ApiResponse<{ business_id: number; sync_status: string; last_sync_at: string }>> {
    return this.post<{ business_id: number; sync_status: string; last_sync_at: string }>(`/businesses/${id}/sync`, {});
  }

  /**
   * Posts: List scheduled & published posts.
   */
  getPosts(): Observable<ApiResponse<PostData[]>> {
    return this.get<PostData[]>('/posts');
  }

  /**
   * Posts: Create & schedule post.
   */
  createPost(payload: {
    summary: string;
    call_to_action_type?: string;
    call_to_action_url?: string;
    media_type?: string;
    media_url?: string;
    scheduled_at?: string | null;
    business_ids: number[];
  }): Observable<ApiResponse<PostData>> {
    return this.post<PostData>('/posts', payload);
  }

  /**
   * Posts: Delete/Cancel post.
   */
  deletePost(postId: number): Observable<ApiResponse<{ id: number }>> {
    return this.delete<{ id: number }>(`/posts/${postId}`);
  }

  /**
   * Posts: Publish immediately.
   */
  publishPostNow(postId: number): Observable<ApiResponse<PostData>> {
    return this.post<PostData>(`/posts/${postId}/publish-now`, {});
  }

  /**
   * Change History: List audit trail logs.
   */
  getChangeHistory(params?: { business_id?: number; action_type?: string; status?: string; limit?: number }): Observable<ApiResponse<ChangeHistoryItem[]>> {
    let query = '';
    if (params) {
      const q = new URLSearchParams();
      if (params.business_id) q.set('business_id', String(params.business_id));
      if (params.action_type) q.set('action_type', params.action_type);
      if (params.status) q.set('status', params.status);
      if (params.limit) q.set('limit', String(params.limit));
      const qs = q.toString();
      if (qs) query = `?${qs}`;
    }
    return this.get<ChangeHistoryItem[]>(`/change-history${query}`);
  }

  /**
   * Settings: Fetch app configuration.
   */
  getSettings(): Observable<ApiResponse<AppSettings>> {
    return this.get<AppSettings>('/settings');
  }

  /**
   * Settings: Update app configuration.
   */
  updateSettings(payload: Partial<AppSettings>): Observable<ApiResponse<AppSettings>> {
    return this.put<AppSettings>('/settings', payload);
  }

  /**
   * Google Accounts: List connected accounts.
   */
  getGoogleAccounts(): Observable<ApiResponse<any[]>> {
    return this.get<any[]>('/accounts');
  }

  /**
   * Google Accounts: Disconnect account.
   */
  disconnectGoogleAccount(id: number): Observable<ApiResponse<{ id: number }>> {
    return this.delete<{ id: number }>(`/accounts/${id}`);
  }

  /**
   * Google Accounts: Get OAuth consent URL.
   */
  getOAuthUrl(): Observable<ApiResponse<{ url: string }>> {
    return this.get<{ url: string }>('/accounts/oauth-url');
  }

  getReviewPolicies() {
    return this.get<{ policies: ReviewReplyPolicy[]; live_automatic_available: boolean }>('/review-policies');
  }

  updateReviewPolicy(policy: ReviewReplyPolicy, consent: boolean) {
    return this.put<ReviewReplyPolicy>('/review-policies/' + policy.rating, {
      mode: policy.mode, delivery: policy.delivery, template: policy.template, automatic_consent: consent,
    });
  }

  get<T>(endpoint: string): Observable<ApiResponse<T>> {
    return this.http
      .get<ApiResponse<T>>(`${this.baseUrl}${endpoint}`, { withCredentials: true })
      .pipe(catchError(this.handleError));
  }

  post<T>(endpoint: string, body: any): Observable<ApiResponse<T>> {
    return this.http
      .post<ApiResponse<T>>(`${this.baseUrl}${endpoint}`, body, this.writeOptions)
      .pipe(catchError(this.handleError));
  }

  put<T>(endpoint: string, body: any): Observable<ApiResponse<T>> {
    return this.http
      .put<ApiResponse<T>>(`${this.baseUrl}${endpoint}`, body, this.writeOptions)
      .pipe(catchError(this.handleError));
  }

  delete<T>(endpoint: string): Observable<ApiResponse<T>> {
    return this.http
      .delete<ApiResponse<T>>(`${this.baseUrl}${endpoint}`, this.writeOptions)
      .pipe(catchError(this.handleError));
  }

  private get writeOptions() {
    return { withCredentials: true, headers: { 'X-CSRF-Token': this.session.user()?.csrf ?? '' } };
  }

  private handleError(error: HttpErrorResponse): Observable<never> {
    let errorMessage = 'An unexpected error occurred';
    if (error.error instanceof ErrorEvent) {
      errorMessage = error.error.message;
    } else if (error.error && typeof error.error.message === 'string') {
      errorMessage = error.error.message;
    } else if (error.status === 0) {
      errorMessage = 'Unable to connect to the backend API server. Please ensure backend is running.';
    } else {
      errorMessage = `Server returned code ${error.status}: ${error.statusText || 'Error'}`;
    }
    return throwError(() => new Error(errorMessage));
  }
}

