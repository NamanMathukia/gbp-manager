// Lists saved rules and requires one confirmation before removing one.
import { Location } from '@angular/common';
import { Component, DestroyRef, inject, signal, viewChild } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { finalize, switchMap } from 'rxjs';
import { ApiService, ReviewReplyRule } from '../../../services/api.service';
import { RuleConfirmationComponent } from './rule-confirmation.component';

@Component({
  imports: [RouterLink, RuleConfirmationComponent],
  templateUrl: './review-rules.page.html',
})
export class ReviewRulesPage {
  private readonly api = inject(ApiService);
  private readonly destroy = inject(DestroyRef);
  private readonly confirmation = viewChild.required<RuleConfirmationComponent>('confirmation');
  private readonly location = inject(Location);
  private revision = '';
  private pendingRuleId: string | null = null;

  readonly rules = signal<ReviewReplyRule[]>([]);
  readonly busy = signal(false);
  readonly ready = signal(false);
  readonly error = signal('');
  readonly notice = signal((this.location.getState() as { replyRulesNotice?: string } | null)?.replyRulesNotice ?? '');

  constructor() {
    this.busy.set(true);
    this.api.getReviewRules().pipe(takeUntilDestroyed(this.destroy), finalize(() => this.busy.set(false))).subscribe({
      next: ({ data }) => {
        this.rules.set(data.rules);
        this.revision = data.revision;
        this.ready.set(true);
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }

  requestRemoval(rule: ReviewReplyRule) {
    if (this.busy()) return;
    this.pendingRuleId = rule.id;
    this.confirmation().open('Delete', rule.name);
  }

  remove() {
    const id = this.pendingRuleId;
    if (!id || this.busy()) return;
    this.pendingRuleId = null;
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    this.api.saveReviewRules(this.rules().filter(rule => rule.id !== id), this.revision).pipe(
      switchMap(() => {
        this.rules.update(rows => rows.filter(rule => rule.id !== id));
        this.notice.set('Reply rule removed.');
        return this.api.getReviewRules();
      }),
      takeUntilDestroyed(this.destroy),
      finalize(() => this.busy.set(false)),
    ).subscribe({
      next: ({ data }) => {
        this.rules.set(data.rules);
        this.revision = data.revision;
      },
      error: (error: Error) => this.error.set(error.message),
    });
  }
}
