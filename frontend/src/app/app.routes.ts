// Defines lazy-loaded screens and applies the session guard before entering workspace routes.
import { Routes } from '@angular/router';
import { requireSession } from './services/workspace-session';

const screens = ['dashboard', 'businesses', 'reviews', 'change-history', 'google-accounts', 'settings'];

const loadPostEditor = () => import('./pages/workspace/posts/post-editor.page').then(module => module.PostEditorPage);

export const routes: Routes = [
  { path: 'posts/new', title: 'New post', canActivate: [requireSession], loadComponent: loadPostEditor },
  { path: 'posts/drafts/:draftId/edit', title: 'Edit post', canActivate: [requireSession], loadComponent: loadPostEditor },
  { path: 'posts/google/:locationId/:googleId/edit', title: 'Edit post', canActivate: [requireSession], loadComponent: loadPostEditor },
  { path: '', redirectTo: 'dashboard', pathMatch: 'full' },
  { path: 'login', loadComponent: () => import('./pages/auth/login.page').then(module => module.LoginPage) },
  { path: 'posts', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/posts/posts.page').then(module => module.PostsPage) },
  ...screens.map(screen => ({
    path: screen,
    data: { screen },
    canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/live-workspace.page').then(module => module.LiveWorkspacePage),
  })),
  { path: '**', redirectTo: 'dashboard' },
];
