<?php
/**
 * Unified Front Controller for storefront, APIs, webhooks, and legacy aliases.
 */

require_once __DIR__ . '/../config/bootstrap.php';
require_once APP_PATH . '/Core/Router.php';

Router::dispatch();
