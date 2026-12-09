// Covers UTC-to-IST display and preserves the meaning of timestamps that already carry an offset.
import { TestBed } from '@angular/core/testing';
import { WorkspaceDatePipe } from './workspace-date.pipe';

describe('WorkspaceDatePipe', () => {
  it('displays a stored UTC sync timestamp in IST and labels the offset', () => {
    const pipe = TestBed.runInInjectionContext(() => new WorkspaceDatePipe());

    expect(pipe.transform('2026-12-09 06:50:00', 'MMM d, h:mm a ZZZZ', '+0530'))
      .toBe('Dec 9, 12:20 PM GMT+05:30');
    expect(pipe.transform('2026-12-09T12:20:00+05:30', 'MMM d, h:mm a', '+0530'))
      .toBe('Dec 9, 12:20 PM');
    expect(pipe.transform(null, 'MMM d, h:mm a')).toBeNull();
  });
});
