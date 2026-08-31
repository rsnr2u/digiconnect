<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Crawler defaults (spec §9: "configurable crawl rate, maximum pages,
    | maximum depth")
    |--------------------------------------------------------------------------
    |
    | One editable place for these instead of magic numbers scattered
    | across the request/controller/job. Limits are hard caps a request
    | can't override past -- "do not create an uncontrolled crawler".
    */

    'default_max_pages' => (int) env('CRAWLER_DEFAULT_MAX_PAGES', 50),
    'max_pages_limit' => (int) env('CRAWLER_MAX_PAGES_LIMIT', 200),

    'default_max_depth' => (int) env('CRAWLER_DEFAULT_MAX_DEPTH', 3),
    'max_depth_limit' => (int) env('CRAWLER_MAX_DEPTH_LIMIT', 10),

    'default_crawl_delay_ms' => (int) env('CRAWLER_DEFAULT_CRAWL_DELAY_MS', 500),
    'max_crawl_delay_ms' => (int) env('CRAWLER_MAX_CRAWL_DELAY_MS', 30000),

];
