// Owns the workspace shell, primary navigation, search entry point, and logout.
import { Component, ElementRef, ViewChild, inject } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { IonApp, IonIcon } from '@ionic/angular';
import { WorkspaceSession } from './services/workspace-session';
import { addIcons } from 'ionicons';
import {
  addOutline, businessOutline, notificationsOutline, chevronForwardOutline, downloadOutline, gridOutline,
  documentTextOutline, menuOutline, personAddOutline, searchOutline, settingsOutline, starOutline,
  syncOutline, timeOutline,
} from 'ionicons/icons';

export const navigation = [
  { label: 'Dashboard', title: 'Dashboard', path: 'dashboard', icon: 'grid-outline' },
  { label: 'Businesses', title: 'Business Locations', path: 'businesses', icon: 'business-outline' },
  { label: 'Reviews', title: 'Reviews', path: 'reviews', icon: 'star-outline' },
  { label: 'Posts', title: 'Posts', path: 'posts', icon: 'document-text-outline' },
  { label: 'Notifications', title: 'Notifications', path: 'notifications', icon: 'notifications-outline' },
  { label: 'Change History', title: 'Change History', path: 'change-history', icon: 'time-outline' },
  { label: 'Google Accounts', title: 'Google Accounts', path: 'google-accounts', icon: 'person-add-outline' },
  { label: 'Settings', title: 'Settings', path: 'settings', icon: 'settings-outline' },
];

@Component({
  selector: 'app-root',
  templateUrl: './app.component.html',
  styleUrl: './app.component.scss',
  imports: [FormsModule, RouterLink, RouterLinkActive, RouterOutlet, IonApp, IonIcon],
})
export class AppComponent {
  @ViewChild('workspace') private workspace?: ElementRef<HTMLElement>;
  private readonly router = inject(Router);
  readonly session = inject(WorkspaceSession);
  readonly navigation = navigation;
  logoutError = '';
  menuOpen = false;
  search = '';

  constructor() {
    this.router.events.pipe(takeUntilDestroyed()).subscribe(event => {
      if (event instanceof NavigationEnd && this.workspace) {
        this.workspace.nativeElement.scrollTop = 0;
      }
    });
    addIcons({ addOutline, businessOutline, notificationsOutline, chevronForwardOutline, downloadOutline, gridOutline,
      documentTextOutline, menuOutline, personAddOutline, searchOutline, settingsOutline, starOutline, syncOutline, timeOutline });
  }

  get title() {
    const path = this.router.url.split(/[/?#]/)[1];
    if (path === 'login') return 'Sign in';
    return this.router.routerState.snapshot.root.firstChild?.title ?? navigation.find(item => item.path === path)?.title ?? 'Dashboard';
  }

  signOut() {
    this.logoutError = '';
    this.session.logout().subscribe({
      next: () => void this.router.navigate(['/login']),
      error: error => {
        if (error.status === 401) {
          this.session.user.set(null);
          void this.router.navigate(['/login']);
        } else {
          this.logoutError = 'Sign-out failed. Try again.';
        }
      },
    });
  }

  searchBusinesses() {
    void this.router.navigate(['/businesses'], { queryParams: { q: this.search.trim() || null } });
    this.search = '';
  }
}



