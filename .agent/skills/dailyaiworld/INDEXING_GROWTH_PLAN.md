# Daily AI World — "Less But Powerful → Scale" Indexing & Content Plan

> **Status:** Stage 1 Active (Clean-Core Post-Cleanup Mode)  
> **Live DB:** Hostinger Remote MySQL (`u775719140_dailyai` — `1,044` proven articles)  
> **Sitemap:** Single unified `https://dailyaiworld.com/sitemap.xml` (`word_count >= 600`)  

---

## 🎯 Core Philosophy: Less Volume, Higher Signal, Then Scale
After pruning `770` unindexed/zero-traffic articles, Googlebot needs to see **consistent high-value dispatches that get indexed quickly** before ramping up daily volume.

---

## 📈 3-Stage Scaling Roadmap

### Stage 1: Foundation & Fast Indexation (ACTIVE NOW — Weeks 1–2)
* **Cadence:** **1–2 Flagship Articles per session/day** (never bulk-publish).
* **Word Count:** `1,300 – 1,600` words (dense engineering depth, zero fluff).
* **Topic Selection (High-Intent, Low-Competition):**
  1. **Head-to-Head Showdowns** (`X vs Y` with real latency, token cost, memory benchmarks).
  2. **Production MCP Servers** (complete runnable FastMCP/TypeScript server + client config).
  3. **Real-World Agentic Workflows** (LangGraph, n8n, Claude Code with error handling & schemas).
* **Indexing Accelerators (Mandatory per article):**
  * Link to 3–5 live `HTTP 200` pages + core hubs (`/workflows`, `/mcp-directory`, `/latest-ai-news`).
  * Add internal link(s) from existing indexed pillar pages / homepage where appropriate.
  * Syndicate flagship post to **Dev.to (DA 92)** with `canonical_url`.
  * Verify live `HTTP 200` + `index, follow` + presence in `https://dailyaiworld.com/sitemap.xml`, then run `php scripts/submit_sitemaps_to_gsc.php`.
* **Gate to Stage 2:** New articles index within 48–72h and GSC weekly impressions grow steadily.

### Stage 2: Controlled Ramp (Weeks 3–4 — Gate: >60% New-Post Index Rate)
* **Cadence:** **3–4 Articles per day** (1 Workflow + 1 MCP Server + 1–2 Deep Blogs/News).
* **Quality Bar:** Same `1,200 – 1,500+` words, runnable code, primary sources, Dev.to syndication on top piece.

### Stage 3: Authority Scale Mode (Month 2+ — Gate: >75% Domain Index Rate)
* **Cadence:** **6–8+ Articles per day** across Workflows, MCP Servers, Coding/LLMs, and AI News.
* **Monthly Hygiene:** Run `php scripts/prune_keep_audit.php` (dry-run) monthly to ensure zero thin/deadweight bloat returns.

---

## ▶️ How to Run This Plan with the Skill
When executing `.agent/skills/dailyaiworld/SKILL.md`:
1. Check `php scripts/google_search_console_report.php` & `php scripts/audit_daily_cadence.php`.
2. Respect the active stage cap (**Stage 1 = 1–2 flagship articles**).
3. Run the 3-angle `search_web` primary research → live DB collision check → write → `audit_dispatch_payload.php` → `publish_single_article.php` (Hostinger live DB) → `audit_live_url.php` → `submit_sitemaps_to_gsc.php` → `syndicate_to_devto.php` → log to `memory.md`.
