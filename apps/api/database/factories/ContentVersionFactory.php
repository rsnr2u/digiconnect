<?php

namespace Database\Factories;

use App\Models\ContentDocument;
use App\Models\ContentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentVersion>
 */
class ContentVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'content_document_id' => ContentDocument::factory(),
            'version' => 1,
            'title' => 'Web Design in Hyderabad: A Practical Guide',
            'body' => '<h1>Web Design in Hyderabad</h1><p>Acme builds websites for local businesses.</p>',
            'meta_title' => 'Web Design Hyderabad | Acme',
            'meta_description' => 'Acme designs fast, modern websites for Hyderabad businesses.',
            'edited_by' => null,
        ];
    }
}
