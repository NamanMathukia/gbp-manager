// A cancelled prompt must not trigger a write.
import { TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { RuleConfirmationComponent } from './rule-confirmation.component';

describe('RuleConfirmationComponent', () => {
  it('emits once after a single confirmation and never after cancelling', () => {
    const fixture = TestBed.createComponent(RuleConfirmationComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    const dialog: HTMLDialogElement = fixture.nativeElement.querySelector('dialog');
    dialog.showModal = () => { dialog.open = true; };
    dialog.close = () => { dialog.open = false; };
    const confirmed = vi.fn();
    component.confirmed.subscribe(confirmed);

    const confirmButton: HTMLButtonElement = dialog.querySelector('button.primary')!;
    component.open('Delete', 'Rule to delete');
    expect(confirmButton.textContent?.trim()).toBe('Confirm Delete');
    expect(dialog.querySelector('strong')?.textContent).toBe('Rule to delete');
    component.close();
    component.confirm();
    expect(confirmed).not.toHaveBeenCalled();

    component.open('Save', 'Example rule');
    expect(confirmButton.textContent?.trim()).toBe('Confirm Save');
    expect(dialog.querySelector('strong')?.textContent).toBe('Example rule');
    confirmButton.click();
    component.confirm();
    expect(confirmed).toHaveBeenCalledTimes(1);
  });
});
