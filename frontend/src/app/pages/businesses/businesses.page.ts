import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import {
  IonHeader,
  IonToolbar,
  IonButtons,
  IonMenuButton,
  IonTitle,
  IonContent,
  IonButton,
  IonIcon,
  IonCard,
  IonCardHeader,
  IonCardTitle,
  IonCardSubtitle,
  IonCardContent,
  IonBadge,
  IonGrid,
  IonRow,
  IonCol,
  IonSpinner,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  businessOutline,
  syncOutline,
  createOutline,
  timeOutline,
  alertCircleOutline,
  checkmarkCircleOutline,
  logoGoogle,
  filterOutline,
  refreshOutline,
  paperPlaneOutline,
  calendarOutline,
  imageOutline,
  checkmarkDoneOutline,
  trashOutline,
} from 'ionicons/icons';
import { ApiService, BusinessItem, PostData } from '../../services/api.service';

@Component({
  selector: 'app-businesses',
  templateUrl: './businesses.page.html',
  styleUrls: ['./businesses.page.scss'],
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterLink,
    IonHeader,
    IonToolbar,
    IonButtons,
    IonMenuButton,
    IonTitle,
    IonContent,
    IonButton,
    IonIcon,
    IonCard,
    IonCardHeader,
    IonCardTitle,
    IonCardSubtitle,
    IonCardContent,
    IonBadge,
    IonGrid,
    IonRow,
    IonCol,
    IonSpinner,
  ],
})
export class BusinessesPage implements OnInit {
  private readonly api = inject(ApiService);

  businesses: BusinessItem[] = [];
  posts: PostData[] = [];
  loading = false;
  errorMessage: string | null = null;
  syncingBusinessId: number | null = null;
  activeTab: 'locations' | 'posts' = 'locations';

  // Profile Editor Modal State
  editingBusiness: BusinessItem | null = null;
  editForm: {
    location_name: string;
    phone_number: string;
    website_url: string;
    profile_description: string;
    primary_category: string;
  } = {
    location_name: '',
    phone_number: '',
    website_url: '',
    profile_description: '',
    primary_category: '',
  };
  savingProfile = false;
  profileFeedback: string | null = null;

  // Post Composer State
  newPost = {
    summary: '',
    call_to_action_type: 'LEARN_MORE',
    call_to_action_url: '',
    media_type: 'NONE',
    media_url: '',
    scheduled_at: '',
    selected_business_ids: [] as number[],
  };
  schedulingPost = false;
  postFeedback: string | null = null;

  constructor() {
    addIcons({
      businessOutline,
      syncOutline,
      createOutline,
      timeOutline,
      alertCircleOutline,
      checkmarkCircleOutline,
      logoGoogle,
      filterOutline,
      refreshOutline,
      paperPlaneOutline,
      calendarOutline,
      imageOutline,
      checkmarkDoneOutline,
      trashOutline,
    });
  }

  ngOnInit() {
    this.loadBusinesses();
    this.loadPosts();
  }

  loadBusinesses() {
    this.loading = true;
    this.errorMessage = null;

    this.api.getBusinesses().subscribe({
      next: (res) => {
        this.loading = false;
        if (res.success && res.data) {
          this.businesses = res.data;
          // Preselect all businesses in new post form
          this.newPost.selected_business_ids = this.businesses.map((b) => b.id);
        } else {
          this.errorMessage = res.message || 'Failed to load business profiles.';
        }
      },
      error: (err) => {
        this.loading = false;
        this.errorMessage = err.message || 'Cannot reach API server';
      },
    });
  }

  loadPosts() {
    this.api.getPosts().subscribe({
      next: (res) => {
        if (res.success && res.data) {
          this.posts = res.data;
        }
      },
    });
  }

  triggerSync(business: BusinessItem) {
    this.syncingBusinessId = business.id;

    this.api.syncBusiness(business.id).subscribe({
      next: (res) => {
        this.syncingBusinessId = null;
        if (res.success && res.data) {
          business.sync_status = 'synced';
          business.last_sync_at = res.data.last_sync_at;
          business.sync_error = null;
        }
      },
      error: (err) => {
        this.syncingBusinessId = null;
        business.sync_status = 'error';
        business.sync_error = err.message || 'Sync failed';
      },
    });
  }

  openEditModal(business: BusinessItem) {
    this.editingBusiness = business;
    this.editForm = {
      location_name: business.location_name || '',
      phone_number: business.phone_number || '',
      website_url: business.website_url || '',
      profile_description: business.profile_description || '',
      primary_category: business.primary_category || '',
    };
    this.profileFeedback = null;
  }

  closeEditModal() {
    this.editingBusiness = null;
    this.profileFeedback = null;
  }

  saveProfileChanges() {
    if (!this.editingBusiness) return;

    this.savingProfile = true;
    this.profileFeedback = null;

    this.api.updateBusiness(this.editingBusiness.id, this.editForm).subscribe({
      next: (res) => {
        this.savingProfile = false;
        if (res.success && res.data) {
          Object.assign(this.editingBusiness!, res.data);
          this.profileFeedback = 'Profile updated! Changes marked pending sync with Google.';
          setTimeout(() => this.closeEditModal(), 1500);
        }
      },
      error: (err) => {
        this.savingProfile = false;
        this.profileFeedback = 'Error: ' + err.message;
      },
    });
  }

  toggleBusinessTarget(id: number) {
    const idx = this.newPost.selected_business_ids.indexOf(id);
    if (idx === -1) {
      this.newPost.selected_business_ids.push(id);
    } else {
      this.newPost.selected_business_ids.splice(idx, 1);
    }
  }

  createPost() {
    if (!this.newPost.summary.trim() || this.newPost.selected_business_ids.length === 0) return;

    this.schedulingPost = true;
    this.postFeedback = null;

    this.api
      .createPost({
        summary: this.newPost.summary.trim(),
        call_to_action_type: this.newPost.call_to_action_type,
        call_to_action_url: this.newPost.call_to_action_url,
        media_type: this.newPost.media_type,
        media_url: this.newPost.media_url,
        scheduled_at: this.newPost.scheduled_at || null,
        business_ids: this.newPost.selected_business_ids,
      })
      .subscribe({
        next: (res) => {
          this.schedulingPost = false;
          if (res.success && res.data) {
            this.posts.unshift(res.data);
            this.postFeedback = 'Post scheduled across selected locations!';
            this.newPost.summary = '';
            this.newPost.media_url = '';
            this.newPost.call_to_action_url = '';
          }
        },
        error: (err) => {
          this.schedulingPost = false;
          this.postFeedback = 'Error: ' + err.message;
        },
      });
  }

  publishNow(post: PostData) {
    this.api.publishPostNow(post.id).subscribe({
      next: (res) => {
        if (res.success && res.data) {
          post.status = 'published';
          post.destinations = res.data.destinations;
        }
      },
    });
  }

  deletePost(postId: number) {
    this.api.deletePost(postId).subscribe({
      next: () => {
        this.posts = this.posts.filter((p) => p.id !== postId);
      },
    });
  }
}
