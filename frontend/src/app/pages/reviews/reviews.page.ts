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
  IonSpinner,
} from '@ionic/angular';
import { addIcons } from 'ionicons';
import {
  star,
  starOutline,
  chatbubbleEllipsesOutline,
  shieldCheckmarkOutline,
  alertCircleOutline,
  sparklesOutline,
  closeCircleOutline,
  checkmarkCircleOutline,
  sendOutline,
  refreshOutline,
} from 'ionicons/icons';
import { ApiService, ReviewData } from '../../services/api.service';

@Component({
  selector: 'app-reviews',
  templateUrl: './reviews.page.html',
  styleUrls: ['./reviews.page.scss'],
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
    IonSpinner,
  ],
})
export class ReviewsPage implements OnInit {
  private readonly api = inject(ApiService);

  reviews: ReviewData[] = [];
  loading = false;
  errorMessage: string | null = null;
  selectedRating: number | null = null;

  // Active reply editor state
  activeReplyReviewId: number | null = null;
  replyText = '';
  submittingReply = false;
  replyFeedback: { success: boolean; message: string } | null = null;

  // Interactive Test Sandbox for the 4/5-star automation rule
  testRating = 5;
  testEligibilityResult: { eligible: boolean; reason: string; reply?: string } | null = null;
  testingAi = false;

  constructor() {
    addIcons({
      star,
      starOutline,
      chatbubbleEllipsesOutline,
      shieldCheckmarkOutline,
      alertCircleOutline,
      sparklesOutline,
      closeCircleOutline,
      checkmarkCircleOutline,
      sendOutline,
      refreshOutline,
    });
  }

  ngOnInit() {
    this.loadReviews();
    this.evaluateTestRating(5);
  }

  loadReviews() {
    this.loading = true;
    this.errorMessage = null;

    const params: { star_rating?: number } = {};
    if (this.selectedRating) {
      params.star_rating = this.selectedRating;
    }

    this.api.getReviews(params).subscribe({
      next: (res) => {
        this.loading = false;
        if (res.success && res.data) {
          this.reviews = res.data;
        } else {
          this.errorMessage = res.message || 'Failed to load reviews';
        }
      },
      error: (err) => {
        this.loading = false;
        this.errorMessage = err.message || 'Cannot reach API server';
      },
    });
  }

  filterByRating(stars: number | null) {
    this.selectedRating = stars;
    this.loadReviews();
  }

  openReplyEditor(review: ReviewData) {
    this.activeReplyReviewId = review.id;
    this.replyText = review.reply_comment || '';
    this.replyFeedback = null;
  }

  closeReplyEditor() {
    this.activeReplyReviewId = null;
    this.replyText = '';
    this.replyFeedback = null;
  }

  submitManualReply(reviewId: number) {
    if (!this.replyText.trim()) return;

    this.submittingReply = true;
    this.replyFeedback = null;

    this.api.replyToReview(reviewId, this.replyText.trim()).subscribe({
      next: (res) => {
        this.submittingReply = false;
        if (res.success && res.data) {
          this.replyFeedback = {
            success: true,
            message: 'Reply published and audit trail recorded successfully!',
          };
          // Update review in local list
          const idx = this.reviews.findIndex((r) => r.id === reviewId);
          if (idx !== -1) {
            this.reviews[idx] = res.data;
          }
          setTimeout(() => this.closeReplyEditor(), 2000);
        } else {
          this.replyFeedback = {
            success: false,
            message: res.message || 'Failed to submit reply',
          };
        }
      },
      error: (err) => {
        this.submittingReply = false;
        this.replyFeedback = {
          success: false,
          message: err.message || 'Error communicating with server',
        };
      },
    });
  }

  /**
   * Run AI automation dry-run for a specific customer review in the list.
   */
  triggerAiDryRun(review: ReviewData) {
    this.api
      .testAiAutomation({
        review_id: review.id,
        dry_run: true,
      })
      .subscribe({
        next: (res) => {
          if (res.success && res.data) {
            alert(`[AI Dry Run for ${review.reviewer_name}] Generated Reply:\n\n"${res.data.generated_reply}"`);
          } else {
            alert(`[Rule Blocked]: ${res.message}`);
          }
        },
        error: (err) => {
          alert(`[Rule Blocked]: ${err.message}`);
        },
      });
  }

  /**
   * Evaluates the strict business rule in the interactive sandbox:
   * AI replies are permitted ONLY for 4-star and 5-star reviews.
   */
  evaluateTestRating(stars: number) {
    this.testRating = stars;
    this.testingAi = true;

    this.api
      .testAiAutomation({
        star_rating: stars,
        comment: stars >= 4 ? 'Exceptional service and friendly staff!' : 'Had to wait too long and poor communication.',
        reviewer_name: 'Sandbox Tester',
        dry_run: true,
      })
      .subscribe({
        next: (res) => {
          this.testingAi = false;
          this.testEligibilityResult = {
            eligible: true,
            reason: `Rating of ${stars} stars is ELIGIBLE for AI automation.`,
            reply: res.data?.generated_reply,
          };
        },
        error: (err) => {
          this.testingAi = false;
          this.testEligibilityResult = {
            eligible: false,
            reason: err.message || `Rating of ${stars} stars is STRICTLY DISALLOWED from AI automation.`,
          };
        },
      });
  }
}
