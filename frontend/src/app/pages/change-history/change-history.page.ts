import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import {
  IonHeader,
  IonToolbar,
  IonButtons,
  IonMenuButton,
  IonTitle,
  IonContent,
  IonCard,
  IonCardHeader,
  IonCardContent,
  IonIcon,
  IonBadge,
  IonButton,
  IonSpinner,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  timeOutline,
  checkmarkCircleOutline,
  alertCircleOutline,
  filterOutline,
  refreshOutline,
  syncOutline,
  createOutline,
  chatbubbleEllipsesOutline,
  paperPlaneOutline,
  logoGoogle,
  arrowForwardOutline,
} from 'ionicons/icons';
import { ApiService, ChangeHistoryItem } from '../../services/api.service';

@Component({
  selector: 'app-change-history',
  templateUrl: './change-history.page.html',
  styleUrls: ['./change-history.page.scss'],
  standalone: true,
  imports: [
    CommonModule,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonMenuButton,
    IonTitle,
    IonContent,
    IonCard,
    IonCardContent,
    IonIcon,
    IonBadge,
    IonButton,
    IonSpinner,
  ],
})
export class ChangeHistoryPage implements OnInit {
  private readonly api = inject(ApiService);

  logs: ChangeHistoryItem[] = [];
  loading = false;
  errorMessage: string | null = null;
  selectedAction = 'all';
  selectedStatus = 'all';

  readonly actionFilters = [
    { label: 'All Actions', value: 'all' },
    { label: 'Sync Runs', value: 'sync' },
    { label: 'Profile Edits', value: 'profile_update' },
    { label: 'Review Replies', value: 'review_reply' },
    { label: 'AI Replies', value: 'ai_review_reply' },
    { label: 'Scheduled Posts', value: 'post_scheduled' },
    { label: 'Published Posts', value: 'post_published' },
    { label: 'Account Events', value: 'account_connect' },
  ];

  constructor() {
    addIcons({
      timeOutline,
      checkmarkCircleOutline,
      alertCircleOutline,
      filterOutline,
      refreshOutline,
      syncOutline,
      createOutline,
      chatbubbleEllipsesOutline,
      paperPlaneOutline,
      logoGoogle,
      arrowForwardOutline,
    });
  }

  ngOnInit() {
    this.loadHistory();
  }

  loadHistory() {
    this.loading = true;
    this.errorMessage = null;

    const params: { action_type?: string; status?: string } = {};
    if (this.selectedAction !== 'all') {
      params.action_type = this.selectedAction;
    }
    if (this.selectedStatus !== 'all') {
      params.status = this.selectedStatus;
    }

    this.api.getChangeHistory(params).subscribe({
      next: (res) => {
        this.loading = false;
        if (res.success && res.data) {
          this.logs = res.data;
        } else {
          this.errorMessage = res.message || 'Failed to load change history.';
        }
      },
      error: (err) => {
        this.loading = false;
        this.errorMessage = err.message || 'Cannot reach API server';
      },
    });
  }

  filterByAction(action: string) {
    this.selectedAction = action;
    this.loadHistory();
  }

  getActionIcon(action: string): string {
    switch (action) {
      case 'sync':
        return 'sync-outline';
      case 'profile_update':
        return 'create-outline';
      case 'review_reply':
      case 'ai_review_reply':
        return 'chatbubble-ellipses-outline';
      case 'post_scheduled':
      case 'post_published':
        return 'paper-plane-outline';
      case 'account_connect':
      case 'account_disconnect':
        return 'logo-google';
      default:
        return 'time-outline';
    }
  }
}
