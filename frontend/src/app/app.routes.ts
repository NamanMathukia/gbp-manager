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
  { path: 'businesses/:businessId/products', title: 'Products', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/business-products.page').then(module => module.BusinessProductsPage) },
  { path: 'businesses/:businessId/performance', title: 'Performance', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/business-performance.page').then(module => module.BusinessPerformancePage) },
  { path: 'businesses/:businessId/photos/upload', title: 'Upload photo', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/business-photos/business-photo-upload.page').then(module => module.BusinessPhotoUploadPage) },
  { path: 'reviews/rules/new', title: 'Add reply rule', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/review-rules/review-rule-editor.page').then(module => module.ReviewRuleEditorPage) },
  { path: 'reviews/rules/:ruleId/edit', title: 'Edit reply rule', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/review-rules/review-rule-editor.page').then(module => module.ReviewRuleEditorPage) },
  { path: 'reviews/rules', title: 'Reply rules', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/review-rules/review-rules.page').then(module => module.ReviewRulesPage) },
  { path: 'notifications', canActivate: [requireSession],
    loadComponent: () => import('./pages/workspace/notifications/notifications.page').then(module => module.NotificationsPage) },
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
