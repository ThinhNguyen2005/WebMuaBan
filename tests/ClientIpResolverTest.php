<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Controllers/auth_helper.php';

$cases = [
    [[ 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '198.51.100.4' ], null, '203.0.113.9'],
    [[ 'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.4, 10.0.0.1' ], '10.0.0.1,10.0.0.2', '198.51.100.4'],
    [[ 'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.4, 10.0.0.1' ], '10.0.0.2', '10.0.0.1'],
    [[ 'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.4, invalid' ], '10.0.0.2', '10.0.0.2'],
    [[ 'REMOTE_ADDR' => '2001:db8::2', 'HTTP_X_FORWARDED_FOR' => '2001:db8::4' ], '2001:db8::2', '2001:db8::4'],
    [[ 'REMOTE_ADDR' => 'invalid', 'HTTP_X_FORWARDED_FOR' => '198.51.100.4' ], 'invalid', null],
];

foreach ($cases as [$server, $trusted, $expected]) {
    $actual = resolveLogClientIp($server, $trusted);
    if ($actual !== $expected) {
        fwrite(STDERR, 'Resolver mismatch: expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n");
        exit(1);
    }
}

echo '=== ClientIpResolverTest SUMMARY: 6/6 passed, 0 failed ===' . "\n";
