<?php

namespace Tests\Feature;

use Tests\Support\WorkspaceFeatureCase;

final class ReviewRulesEndpointTest extends WorkspaceFeatureCase
{
    public function testRejectsOverlapsAndAllowsDisjointConditionsAcrossRatings(): void
    {
        $base = ['id' => 'first', 'name' => 'Text reply', 'ratings' => [3, 4, 5], 'text' => 'with',
            'photo' => 'any', 'action' => 'template', 'template' => 'Thanks for your feedback.'];
        $other = array_replace($base, ['id' => 'second', 'name' => 'Photo reply', 'ratings' => [5], 'photo' => 'with']);
        $this->request('PUT', 'review-rules', ['rules' => [$base, $other]])->assertStatus(422);
        $other['text'] = 'without';
        $rows = $this->data($this->request('PUT', 'review-rules', ['rules' => [$base, $other]]));
        self::assertSame([3, 4, 5], $rows[0]['ratings']);
        self::assertSame([], $this->data($this->request('GET', 'review-rules', [], 'another-owner'))['rules']);

        $automatic = array_replace($base, ['action' => 'automatic', 'automatic_consent' => true]);
        $this->request('PUT', 'review-rules', ['rules' => [$automatic]])->assertStatus(422);
        self::assertCount(2, $this->data($this->request('GET', 'review-rules'))['rules']);
    }

    public function testAutomaticRulesRequireFirstPartyAuthorizationAndFreshConsentForChanges(): void
    {
        $old = getenv('reviews.automaticOwnerSub');
        try {
            putenv('reviews.automaticOwnerSub=' . $this->owner);
            $rule = ['id' => 'automatic', 'name' => 'Five star thanks', 'ratings' => [5],
                'text' => 'with', 'photo' => 'any', 'action' => 'automatic', 'template' => 'Thank you.'];
            $this->request('PUT', 'review-rules', ['rules' => [$rule]])->assertStatus(422);
            $saved = $this->data($this->request('PUT', 'review-rules', [
                'rules' => [$rule + ['automatic_consent' => true]],
            ]));
            $again = $this->data($this->request('PUT', 'review-rules', ['rules' => [$rule]]));
            self::assertNotEmpty($saved[0]['automatic_from']);
            self::assertSame($saved[0]['automatic_from'], $again[0]['automatic_from']);
            $rule['template'] = 'A different reply.';
            $this->request('PUT', 'review-rules', ['rules' => [$rule]])->assertStatus(422);
        } finally {
            putenv($old === false ? 'reviews.automaticOwnerSub' : 'reviews.automaticOwnerSub=' . $old);
        }
    }

    public function testStaleConfirmationCannotOverwriteANewerRuleList(): void
    {
        $revision = $this->data($this->request('GET', 'review-rules'))['revision'];
        $rule = ['id' => 'new-rule', 'name' => 'Manual', 'ratings' => [3], 'text' => 'any', 'photo' => 'any', 'action' => 'manual'];
        $this->data($this->request('PUT', 'review-rules', ['rules' => [$rule], 'revision' => $revision]));
        $this->request('PUT', 'review-rules', ['rules' => [], 'revision' => $revision])->assertStatus(409);
        self::assertSame('new-rule', $this->data($this->request('GET', 'review-rules'))['rules'][0]['id']);
    }
}
