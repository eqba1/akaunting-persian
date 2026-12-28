<?php

return [
    /*
     * The hosted Apps marketplace is intentionally unavailable in this distribution.
     * Keep this server-side switch false so direct URLs and write actions stay blocked.
     */
    'enabled' => false,

    /*
     * Requests to Akaunting's own servers (version checks, plan limits, app lists) run while a page is
     * being built, so an unreachable server delays the page by up to 30 seconds. Off: nothing is sent,
     * and every caller uses its "no answer" fallback.
     */
    'remote_api' => env('AKAUNTING_REMOTE_API', false),
];
