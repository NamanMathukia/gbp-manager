// Creates or edits a single review rule and saves only after the confirmation dialog completes.
import { Component, DestroyRef, inject, signal, viewChild } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { ApiService, ReviewReplyRule } from '../../../services/api.service';
import { RuleConfirmationComponent } from './rule-confirmation.component';

@Component({
  imports: [FormsModule, RouterLink, RuleConfirmationComponent],
  templateUrl: './review-rule-editor.page.html',
  styleUrl: './review-rule-editor.page.scss',
})
export class ReviewRuleEditorPage {
  private readonly api = inject(ApiService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly destroy = inject(DestroyRef);
  private readonly confirmation = viewChild.required<RuleConfirmationComponent>('confirmation');
  private readonly ruleId = this.route.snapshot.paramMap.get('ruleId');
  readonly editorTitle = this.ruleId ? 'Edit rule' : 'Add rule';
  private rules: ReviewReplyRule[] = [];
  private revision = '';

  readonly stars = [1, 2, 3, 4, 5];
  readonly busy = signal(false);
  readonly ready = signal(false);
  readonly error = signal('');
  readonly automaticAvailable = signal(false);
  rule: ReviewReplyRule = {
    id: '', name: '', ratings: [], text: 'any', photo: 'any', action: 'template', template: '',
  };

  constructor() {
    this.busy.set(true);
    this.api.getReviewRules().pipe(takeUntilDestroyed(this.destroy), finalize(() => this.busy.set(false))).subscribe({
      next: ({ data }) => {
        this.rules = data.rules;
        this.revision = data.revision;
        this.automaticAvailable.set(data.live_automatic_available);
        if (this.ruleId) {
          const original = data.rules.find(rule => rule.id === this.ruleId);
          if (!original) {
            this.error.set('This reply rule was not found.');
            return;
          }
          this.rule = { ...original, ratings: [...original.ratings] };
        } else {
          if (data.rules.length >= 30) {
            this.error.set('Remove an existing rule before adding another.');
            return;
          }
          this.rule.id = crypto.randomUUID();
        }
        this.ready.set(true);
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }

  setRating(rule: ReviewReplyRule, rating: number) {
    rule.ratings = rule.ratings.includes(rating) ? rule.ratings.filter(value => value !== rating)
      : [...rule.ratings, rating].sort((left, right) => left - right);
    if (rating <= 3 && rule.action === 'automatic') rule.action = 'template';
    rule.automatic_consent = false;
  }

  conflict(rule: ReviewReplyRule): ReviewReplyRule | undefined {
    return this.rules.find(other => other.id !== rule.id && rule.ratings.some(rating => other.ratings.includes(rating))
      && (other.text === 'any' || rule.text === 'any' || other.text === rule.text)
      && (other.photo === 'any' || rule.photo === 'any' || other.photo === rule.photo));
  }

  get canSave(): boolean {
    const rule = this.rule;
    return this.ready() && !this.busy() && !!rule.name.trim() && rule.ratings.length > 0 && !this.conflict(rule)
      && (rule.action === 'manual' || !!rule.template?.trim());
  }

  requestSave() {
    if (this.canSave) this.confirmation().open('Save', this.rule.name.trim());
  }

  save() {
    if (!this.canSave) return;
    const updated = this.ruleId ? this.rules.map(rule => rule.id === this.ruleId ? this.rule : rule)
      : [...this.rules, this.rule];
    this.busy.set(true);
    this.error.set('');
    this.api.saveReviewRules(updated, this.revision).pipe(
      takeUntilDestroyed(this.destroy), finalize(() => this.busy.set(false)),
    ).subscribe({
      next: () => void this.router.navigate(['/reviews/rules'], {
        replaceUrl: true, state: { replyRulesNotice: this.ruleId ? 'Reply rule updated.' : 'Reply rule added.' },
      }),
      error: (error: Error) => this.error.set(error.message),
    });
  }
}
