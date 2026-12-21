<?php

/**
 * Router for PHP's built-in server (Render demo runs `php -S`).
 *
 * Without this, using public/index.php as the router sends EVERY request
 * through Laravel — including /build/assets/*.js — which redirects to
 * /dashboard, so JS/CSS never load and the page renders blank.
 *
 * Existing files under public/ are served directly; everything else
 * goes to the Laravel front controller.
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

if ($uri !== '/' && file_exists(__DIR__.'/public'.$uri) && ! is_dir(__DIR__.'/public'.$uri)) {
    return false;
}

require_once __DIR__.'/public/index.php';
