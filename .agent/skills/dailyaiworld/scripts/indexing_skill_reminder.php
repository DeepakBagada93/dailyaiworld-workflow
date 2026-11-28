<?php

/**
 * Daily AI World — Skill Pre-Flight Reminder & Live Stage Guard
 *
 * Runs before every `dailyaiworld` skill session to enforce:
 *  - Live Hostinger DB only (`u775719140_dailyai`)
 *  - Current Stage cap from INDEXING_GROWTH_PLAN.md (Stage 1 = 1-2 flagship articles/session)
 *  - Unified `https://dailyaiworld.com/sitemap.xml` health check
 *  - Core indexing & anti-bloat reminders
 *
 * Usage:
 *   php .agent/skills/dailyaiworld/scripts/indexing_skill_reminder.php
 */

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require_once __DIR__ . '/../../../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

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
        'options' => [PDO::ATTR_TIMEOUT => 20],
    ]
]);

echo "\n=======================================================\n";
echo "   DAILY AI WORLD — SKILL PRE-FLIGHT INDEXING REMINDER\n";
echo "   Date: " . date('Y-m-d H:i:s T') . "\n";
echo "=======================================================\n\n";

try {
    $db = DB::connection('hostinger');
    $total = $db->table('articles')->count();
    $today = $db->table('articles')->whereDate('published_at', date('Y-m-d'))->count();
    $last7 = $db->table('articles')->where('published_at', '>=', date('Y-m-d H:i:s', strtotime('-7 days')))->count();

    echo "📊 LIVE HOSTINGER DB (u775719140_dailyai):\n";
    echo "   • Total Live Articles:     {$total}\n";
    echo "   • Published Today:         {$today} (Stage 1 Cap: 1–2 flagship articles/session)\n";
    echo "   • Published Last 7 Days:   {$last7}\n\n";
} catch (\Throwable $e) {
    echo "⚠️  Hostinger DB Check Failed: " . $e->getMessage() . "\n\n";
}

// Check live unified sitemap.xml
$ch = curl_init('https://dailyaiworld.com/sitemap.xml');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$xml = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$urlCount = $xml ? substr_count($xml, '<url>') : 0;

echo "🗺️  UNIFIED SITEMAP STATUS:\n";
echo "   • https://dailyaiworld.com/sitemap.xml -> HTTP {$httpCode} ({$urlCount} <url> entries)\n\n";

echo "🧭 MANDATORY SKILL REMINDERS (STAGE 1 — LESS BUT POWERFUL):\n";
echo "   1. TARGET: Live Hostinger DB ONLY (do NOT maintain local DB).\n";
echo "   2. CADENCE: 1–2 flagship articles/session (1,300–1,600 words, zero thin stubs).\n";
echo "   3. RESEARCH: Run 3-angle search_web (primary repo/docs, benchmarks, real edge cases).\n";
echo "   4. INTERNAL LINKS: Link 3–5 live HTTP 200 URLs + hubs (/workflows, /mcp-directory, /latest-ai-news).\n";
echo "   5. SYNDICATION: Push 1 flagship post to Dev.to with canonical_url -> dailyaiworld.com.\n";
echo "   6. INDEXING: Verify HTTP 200 + sitemap.xml inclusion, then run:\n";
echo "      php scripts/submit_sitemaps_to_gsc.php\n";
echo "   7. BANNED: NEVER call Google Indexing API (XML sitemap -> GSC is the sole Google channel).\n";
echo "=======================================================\n\n";
