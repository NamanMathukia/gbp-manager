import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import {
  IonHeader,
  IonToolbar,
  IonButtons,
  IonMenuButton,
  IonTitle,
  IonContent,
  IonGrid,
  IonRow,
  IonCol,
  IonCard,
  IonCardHeader,
  IonCardSubtitle,
  IonCardTitle,
  IonCardContent,
  IonButton,
  IonIcon,
  IonBadge,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  businessOutline,
  logoGoogle,
  syncOutline,
  alertCircleOutline,
  timeOutline,
  checkmarkCircleOutline,
  refreshOutline,
  arrowForwardOutline,
  starOutline,
  createOutline,
  pulseOutline,
} from 'ionicons/icons';
import { ApiService, HealthData, RecentActivityItem } from '../../services/api.service';

export interface DashboardMetrics {
  totalBusinesses: number;
  connectedAccounts: number;
  lastSuccessfulSync: string | null;
  syncIssuesCount: number;
  recentChangesCount: number;
}

@Component({
  selector: 'app-dashboard',
  templateUrl: './dashboard.page.html',
  styleUrls: ['./dashboard.page.scss'],
  standalone: true,
  imports: [
    CommonModule,
    RouterLink,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonMenuButton,
    IonTitle,
    IonContent,
    IonGrid,
    IonRow,
    IonCol,
    IonCard,
    IonCardHeader,
    IonCardSubtitle,
    IonCardTitle,
    IonCardContent,
    IonButton,
    IonIcon,
    IonBadge,
  ],
})
export class DashboardPage implements OnInit {
  private readonly api = inject(ApiService);

  // Backend Health Ping State
  backendHealth: HealthData | null = null;
  healthLoading = false;
  healthError: string | null = null;

  // 5 Required Dashboard Metrics
  metrics: DashboardMetrics = {
    totalBusinesses: 0,
    connectedAccounts: 0,
    lastSuccessfulSync: null,
    syncIssuesCount: 0,
    recentChangesCount: 0,
  };

  // Recent Activity Feed
  recentActivity: RecentActivityItem[] = [];
  summaryLoading = false;
  summaryError: string | null = null;
  isRefreshing = false;

  constructor() {
    addIcons({
      businessOutline,
      logoGoogle,
      syncOutline,
      alertCircleOutline,
      timeOutline,
      checkmarkCircleOutline,
      refreshOutline,
      arrowForwardOutline,
      starOutline,
      createOutline,
      pulseOutline,
    });
  }

  ngOnInit() {
    this.refreshDashboard();
  }

  refreshDashboard() {
    this.checkHealth();
    this.loadSummary();
  }

  checkHealth() {
    this.healthLoading = true;
    this.healthError = null;
    this.api.getHealth().subscribe({
      next: (res) => {
        this.healthLoading = false;
        if (res.success && res.data) {
          this.backendHealth = res.data;
        } else {
          this.healthError = res.message || 'Degraded response';
        }
      },
      error: (err) => {
        this.healthLoading = false;
        this.healthError = err.message || 'Cannot reach CodeIgniter API';
      },
    });
  }

  loadSummary() {
    this.summaryLoading = true;
    this.summaryError = null;
    this.api.getDashboardSummary().subscribe({
      next: (res) => {
        this.summaryLoading = false;
        if (res.success && res.data) {
          const m = res.data.metrics;
          this.metrics = {
            totalBusinesses: m.total_businesses,
            connectedAccounts: m.connected_accounts,
            lastSuccessfulSync: m.last_successful_sync,
            syncIssuesCount: m.sync_issues,
            recentChangesCount: m.recent_changes,
          };
          this.recentActivity = res.data.recent_activity || [];
        } else {
          this.summaryError = res.message || 'Failed to load summary';
        }
      },
      error: (err) => {
        this.summaryLoading = false;
        this.summaryError = err.message || 'Failed to load dashboard summary';
      },
    });
  }
}
