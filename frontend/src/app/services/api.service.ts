// Defines the frontend API models and sends authenticated requests with consistent error handling.
import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Observable, catchError, throwError } from 'rxjs';
import { environment } from '../../environments/environment';

import { WorkspaceSession } from './workspace-session';

export interface ApiResponse<T> {
  success: boolean;
  message: string;
  data: T;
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

export interface ReviewReplyRule {
  id: string;
  name: string;
  ratings: number[];
  text: 'any' | 'with' | 'without';
  photo: 'any' | 'with' | 'without';
  action: 'manual' | 'template' | 'automatic';
  template: string | null;
  automatic_from?: string | null;
  automatic_consent?: boolean;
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
  auto_reply_attempted_at?: string | null;
  photo_present: boolean | null;
  suggested_reply: string | null;
  matched_rule: string | null;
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
  post_details?: string | null;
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
  sync_interval_minutes: number;
  auto_sync_enabled: boolean;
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
  replyToReview(reviewId: number, replyComment: string): Observable<ApiResponse<Partial<ReviewData>>> {
    return this.post<Partial<ReviewData>>(`/reviews/${reviewId}/reply`, { reply_comment: replyComment });
  }

  /**
   * Save the user-confirmed review photo status and recalculate the matching template.
   */
  setReviewPhoto(reviewId: number, photo_present: boolean | null) {
    return this.put<Pick<ReviewData, 'photo_present' | 'suggested_reply' | 'matched_rule'>>(
      '/reviews/' + reviewId + '/photo', { photo_present });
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
  getBusinessDetail(id: number): Observable<ApiResponse<{ business: BusinessItem; capabilities: Record<string, { read: boolean; write: boolean }> }>> {
    return this.get<{ business: BusinessItem; capabilities: Record<string, { read: boolean; write: boolean }> }>(`/businesses/${id}`);
  }

  /**
   * Update business profile fields.
   */
  updateBusiness(id: number, fields: Partial<BusinessItem>): Observable<ApiResponse<BusinessItem>> {
    return this.put<BusinessItem>(`/businesses/${id}`, fields);
  }

  /**
   * Posts: List scheduled & published posts.
   */
  getPosts(): Observable<ApiResponse<PostData[]>> {
    return this.get<PostData[]>('/posts');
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
   * Google Accounts: Disconnect account.
   */
  disconnectGoogleAccount(id: number): Observable<ApiResponse<{ id: number }>> {
    return this.delete<{ id: number }>(`/accounts/${id}`);
  }

  getReviewRules() {
    return this.get<{ rules: ReviewReplyRule[]; revision: string; live_automatic_available: boolean }>('/review-rules');
  }

  saveReviewRules(rules: ReviewReplyRule[], revision: string) {
    return this.put<ReviewReplyRule[]>('/review-rules', { rules, revision });
  }

  get<T>(endpoint: string): Observable<ApiResponse<T>> {
    return this.http
      .get<ApiResponse<T>>(`${this.baseUrl}${endpoint}`, { withCredentials: true })
      .pipe(catchError(this.handleError));
  }

  post<T>(endpoint: string, body: unknown): Observable<ApiResponse<T>> {
    return this.http
      .post<ApiResponse<T>>(`${this.baseUrl}${endpoint}`, body, this.writeOptions)
      .pipe(catchError(this.handleError));
  }

  put<T>(endpoint: string, body: unknown): Observable<ApiResponse<T>> {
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

