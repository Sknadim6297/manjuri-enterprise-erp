<?php

/**
 * Shared-hosting fallback when the document root cannot be set to /public.
 * Prefer pointing the vhost/document root at the /public directory.
 */

require __DIR__.'/public/index.php';
