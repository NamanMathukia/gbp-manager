// Starts Google sign-in and explains problems returned by the OAuth callback.
import { Component, inject } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { WorkspaceSession } from '../../services/workspace-session';

@Component({
  template: `
    <main class="sign-in">
      <section class="panel">
        <p class="sign-in-brand">Google Business Profile</p>
        <h1>Profile Manager</h1>
        <p>Sign in to access your workspace and connect the business profiles you manage.</p>
        @if (error) { <p role="alert">{{ error }}</p> }
        <a class="button primary" [href]="session.signInUrl">Sign in with Google</a>
      </section>
    </main>
  `,
  styles: `
    .sign-in { min-height: 100%; display: grid; align-items: center; justify-items: center; padding: 20px; overflow: auto; }
    .panel { width: min(100%, 440px); padding: 32px; }
    h1 { margin: 5px 0 12px; font-size: 29px; letter-spacing: -.035em; }
    p { margin: 0 0 18px; }
    .sign-in-brand { font-size: 13px; margin: 0; }
  `,
})
export class LoginPage {
  readonly session = inject(WorkspaceSession);
  private readonly reason = inject(ActivatedRoute).snapshot.queryParamMap.get('error');
  readonly error = this.reason === 'configuration' ? 'Google sign-in needs to be configured on the server.'
    : this.reason === 'server' ? 'The workspace server is unavailable. Check the connection and try again.'
    : this.reason ? 'Google sign-in could not be completed. Try again.' : '';
}
