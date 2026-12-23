<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

header('Content-Type: text/plain; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$basePrefix = rtrim((string) BASE_URL, '/');
$origin = getCanonicalOrigin() . ($basePrefix === '' ? '' : $basePrefix);

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin\n";
echo "Disallow: /api/\n";
echo "Disallow: /cart\n";
echo "Disallow: /checkout\n";
echo "Disallow: /order-lookup\n";
echo "Disallow: /payment/\n";
echo "Disallow: /app/\n";
echo "Disallow: /webhooks/\n";
echo "Disallow: /cron/\n\n";
echo "Sitemap: " . $origin . "/sitemap.xml\n";
