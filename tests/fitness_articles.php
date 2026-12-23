<?php
declare(strict_types=1);

// Focused fitness checks for the articles view and its owned stylesheet.
$root = dirname(__DIR__);
$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) $failures[] = $message;
};
$valid = static function (string $view, string $css): bool {
    if (!preg_match("~assetUrl\\('assets/css/articles\\.css'\\)~", $view) || !str_contains($css, '.wm-articles')) return false;
    if (preg_match('~\\b(?:INSERT|UPDATE|DELETE|SELECT)\\b|\\b(?:PDO|mysqli)\\b|\\b[A-Z][A-Za-z0-9_]*(?:Model|Service|Repository|Controller)\\b|\\$[A-Za-z0-9_]*(?:model|service|repository)\\b~i', $view)) return false;
    if (preg_match('~(?:require|include)(?:_once)?\\s*(?:\\(|)\\s*[^;]*(?:Controller|Model|Service)~i', $view)) return false;
    if (preg_match('~@import|url\\(\\s*["\']?[^)]*articles\\.css~i', $css)) return false;
    if (preg_match('~(?:^|[},])\\s*(?:html|body|:root|\\*)\\b|(?:^|[},])\\s*(?:h[1-6]|a|p|img)\\s*[,:{]~m', $css)) return false;
    preg_match_all('/@media[^{}]*\\{/', $css, $mediaStarts, PREG_OFFSET_CAPTURE);
    $mediaRanges = [];
    foreach ($mediaStarts[0] as [$header, $start]) {
        $depth = 1;
        for ($i = $start + strlen($header), $length = strlen($css); $i < $length && $depth; $i++) {
            if ($css[$i] === '{') $depth++;
            if ($css[$i] === '}') $depth--;
        }
        $mediaRanges[] = [$start, $i - 1, trim($header)];
    }
    $flatCss = preg_replace_callback('/@media[^{}]*\\{/', static fn(array $match): string => str_repeat(' ', strlen($match[0])), $css) ?? $css;
    preg_match_all('/([^{}]+)\\{([^{}]*)\\}/', $flatCss, $rules, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $seen = [];
    foreach ($rules as $rule) {
        $offset = $rule[1][1] + (strlen($rule[1][0]) - strlen(ltrim($rule[1][0])));
        $mediaContext = '';
        foreach ($mediaRanges as [$start, $end, $context]) if ($offset >= $start && $offset <= $end) $mediaContext .= $context;
        $selector = trim(preg_replace('/\\s+/', ' ', preg_replace('/^[\\s{}]+/', '', $rule[1][0])));
        foreach (explode(',', $selector) as $part) if (!str_starts_with(trim($part), '.wm-articles')) return false;
        preg_match_all('/([a-z-]+)\\s*:\\s*([^;]+);/i', $rule[2][0], $decls, PREG_SET_ORDER);
        foreach ($decls as $decl) {
            $key = $mediaContext . '|' . $selector . '|' . strtolower($decl[1]);
            $value = trim($decl[2]);
            if (isset($seen[$key]) && $seen[$key] !== $value) return false;
            $seen[$key] = $value;
        }
    }
    return (bool) $rules;
};

$view = file_get_contents($root . '/app/View/green/articles.php') ?: '';
$cssPath = $root . '/public/assets/css/articles.css';
$css = is_file($cssPath) ? (file_get_contents($cssPath) ?: '') : '';
$router = file_get_contents($root . '/app/Core/Router.php') ?: '';
$check($valid($view, $css), 'articles view/CSS ownership, dependency, global selector, or conflicting declaration regression');
$check(str_contains($view, 'font-awesome/6.4.0/css/all.min.css'), 'shared header Font Awesome stylesheet dependency missing');
$check((bool) preg_match("~'/articles'\\s*=>\\s*\\['type'\\s*=>\\s*'callable',\\s*'policy'\\s*=>\\s*PolicyMiddleware::POLICY_PUBLIC~", $router), 'GET /articles public route ownership changed');
$check(str_contains($view, 'if (!$articles)') && str_contains($view, 'Bài viết đang được chuẩn bị.'), 'articles empty state is no longer rendered');

// Mutation guards: valid fixture passes; each prohibited pattern fails.
$fixtureView = "<link href=\"<?= assetUrl('assets/css/articles.css') ?>\">";
$fixtureCss = '.wm-articles h1 { color: green; }';
$check($valid($fixtureView, $fixtureCss), 'positive fixture rejected');
$check($valid($fixtureView, '@media (max-width: 700px) { .wm-articles h1 { color: green; } }'), 'responsive positive fixture rejected');
$check(!$valid(str_replace('articles.css', 'green-content.css', $fixtureView), $fixtureCss), 'unversioned/wrong asset fixture accepted');
$check(!$valid($fixtureView . ' $model->save();', $fixtureCss), 'business dependency fixture accepted');
$check(!$valid($fixtureView . "<?php require_once APP_PATH . '/Models/ArticleModel.php'; ?>", $fixtureCss), 'model include fixture accepted');
$check(!$valid($fixtureView, $fixtureCss . '@import url("articles.css");'), 'cyclic stylesheet dependency fixture accepted');
$check(!$valid($fixtureView, $fixtureCss . ' body { margin: 0; }'), 'global CSS fixture accepted');
$check(!$valid($fixtureView, $fixtureCss . '.wm-articles h1 { color: red; }'), 'conflicting declaration fixture accepted');
$check(!$valid($fixtureView, '.wm-articles h1 { color: red; } @media (max-width: 700px) { .wm-articles h1 { color: green; } } .wm-articles h1 { color: blue; }'), 'conflict outside responsive media fixture accepted');

if ($failures) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $f): string => "FAIL: $f", $failures)) . "\n");
    exit(1);
}
echo "Articles fitness checks passed.\n";
