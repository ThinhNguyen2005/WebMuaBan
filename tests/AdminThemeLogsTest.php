<?php
declare(strict_types=1);

require_once __DIR__ . '/TestHarness.php';
require_once __DIR__ . '/../app/Models/admin/ThemeModel.php';
require_once __DIR__ . '/../app/Models/admin/AdminLogModel.php';
require_once __DIR__ . '/../app/Models/admin/LogPresentation.php';
require_once __DIR__ . '/../app/Models/admin/LogCsv.php';

$t = new TestHarness();
$t->assertEquals('Duyệt sản phẩm', adminLogActionLabel('product_approve'), 'Admin log actions use Vietnamese labels');
$t->assertEquals("'=SUM(1,1)", logCsvCell('=SUM(1,1)'), 'CSV formula input is neutralized');
putenv('ADMIN_LOG_EXPORT_IDS=992');
$t->assertTrue(adminLogPermission('export', ['user_role' => 'admin', 'user_id' => 992]), 'Allowlisted admin can export logs');
$t->assertTrue(!adminLogPermission('export', ['user_role' => 'admin', 'user_id' => 991]), 'Non-allowlisted admin cannot export logs');
putenv('ADMIN_LOG_EXPORT_IDS');
$theme = new ThemeModel();
$keys = [
    'storefront_hero_title' => 'hero_title',
    'storefront_hero_subtitle' => 'hero_subtitle',
    'storefront_button_primary' => 'hero_button1_text',
    'storefront_button_secondary' => 'hero_button2_text',
    'storefront_primary_color' => 'color',
    'storefront_secondary_color' => 'color',
    'storefront_background_color' => 'color',
    'storefront_text_color' => 'color',
];
$before = [];
$logAction = null;
foreach ($keys as $key => $_type) {
    $stmt = $t->pdo->prepare('SELECT setting_value, setting_type, description FROM admin_theme_settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $before[$key] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

try {
    $marker = 'QA theme ' . bin2hex(random_bytes(5));
    $admin = $t->createTestUser('admin');
    $jar = $t->newCookieJar('admin_theme_editor');
    $login = $t->loginViaHttp($admin['email'], $admin['password'], $jar);
    $t->assertTrue(in_array($login['status'], [200, 302], true), 'QA admin can authenticate over HTTP');
    $csrf = $t->fetchCsrfToken($jar, 'public/admin/index.php?page=dashboard');
    $save = $t->httpRequest('POST', 'app/Controllers/admin/ThemeController.php?action=save_settings', [
        'settings' => [
            'storefront_hero_title' => $marker . "\nQA italic",
            'storefront_hero_subtitle' => 'QA storefront subtitle',
            'storefront_button_primary' => 'QA primary',
            'storefront_button_secondary' => 'QA secondary',
            'storefront_primary_color' => '#246842',
            'storefront_secondary_color' => '#55775c',
            'storefront_background_color' => '#f4f1e8',
            'storefront_text_color' => '#223344',
        ],
    ], $jar, ['X-CSRF-Token: ' . $csrf]);
    $t->assertEquals(200, $save['status'], 'Admin theme editor save endpoint accepts settings');
    $saveBody = json_decode($save['body'], true);
    $t->assertTrue(($saveBody['success'] ?? false) === true, 'Admin theme editor returns a successful save');

    $home = $t->httpRequest('GET', '');
    $t->assertEquals(200, $home['status'], 'Theme settings storefront request returns HTTP 200');
    $t->assertContains($marker, $home['body'], 'Saved hero title appears on green storefront');
    $t->assertContains('<em>QA italic</em>', $home['body'], 'Green storefront preserves italic second title line');
    $t->assertContains('QA storefront subtitle', $home['body'], 'Saved hero subtitle appears on green storefront');
    $t->assertContains('QA primary', $home['body'], 'Saved primary CTA appears on green storefront');
    $t->assertContains('--green-store-primary: #246842', $home['body'], 'Saved green storefront color is rendered independently');
    $t->assertContains('--green-store-background: #f4f1e8', $home['body'], 'Saved storefront background color is rendered');
    $t->assertContains('--green-store-text: #223344', $home['body'], 'Saved storefront text color is rendered');
    $t->assertEquals('#246842', $theme->getThemeSetting('storefront_primary_color'), 'Green storefront color setting persists and reloads');

    $logAction = 'qa_theme_logs_' . bin2hex(random_bytes(4));
    $adminId = (int)$t->pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    if ($adminId > 0) {
        $t->pdo->prepare('INSERT INTO admin_action_logs (admin_id, action, details, created_at) VALUES (?, ?, ?, ?)')->execute([$adminId, $logAction, 'date-boundary QA', '2026-12-20 18:30:00']);
        $adminLogs = getAdminActionLogs($t->pdo, ['action' => $logAction, 'from_date' => '2026-12-20', 'to_date' => '2026-12-20']);
        $t->assertEquals(1, count($adminLogs), 'Admin log date filter includes actions later on the end date');
        $t->pdo->prepare('DELETE FROM admin_action_logs WHERE action = ?')->execute([$logAction]);
    } else {
        $t->assertTrue(false, 'QA database has an admin for log filter verification');
    }
} finally {
    if ($logAction !== null) {
        $t->pdo->prepare('DELETE FROM admin_action_logs WHERE action = ?')->execute([$logAction]);
    }
    if (isset($admin['id'])) {
        $t->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$admin['id']]);
    }
    foreach ($before as $key => $row) {
        if ($row === null) {
            $stmt = $t->pdo->prepare('DELETE FROM admin_theme_settings WHERE setting_key = ?');
            $stmt->execute([$key]);
        } else {
            $stmt = $t->pdo->prepare('UPDATE admin_theme_settings SET setting_value = ?, setting_type = ?, description = ? WHERE setting_key = ?');
            $stmt->execute([$row['setting_value'], $row['setting_type'], $row['description'], $key]);
        }
    }
}

exit($t->summary('AdminThemeLogsTest'));
