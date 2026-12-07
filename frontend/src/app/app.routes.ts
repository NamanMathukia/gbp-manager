import { Routes } from '@angular/router';
import { requireSession } from './services/workspace-session';

const screens = ['dashboard', 'businesses', 'reviews', 'change-history', 'google-accounts', 'settings'];

export const routes: Routes = [
  { path: '', redirectTo: 'dashboard', pathMatch: 'full' },
  { path: 'login', loadComponent: () => import('./pages/auth/login.page').then(module => module.LoginPage) },
  ...screens.map(screen => ({
    path: screen,
    data: { screen },
    canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/live-workspace.page').then(module => module.LiveWorkspacePage),
  })),
  { path: '**', redirectTo: 'dashboard' },
];
