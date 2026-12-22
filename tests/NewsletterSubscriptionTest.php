<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';

$t = new TestHarness();
$email = 'newsletter-' . bin2hex(random_bytes(8)) . '@example.test';
$jar = $t->newCookieJar('newsletter');

try {
    $missingCsrf = $t->httpRequest('POST', 'api/newsletter/subscribe', ['email' => $email], $jar);
    $t->assertEquals(403, $missingCsrf['status'], 'Newsletter signup rejects POST without CSRF');

    $invalid = $t->postWithCsrf('api/newsletter/subscribe', ['email' => 'not-an-email'], $jar);
    $invalidJson = json_decode($invalid['body'], true) ?: [];
    $t->assertEquals(422, $invalid['status'], 'Newsletter signup rejects invalid email');
    $t->assertTrue(($invalidJson['success'] ?? true) === false, 'Invalid email response reports failure');

    $first = $t->postWithCsrf('api/newsletter/subscribe', ['email' => $email], $jar);
    $firstJson = json_decode($first['body'], true) ?: [];
    $t->assertTrue($first['status'] === 200 && ($firstJson['success'] ?? false) === true, 'Newsletter signup stores valid opt-in');

    $again = $t->postWithCsrf('api/newsletter/subscribe', ['email' => strtoupper($email)], $jar);
    $againJson = json_decode($again['body'], true) ?: [];
    $stmt = $t->pdo->prepare('SELECT COUNT(*), status FROM newsletter_subscribers WHERE email = ? GROUP BY status');
    $stmt->execute([$email]);
    $stored = $stmt->fetch(PDO::FETCH_NUM) ?: [];
    $t->assertTrue($again['status'] === 200 && ($againJson['success'] ?? false) === true, 'Newsletter signup duplicate is idempotent');
    $t->assertEquals('1', (string) ($stored[0] ?? ''), 'Duplicate opt-in remains one subscriber row');
    $t->assertEquals('subscribed', (string) ($stored[1] ?? ''), 'Opt-in is stored as subscribed');
} finally {
    $stmt = $t->pdo->prepare('DELETE FROM newsletter_subscribers WHERE email = ?');
    $stmt->execute([$email]);
}

exit($t->summary('NewsletterSubscriptionTest'));
