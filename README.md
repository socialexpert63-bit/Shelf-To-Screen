[README.md](https://github.com/user-attachments/files/35869023/README.md)
# Nutrili Shelf-to-Screen: working prototype (PHP + SQLite)

## Put it online from GitHub (no local setup)
1. Create a GitHub repo and upload everything in this folder (keep the folder structure).
2. Go to render.com, New > Web Service, pick the repo. It detects the Dockerfile; choose the Free plan and Deploy.
3. Open the URL Render gives you and sign in with the demo login below.

Notes: GitHub Pages alone cannot run PHP; it would show only the front end in sample-data mode.
On Render's free plan the SQLite file resets whenever the service restarts or redeploys. Fine for a demo; use a persistent disk or a hosted database for real data.

## Run it locally (optional)
Needs PHP 8.1+ with `pdo_sqlite` (no MySQL, no Composer).

    cd shelf-to-screen-php
    php -S localhost:8000 router.php

Open http://localhost:8000 and sign in:

| Role | Email | Password |
|---|---|---|
| Retail manager (full access) | manager@nutrili.demo | demo1234 |
| Field rep (no settings/rules/prices) | repa@nutrili.demo | demo1234 |

The database (`data/shelf.sqlite`) is created and seeded on first request. Delete it to reset.
On Apache/Nginx, point the web root at this folder; `.htaccess` files block `data/` and `api/db.php`
(on Nginx deny those two paths yourself).

## What is real now
Alerts (board, drag and drop, triage), visit planner, field-app visit submission (opens/closes
alerts, resets days since visit, updates availability), promos, automation rules and runs,
settings, product prices, activity feed, login/logout with roles.

## What is still simulated
The "AI" is rule-based: briefing text, retailer drafts, triage and automations are plain logic,
not a model. The shelf-photo scan is a canned result. Channel prices and weekly charts are seed data.
Connect-data buttons and CSV import are placeholders.

## API (`api/index.php?r=...`, JSON, session cookie)
auth/login, auth/logout, bootstrap, alerts/{id} (PATCH), alerts/triage, alerts/{id}/draft,
plan (PUT), settings (PUT, manager), products/{id} (PUT, manager), promos, rules/{i} (PATCH, manager),
visits, automations/run. Writes require `Content-Type: application/json` (blocks cross-site form posts).

If the API is unreachable (e.g. opening index.html from disk) the page falls back to the built-in
sample data and says changes are not saved.

## Before going beyond a demo
Change the seeded passwords, serve over HTTPS, add login rate limiting, and move to MySQL/Postgres if you need multiple writers.
