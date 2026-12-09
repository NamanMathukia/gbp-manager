// Tracks the local view of the session and redirects unauthenticated route requests to login.
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, map, of, tap } from 'rxjs';
import { environment } from '../../environments/environment';
import type { ApiResponse } from './api.service';

export interface WorkspaceUser {
  name: string;
  email: string;
  csrf: string;
}

@Injectable({ providedIn: 'root' })
export class WorkspaceSession {
  private readonly http = inject(HttpClient);
  readonly user = signal<WorkspaceUser | null>(null);
  readonly signInUrl = environment.apiBaseUrl + '/auth/google';

  check() {
    return this.http.get<ApiResponse<WorkspaceUser>>(environment.apiBaseUrl + '/auth/me', { withCredentials: true })
      .pipe(tap(response => this.user.set(response.data)));
  }

  logout() {
    return this.http.post(environment.apiBaseUrl + '/auth/logout', {}, {
      withCredentials: true,
      headers: { 'X-CSRF-Token': this.user()?.csrf ?? '' },
    }).pipe(tap(() => this.user.set(null)));
  }
}

export const requireSession: CanActivateFn = () => {
  const session = inject(WorkspaceSession);
  const router = inject(Router);
  return session.check().pipe(
    map(() => true),
    catchError((error: HttpErrorResponse) => {
      session.user.set(null);
      return of(router.createUrlTree(['/login'], {
        queryParams: error.status === 401 ? {} : { error: 'server' },
      }));
    }),
  );
};

