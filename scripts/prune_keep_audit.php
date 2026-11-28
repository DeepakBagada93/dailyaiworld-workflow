<?php

/**
 * Daily AI World — Live Hostinger Keep-List & Delete Audit
 *
 * Audits and cleans ONLY the live Hostinger MySQL database (`u775719140_dailyai`).
 * Local DB is not used or modified.
 *
 * Protected articles (NEVER deleted):
 *  1. Google Search Console (180-day clicks/impressions + URL Inspection PASS cache)
 *  2. Google Analytics GA4 (90-day screenPageViews > 0)
 *  3. Backlink sources (Dev.to syndicated, Wikipedia tracker, Awesome-MCP GitHub docs)
 *  4. ArticleController $redirectMap targets
 *  5. High-view pillars (view_count >= 1000) unless --strict is passed
 *
 * Usage:
 *   php scripts/prune_keep_audit.php            # Dry-run report against live Hostinger DB
 *   php scripts/prune_keep_audit.php --execute  # Export Hostinger backup + delete unprotected rows
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$execute = in_array('--execute', $argv, true);
$strict = in_array('--strict', $argv, true);

// Configure live Hostinger MySQL connection
config([
    'database.connections.hostinger' => [
        'driver' => 'mysql',
        'host' => 'srv1334.hstgr.io',
        'port' => '3306',
        'database' => 'u775719140_dailyai',
        'username' => 'u775719140_admin',
        'password' => 'Dailyaiworld@3093',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
        'strict' => false,
        'options' => [PDO::ATTR_TIMEOUT => 30],
    ]
]);

$credPath = __DIR__ . '/../storage/credentials/google-indexing-service-account.json';
if (!file_exists($credPath)) {
    fwrite(STDERR, "Error: Credentials file not found at $credPath\n");
    exit(1);
}
$creds = json_decode(file_get_contents($credPath), true);

function b64url(string $data): string {
    return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
}

function getGoogleToken(array $creds, string $scope): ?string {
    $now = time();
    $header = ['alg' => 'RS256', 'typ' => 'JWT'];
    $claims = [
        'iss'   => $creds['client_email'],
        'scope' => $scope,
        'aud'   => 'https://oauth2.googleapis.com/token',
        'exp'   => $now + 3600,
        'iat'   => $now,
    ];
    $sigInput = b64url(json_encode($header)) . '.' . b64url(json_encode($claims));
    $privateKey = openssl_pkey_get_private($creds['private_key']);
    openssl_sign($sigInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
    $jwt = $sigInput . '.' . b64url($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion'  => $jwt,
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = json_decode(curl_exec($ch), true);
    return $res['access_token'] ?? null;
}

function extractSlugFromUrl(string $urlOrPath): ?string {
    $path = parse_url(trim($urlOrPath), PHP_URL_PATH) ?: '';
    if (preg_match('#^/(?:workflow|mcp-directory|blogs)/([^/]+)/?$#', $path, $m)) {
        return $m[1];
    }
    return null;
}

$keepReasons = [];
$addKeep = function (?string $slug, string $reason) use (&$keepReasons) {
    if (!$slug) return;
    $keepReasons[$slug] = $keepReasons[$slug] ?? [];
    if (!in_array($reason, $keepReasons[$slug], true)) {
        $keepReasons[$slug][] = $reason;
    }
};

echo "\n=======================================================\n";
echo "   DAILY AI WORLD — LIVE HOSTINGER KEEP-LIST & DELETE\n";
echo "   Mode: " . ($execute ? "🔴 EXECUTE (LIVE HOSTINGER BACKUP + DELETE)" : "🟢 DRY-RUN (LIVE HOSTINGER READ-ONLY)") . "\n";
echo "=======================================================\n\n";

// 1. Google Search Console (180 days, up to 5000 pages)
echo "1. Querying Google Search Console (180 days)...\n";
$gscToken = getGoogleToken($creds, 'https://www.googleapis.com/auth/webmasters.readonly');
$gscCount = 0;
if ($gscToken) {
    $siteUrl = urlencode('https://dailyaiworld.com/');
    $ch = curl_init("https://www.googleapis.com/webmasters/v3/sites/{$siteUrl}/searchAnalytics/query");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$gscToken}",
        "Content-Type: application/json",
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'startDate'  => date('Y-m-d', strtotime('-180 days')),
        'endDate'    => date('Y-m-d', strtotime('-1 day')),
        'dimensions' => ['page'],
        'rowLimit'   => 5000,
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $gscData = json_decode(curl_exec($ch), true);
    foreach (($gscData['rows'] ?? []) as $row) {
        $page = $row['keys'][0] ?? '';
        $clicks = $row['clicks'] ?? 0;
        $impr = $row['impressions'] ?? 0;
        if ($clicks > 0 || $impr > 0) {
            $slug = extractSlugFromUrl($page);
            if ($slug) {
                $addKeep($slug, "GSC ({$clicks}c/{$impr}i)");
                $gscCount++;
            }
        }
    }
}
echo "   -> Protected from GSC Search Analytics: {$gscCount} article slugs\n";

// 2. GSC URL Inspection Cache
echo "2. Checking URL Inspection Cache...\n";
$cachePath = __DIR__ . '/../storage/app/url_indexing_status_cache.json';
$inspectedCount = 0;
if (file_exists($cachePath)) {
    $cache = json_decode(file_get_contents($cachePath), true) ?? [];
    foreach ($cache as $url => $info) {
        $verdict = strtoupper($info['verdict'] ?? '');
        $coverage = strtolower($info['coverage'] ?? '');
        if ($verdict === 'PASS' || (str_contains($coverage, 'indexed') && !str_contains($coverage, 'not indexed'))) {
            $slug = extractSlugFromUrl($url);
            if ($slug) {
                $addKeep($slug, "GSC-Indexed");
                $inspectedCount++;
            }
        }
    }
}
echo "   -> Protected from URL Inspection Cache (PASS): {$inspectedCount} article slugs\n";

// 3. Google Analytics GA4 (90 days, top 1000 paths)
echo "3. Querying Google Analytics GA4 (90 days)...\n";
$gaToken = getGoogleToken($creds, 'https://www.googleapis.com/auth/analytics.readonly');
$gaCount = 0;
if ($gaToken) {
    $propertyId = getenv('GA_PROPERTY_ID') ?: '518661645';
    $ch = curl_init("https://analyticsdata.googleapis.com/v1beta/properties/{$propertyId}:runReport");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$gaToken}",
        "Content-Type: application/json",
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'dateRanges' => [['startDate' => '90daysAgo', 'endDate' => 'today']],
        'dimensions' => [['name' => 'pagePath']],
        'metrics'    => [['name' => 'screenPageViews']],
        'limit'      => 1000,
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $gaData = json_decode(curl_exec($ch), true);
    foreach (($gaData['rows'] ?? []) as $row) {
        $path = $row['dimensionValues'][0]['value'] ?? '';
        $views = (int)($row['metricValues'][0]['value'] ?? 0);
        if ($views > 0) {
            $slug = extractSlugFromUrl($path);
            if ($slug) {
                $addKeep($slug, "GA4 ({$views}v)");
                $gaCount++;
            }
        }
    }
}
echo "   -> Protected from GA4 (90d views > 0): {$gaCount} article slugs\n";

// 4. Dev.to Syndicated Backlinks
echo "4. Checking Dev.to syndicated backlinks...\n";
$devtoPath = __DIR__ . '/../storage/app/devto_syndicated.json';
$devtoCount = 0;
if (file_exists($devtoPath)) {
    $devto = json_decode(file_get_contents($devtoPath), true) ?? [];
    foreach ($devto as $item) {
        $slug = extractSlugFromUrl($item['canonical_url'] ?? '');
        if ($slug) {
            $addKeep($slug, "Backlink:Dev.to");
            $devtoCount++;
        }
    }
}
echo "   -> Protected from Dev.to backlinks: {$devtoCount} article slugs\n";

// 5. Wikipedia Backlinks Tracker
echo "5. Checking Wikipedia citation tracker...\n";
$wikiPath = __DIR__ . '/../.agent/skills/dailyai-wiki-backlinks/tracker.json';
$wikiCount = 0;
if (file_exists($wikiPath)) {
    $wikiRaw = file_get_contents($wikiPath);
    if (preg_match_all('#https://dailyaiworld\.com/(?:workflow|mcp-directory|blogs)/([a-zA-Z0-9\-_]+)#', $wikiRaw, $matches)) {
        foreach (array_unique($matches[1]) as $slug) {
            $addKeep($slug, "Backlink:Wikipedia");
            $wikiCount++;
        }
    }
}
echo "   -> Protected from Wikipedia tracker: {$wikiCount} article slugs\n";

// 6. GitHub Awesome MCP Submissions
echo "6. Checking GitHub Awesome MCP submissions...\n";
$mcpDocPath = __DIR__ . '/../docs/AWESOME_MCP_SERVERS_SUBMISSIONS.md';
$mcpDocCount = 0;
if (file_exists($mcpDocPath)) {
    $mcpRaw = file_get_contents($mcpDocPath);
    if (preg_match_all('#/(?:workflow|mcp-directory|blogs)/([a-zA-Z0-9\-_]+)#', $mcpRaw, $matches)) {
        foreach (array_unique($matches[1]) as $slug) {
            $addKeep($slug, "Backlink:GitHub-MCP");
            $mcpDocCount++;
        }
    }
}
echo "   -> Protected from Awesome-MCP docs: {$mcpDocCount} article slugs\n";

// 7. ArticleController $redirectMap targets
echo "7. Checking ArticleController \$redirectMap targets...\n";
$ctrlRaw = file_get_contents(__DIR__ . '/../app/Http/Controllers/ArticleController.php');
$redirCount = 0;
if (preg_match('/\$redirectMap\s*=\s*\[(.*?)\];/s', $ctrlRaw, $rm)) {
    if (preg_match_all('/=>\s*[\'"]([a-zA-Z0-9\-_]+)[\'"]/', $rm[1], $targets)) {
        foreach (array_unique($targets[1]) as $slug) {
            $addKeep($slug, "RedirectMap-Target");
            $redirCount++;
        }
    }
}
echo "   -> Protected as 301 redirect targets: {$redirCount} article slugs\n";

// 8. Query LIVE Hostinger DB
echo "8. Fetching articles from LIVE Hostinger DB...\n";
$liveArticles = DB::connection('hostinger')
    ->table('articles')
    ->select('id', 'slug', 'title', 'status', 'category_id', 'view_count', 'published_at')
    ->get();

$keepIds = [];
$deleteIds = [];

foreach ($liveArticles as $a) {
    $isProtected = isset($keepReasons[$a->slug]);
    if (!$strict && (int)$a->view_count >= 1000) {
        $addKeep($a->slug, "HighViews({$a->view_count})");
        $isProtected = true;
    }
    if ($isProtected) {
        $keepIds[] = $a->id;
    } else {
        $deleteIds[] = $a->id;
    }
}

echo "\n=======================================================\n";
echo "   AUDIT SUMMARY (LIVE Hostinger DB)\n";
echo "=======================================================\n";
echo "  • Total Articles on Hostinger: " . $liveArticles->count() . "\n";
echo "  • KEEP (Protected):            " . count($keepIds) . "\n";
echo "  • DELETE (Unprotected):        " . count($deleteIds) . "\n";

$report = [
    'generated_at' => date('c'),
    'target' => 'hostinger_live',
    'total_articles' => $liveArticles->count(),
    'keep_count' => count($keepIds),
    'delete_count' => count($deleteIds),
    'kept_articles' => $liveArticles->whereIn('id', $keepIds)->map(fn($a) => [
        'id' => $a->id,
        'slug' => $a->slug,
        'title' => $a->title,
        'views' => $a->view_count,
        'reasons' => $keepReasons[$a->slug] ?? [],
    ])->values()->all(),
    'delete_ids' => $deleteIds,
];
$reportPath = __DIR__ . '/../storage/app/prune_audit_report.json';
file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "  • Report saved: storage/app/prune_audit_report.json\n";

if (!$execute) {
    echo "\n🟢 Dry-run complete. No live rows were modified.\n";
    exit(0);
}

// Execute mode: export full Hostinger backup first, then delete unprotected rows on Hostinger
$backupPath = __DIR__ . '/../storage/app/hostinger_articles_backup_' . date('Ymd_His') . '.json';
$fullBackup = DB::connection('hostinger')->table('articles')->get()->toArray();
file_put_contents($backupPath, json_encode($fullBackup, JSON_UNESCAPED_UNICODE));
echo "\n💾 Full Hostinger backup saved: storage/app/" . basename($backupPath) . " (" . count($fullBackup) . " rows)\n";

if (!empty($deleteIds)) {
    $beforeCount = $liveArticles->count();
    foreach (array_chunk($deleteIds, 200) as $chunk) {
        DB::connection('hostinger')->table('articles')->whereIn('id', $chunk)->delete();
    }
    $afterCount = DB::connection('hostinger')->table('articles')->count();
    echo "🌐 Hostinger live DB cleaned: {$beforeCount} -> {$afterCount} articles (" . ($beforeCount - $afterCount) . " deleted).\n";
}

echo "\n✅ Live Hostinger cleanup complete!\n\n";
