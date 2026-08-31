<?php

namespace Database\Factories;

use App\Enums\CmsPublicationAction;
use App\Enums\CmsPublicationStatus;
use App\Models\CmsConnection;
use App\Models\CmsPublication;
use App\Models\ContentDocument;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CmsPublication>
 *
 * `website_id`/`content_document_id`/`cms_connection_id` default to
 * *independent* factory-created websites -- callers that need them
 * consistent (the normal case for a real publication) should create the
 * website once and pass it to all three explicitly, e.g.:
 * `CmsPublication::factory()->for($website)->for($document)->for($connection, 'connection')`.
 */
class CmsPublicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'content_document_id' => ContentDocument::factory()->approved(),
            'cms_connection_id' => CmsConnection::factory(),
            'requested_by' => User::factory(),
            'action' => CmsPublicationAction::Push,
            'status' => CmsPublicationStatus::Pending,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn () => [
            'status' => CmsPublicationStatus::Succeeded,
            'remote_post_id' => '42',
            'remote_url' => 'https://example.com/?p=42',
        ]);
    }
}
