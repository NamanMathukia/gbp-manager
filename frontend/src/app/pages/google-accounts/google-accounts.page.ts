import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute } from '@angular/router';
import {
  IonHeader,
  IonToolbar,
  IonButtons,
  IonMenuButton,
  IonTitle,
  IonContent,
  IonCard,
  IonCardContent,
  IonButton,
  IonIcon,
  IonChip,
  IonAvatar,
  IonSpinner,
  IonBadge,
  ToastController,
  AlertController,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  logoGoogle,
  checkmarkCircleOutline,
  alertCircleOutline,
  keyOutline,
  lockClosedOutline,
  openOutline,
  trashOutline,
  refreshOutline,
  personCircleOutline,
} from 'ionicons/icons';
import { ApiService } from '../../services/api.service';

export interface GoogleAccountItem {
  id: number;
  google_account_id: string;
  email: string;
  name: string;
  avatar_url: string;
  status: 'active' | 'expired' | 'revoked';
  token_expires_at: string;
  connected_at: string;
}

@Component({
  selector: 'app-google-accounts',
  templateUrl: './google-accounts.page.html',
  styleUrls: ['./google-accounts.page.scss'],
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
    IonButton,
    IonIcon,
    IonChip,
    IonAvatar,
    IonSpinner,
    IonBadge,
  ],
})
export class GoogleAccountsPage implements OnInit {
  accounts: GoogleAccountItem[] = [];
  loading = true;
  disconnecting: number | null = null;

  constructor(
    private api: ApiService,
    private route: ActivatedRoute,
    private toastCtrl: ToastController,
    private alertCtrl: AlertController,
  ) {
    addIcons({
      logoGoogle,
      checkmarkCircleOutline,
      alertCircleOutline,
      keyOutline,
      lockClosedOutline,
      openOutline,
      trashOutline,
      refreshOutline,
      personCircleOutline,
    });
  }

  ngOnInit() {
    // Check for ?connected=true redirect from OAuth callback
    this.route.queryParams.subscribe((params) => {
      if (params['connected'] === 'true') {
        const email = params['email'] || 'your account';
        this.showToast(`Successfully connected ${email}!`, 'success');
      }
    });

    this.loadAccounts();
  }

  async loadAccounts() {
    this.loading = true;
    try {
      const res: any = await this.api.getGoogleAccounts().toPromise();
      if (res?.success && Array.isArray(res.data)) {
        this.accounts = res.data;
      }
    } catch (err) {
      console.error('Failed to load accounts:', err);
      this.showToast('Failed to load connected accounts.', 'danger');
    } finally {
      this.loading = false;
    }
  }

  startOAuthFlow() {
    // Navigate directly to the backend redirect endpoint.
    // This does a 302 redirect to Google's consent screen.
    window.location.href = 'http://localhost:8090/api/v1/accounts/oauth-redirect';
  }

  async confirmDisconnect(account: GoogleAccountItem) {
    const alert = await this.alertCtrl.create({
      header: 'Disconnect Account',
      message: `Are you sure you want to disconnect <strong>${account.email}</strong>? All synced data for this account will be removed.`,
      buttons: [
        { text: 'Cancel', role: 'cancel' },
        {
          text: 'Disconnect',
          role: 'destructive',
          handler: () => this.disconnectAccount(account),
        },
      ],
    });
    await alert.present();
  }

  async disconnectAccount(account: GoogleAccountItem) {
    this.disconnecting = account.id;
    try {
      const res: any = await this.api.disconnectGoogleAccount(account.id).toPromise();
      if (res?.success) {
        this.accounts = this.accounts.filter((a) => a.id !== account.id);
        this.showToast(`Disconnected ${account.email} successfully.`, 'success');
      } else {
        this.showToast('Failed to disconnect account.', 'danger');
      }
    } catch (err) {
      console.error('Disconnect error:', err);
      this.showToast('Error disconnecting account.', 'danger');
    } finally {
      this.disconnecting = null;
    }
  }

  getStatusColor(status: string): string {
    switch (status) {
      case 'active':
        return 'success';
      case 'expired':
        return 'warning';
      case 'revoked':
        return 'danger';
      default:
        return 'medium';
    }
  }

  private async showToast(message: string, color: string) {
    const toast = await this.toastCtrl.create({
      message,
      duration: 3000,
      color,
      position: 'top',
    });
    await toast.present();
  }
}
