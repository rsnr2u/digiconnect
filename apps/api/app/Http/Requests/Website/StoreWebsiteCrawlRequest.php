<?php

namespace App\Http\Requests\Website;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWebsiteCrawlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('crawl', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'max_pages' => ['sometimes', 'integer', 'min:1', 'max:'.config('crawler.max_pages_limit')],
            'max_depth' => ['sometimes', 'integer', 'min:0', 'max:'.config('crawler.max_depth_limit')],
            'crawl_delay_ms' => ['sometimes', 'integer', 'min:0', 'max:'.config('crawler.max_crawl_delay_ms')],
        ];
    }
}
