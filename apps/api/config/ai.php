<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default AI credit limit
    |--------------------------------------------------------------------------
    |
    | spec §38 "AI Cost Control": every organization gets a monthly AI
    | credit quota. This is a system-wide placeholder default applied to
    | every new organization until Phase 12 (billing) assigns a real
    | per-plan limit (Starter/Growth/Agency, spec §39) -- it is
    | deliberately NOT presented as a real plan figure (CLAUDE.md "no
    | invented precision"), just the floor every org starts at so §38's
    | "never allow unlimited uncontrolled AI API usage" holds from day one.
    |
    */

    'default_credit_limit' => (int) env('DEFAULT_AI_CREDIT_LIMIT', 50),

];
