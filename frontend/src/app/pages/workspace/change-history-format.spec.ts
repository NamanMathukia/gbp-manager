// Covers readable audit differences, changed hours, and Google confirmation messages.
import { ChangeHistoryItem } from '../../services/api.service';
import { summarizeChange } from './change-history-format';

const sync: ChangeHistoryItem = {
  id: 1, business_id: 2, google_account_id: 3, action_type: 'profile_synced', entity_type: 'business',
  entity_id: '2', field_name: 'profile', previous_value: null, new_value: null,
  status: 'success', error_details: null, created_at: '2026-12-09 06:50:00',
};

describe('Change history formatting', () => {
  it('excludes unchanged profile fields and Google metadata', () => {
    const change = summarizeChange({
      ...sync,
      previous_value: JSON.stringify({ location_name: 'Example shop', phone_number: '111', google_location_id: 'old' }),
      new_value: JSON.stringify({ phone_number: '222', location_name: 'Example shop', google_location_id: 'new' }),
    });
    expect(change.actionLabel).toBe('Business profile synced');
    expect(change.changes).toEqual([{ field: 'Phone number', before: '111', after: '222' }]);
  });

  it('shows only the opening-hours periods that changed', () => {
    const monday = { openDay: 'MONDAY', closeDay: 'MONDAY', openTime: '09:00', closeTime: '18:00' };
    const friday = { ...monday, openDay: 'FRIDAY', closeDay: 'FRIDAY' };
    const before = {
      ...monday, openTime: { hours: 9 }, closeTime: { hours: 18 },
    };
    const change = summarizeChange({
      ...sync, action_type: 'profile_updated',
      previous_value: JSON.stringify({ regularHours: { periods: [before, friday] } }),
      new_value: JSON.stringify({ regularHours: [friday, { ...monday, openTime: '10:00' }] }),
    });
    expect(change.changes).toEqual([{
      field: 'Opening hours', before: 'Monday 09:00 to 18:00', after: 'Monday 10:00 to 18:00',
    }]);
  });

  it('shows an individually tracked edit as pending until confirmation', () => {
    const pending = summarizeChange({
      ...sync, action_type: 'profile_updated', field_name: 'title', status: 'pending',
      previous_value: '{"title":"Old name"}', new_value: '{"title":"New name"}',
    });
    expect(pending.statusLabel).toBe('Pending Google confirmation');
    expect(pending.changes).toEqual([{ field: 'Business name', before: 'Old name', after: 'New name' }]);
  });

  it('summarizes imports and keeps operation failures visible', () => {
    const importResult = summarizeChange({ ...sync, action_type: 'reviews_imported', new_value: '3' });
    expect(importResult.note).toBe('3 reviews imported.');
    expect(importResult.changes).toEqual([]);
    const failure = summarizeChange({ ...sync, status: 'failed', error_details: 'Google authorization expired.' });
    expect(failure.note).toBe('Google authorization expired.');
  });
});
