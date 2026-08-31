<?php

namespace App\Enums;

/**
 * The two user-facing actions spec §25's "create post / update post /
 * publish post" bullets collapse into: `Push` sends the current draft to
 * the CMS as a draft over there too (creating it on first push, updating
 * it on every push after -- decided by whether an earlier successful
 * `CmsPublication` already recorded a `remote_post_id`, see
 * `PublishContentToCmsJob`), `Publish` does the same push then also
 * flips the CMS's own post status live. Modeled as two actions rather
 * than three-plus-a-flag because "create vs. update" is an idempotency
 * detail the job resolves on its own, not a choice a user should have to
 * make each time.
 */
enum CmsPublicationAction: string
{
    case Push = 'push';
    case Publish = 'publish';

    public function label(): string
    {
        return match ($this) {
            self::Push => 'Push',
            self::Publish => 'Publish',
        };
    }
}
