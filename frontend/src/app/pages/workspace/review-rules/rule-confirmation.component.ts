// Reuses a single confirmation dialog for rule saves and removals.
import { ChangeDetectorRef, Component, ElementRef, inject, output, viewChild } from '@angular/core';

@Component({
  selector: 'app-rule-confirmation',
  template: `
    <dialog #dialog aria-labelledby="rule-confirmation-title">
      <h2 id="rule-confirmation-title">Confirm {{ action }}</h2>
      <p><strong>{{ ruleName }}</strong></p>
      <div class="actions">
        <button type="button" (click)="close()">Cancel</button>
        <button type="button" class="primary" (click)="confirm()">Confirm {{ action }}</button>
      </div>
    </dialog>
  `,
  styles: [`
    dialog { width: min(90vw, 420px); padding: 22px; border: 1px solid var(--line); border-radius: 10px;
      background: var(--panel); color: var(--ink); }
    dialog::backdrop { background: rgb(0 0 0 / 55%); }
  `],
})
export class RuleConfirmationComponent {
  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('dialog');
  private readonly changeDetector = inject(ChangeDetectorRef);
  readonly confirmed = output<void>();
  action: 'Save' | 'Delete' = 'Save';
  ruleName = '';

  open(action: 'Save' | 'Delete', name: string) {
    this.action = action;
    this.ruleName = name;
    // Render the current action before opening the native dialog.
    this.changeDetector.detectChanges();
    this.dialog().nativeElement.showModal();
  }

  confirm() {
    if (!this.dialog().nativeElement.open) return;
    this.close();
    this.confirmed.emit();
  }

  close() {
    this.dialog().nativeElement.close();
  }
}
