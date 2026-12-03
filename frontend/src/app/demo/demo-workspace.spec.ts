import { DemoWorkspace, Review } from './demo-workspace';

describe('DemoWorkspace', () => {
  const workspace = new DemoWorkspace();

  const review = (rating: number): Review => ({
    id: 42, businessId: 1, author: 'Example Reviewer', rating, comment: 'Example feedback', reply: '',
  });

  it.each([1, 2, 3])('blocks automated drafts for a %i-star review', rating => {
    expect(workspace.canDraft(review(rating))).toBe(false);
    expect(workspace.draftReply(review(rating))).toBeNull();
  });

  it.each([4, 5])('previews a draft for a %i-star review without saving it', rating => {
    const sample = review(rating);
    expect(workspace.draftReply(sample)).toContain('Thank you');
    expect(sample.reply).toBe('');
  });

  it('records profile edits and preserves the failed and successful sync attempts', () => {
    const demo = new DemoWorkspace();
    const business = demo.businesses[4];
    const account = demo.account(business.accountId)!;
    const previousPhone = business.phone;
    demo.saveBusiness(business, { ...business, phone: '+91 20 5555 0000' });
    expect(demo.changes[0]).toMatchObject({ field: 'Phone', previous: previousPhone, status: 'Pending' });
    expect(business.status).toBe('Needs attention');
    const lastSync = business.syncedAt;
    demo.sync(business);
    expect(business.status).toBe('Needs attention');
    expect(business.syncedAt).toBe(lastSync);
    account.status = 'Connected';
    demo.sync(business);
    expect(business.status).toBe('Synced');
    expect(demo.changes.slice(0, 2).map(change => change.status)).toEqual(['Synced', 'Needs attention']);
  });
});

