import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import {
  IonHeader,
  IonToolbar,
  IonButtons,
  IonMenuButton,
  IonTitle,
  IonContent,
  IonCard,
  IonCardHeader,
  IonCardTitle,
  IonCardSubtitle,
  IonCardContent,
  IonIcon,
  IonBadge,
  IonButton,
  IonToggle,
  IonSpinner,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  settingsOutline,
  informationCircleOutline,
  shieldCheckmarkOutline,
  lockClosedOutline,
  syncOutline,
  sparklesOutline,
  checkmarkCircleOutline,
  alertCircleOutline,
  saveOutline,
  keyOutline,
} from 'ionicons/icons';
import { ApiService, AppSettings } from '../../services/api.service';

@Component({
  selector: 'app-settings',
  templateUrl: './settings.page.html',
  styleUrls: ['./settings.page.scss'],
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonMenuButton,
    IonTitle,
    IonContent,
    IonCard,
    IonCardHeader,
    IonCardTitle,
    IonCardSubtitle,
    IonCardContent,
    IonIcon,
    IonBadge,
    IonButton,
    IonToggle,
    IonSpinner,
  ],
})
export class SettingsPage implements OnInit {
  private readonly api = inject(ApiService);

  settings: AppSettings = {
    ai_dry_run: true,
    ai_allowed_ratings: [4, 5],
    ai_template_5_star: '',
    ai_template_4_star: '',
    sync_interval_minutes: 60,
    auto_sync_enabled: true,
    token_encryption_cipher: 'AES-256-GCM',
    google_scopes: [],
  };

  loading = false;
  saving = false;
  feedback: { success: boolean; message: string } | null = null;

  constructor() {
    addIcons({
      settingsOutline,
      informationCircleOutline,
      shieldCheckmarkOutline,
      lockClosedOutline,
      syncOutline,
      sparklesOutline,
      checkmarkCircleOutline,
      alertCircleOutline,
      saveOutline,
      keyOutline,
    });
  }

  ngOnInit() {
    this.loadSettings();
  }

  loadSettings() {
    this.loading = true;
    this.feedback = null;
    this.api.getSettings().subscribe({
      next: (res) => {
        this.loading = false;
        if (res.success && res.data) {
          this.settings = res.data;
        }
      },
      error: (err) => {
        this.loading = false;
        this.feedback = {
          success: false,
          message: err.message || 'Failed to load configuration.',
        };
      },
    });
  }

  saveSettings() {
    this.saving = true;
    this.feedback = null;

    this.api
      .updateSettings({
        ai_dry_run: this.settings.ai_dry_run,
        sync_interval_minutes: Number(this.settings.sync_interval_minutes),
        auto_sync_enabled: this.settings.auto_sync_enabled,
        ai_template_5_star: this.settings.ai_template_5_star,
        ai_template_4_star: this.settings.ai_template_4_star,
      })
      .subscribe({
        next: (res) => {
          this.saving = false;
          if (res.success && res.data) {
            this.settings = res.data;
            this.feedback = {
              success: true,
              message: 'Settings saved and applied successfully!',
            };
          } else {
            this.feedback = {
              success: false,
              message: res.message || 'Failed to save settings.',
            };
          }
        },
        error: (err) => {
          this.saving = false;
          this.feedback = {
            success: false,
            message: err.message || 'Error updating settings.',
          };
        },
      });
  }
}
