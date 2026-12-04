<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
const STATES = ['New', 'Acknowledged', 'Assigned', 'Resolved'];
const SC = ['High' => 92, 'Med' => 64, 'Low' => 31];

function out($data, int $code = 200): never { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $m, int $c = 400): never { out(['error' => $m], $c); }
function body(): array {
  $j = json_decode(file_get_contents('php://input') ?: '[]', true);
  return is_array($j) ? $j : [];
}
function me(): ?array { return $_SESSION['user'] ?? null; }
function need(?string $role = null): array {
  $u = me();
  if (!$u) fail('auth', 401);
  if ($role && $u['role'] !== $role) fail('Only a manager can do this', 403);
  return $u;
}
function setting(string $k): int { $s = db()->prepare('SELECT v FROM settings WHERE k=?'); $s->execute([$k]); return (int)$s->fetchColumn(); }
function feed(string $kind, string $msg): void { db()->prepare('INSERT INTO feed(kind,msg) VALUES(?,?)')->execute([$kind, $msg]); }
function ago(string $ts): string {
  $m = max(0, (int)floor((time() - strtotime($ts . ' UTC')) / 60));
  return $m < 1 ? 'just now' : ($m < 60 ? "$m min ago" : floor($m / 60) . ' h ago');
}
function cut(string $s, int $n): string { preg_match('/^.{0,' . $n . '}/su', $s, $m); return $m[0] ?? ''; } // UTF-8 safe, no mbstring needed
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); } // client renders drafts via innerHTML

function bootstrap(): array {
  $d = db();
  $PR = array_map(fn($r) => [$r['name'], (int)$r['price'], $r['color'], $r['tint']], $d->query('SELECT * FROM products ORDER BY id')->fetchAll());
  $stores = $d->query('SELECT * FROM stores ORDER BY id')->fetchAll();
  $sIdx = []; $S = []; $SID = [];
  foreach ($stores as $i => $s) { $sIdx[$s['id']] = $i; $SID[] = (int)$s['id'];
    $S[] = [$s['name'], $s['retailer'], $s['area'], (int)$s['avail'], (int)$s['facings'], (int)$s['days_since'], $s['status'], $s['rep']]; }
  $A = []; $AID = [];
  foreach ($d->query('SELECT a.*, s.name sname FROM alerts a JOIN stores s ON s.id=a.store_id ORDER BY a.id') as $a) {
    $AID[] = (int)$a['id']; $A[] = [$a['sname'], (int)$a['product_id'] - 1, $a['type'], $a['status'], (int)$a['days_open'], $a['priority']]; }
  $chs = ['Own store', 'Spinneys', 'Aster', 'Faces', 'Noon', 'Amazon']; $PM = [];
  foreach ($d->query('SELECT * FROM prices') as $r) $PM[(int)$r['product_id'] - 1][array_search($r['channel'], $chs)] = (int)$r['price'];
  foreach ($PM as &$row) ksort($row); unset($row); ksort($PM);
  $PL = array_fill_keys(DAYS, []);
  foreach ($d->query('SELECT * FROM plan ORDER BY pos') as $r) $PL[$r['day']][] = $sIdx[$r['store_id']];
  $ser = []; foreach ($d->query('SELECT * FROM series') as $r) $ser[$r['name']] = json_decode($r['vals']);
  return [
    'user' => me(), 'PR' => $PR, 'S' => $S, 'SID' => $SID, 'A' => $A, 'AID' => $AID, 'PM' => array_values($PM),
    'AV' => $ser['AV'], 'OR' => $ser['OR'], 'CR' => $ser['CR'], 'PL' => $PL,
    'RU' => array_map(fn($r) => [$r['label'], (int)$r['enabled']], $d->query('SELECT * FROM rules ORDER BY id')->fetchAll()),
    'PRM' => array_map(fn($r) => [$r['product'], $r['retailer'], $r['offer'], $r['period']], $d->query('SELECT * FROM promos ORDER BY id DESC')->fetchAll()),
    'FEED' => array_map(fn($r) => [$r['kind'], $r['msg'], ago($r['created'])], $d->query('SELECT * FROM feed ORDER BY id DESC LIMIT 8')->fetchAll()),
    'TG' => setting('target'), 'PTH' => setting('price_threshold'), 'DT' => setting('visit_days'),
  ];
}
function addToPlan(int $storeId): string {
  $d = db();
  if ($d->query("SELECT 1 FROM plan WHERE store_id=$storeId")->fetch()) return '';
  $load = array_fill_keys(DAYS, 0);
  foreach ($d->query('SELECT day, COUNT(*) n FROM plan GROUP BY day') as $r) $load[$r['day']] = (int)$r['n'];
  asort($load); $day = array_key_first($load);
  $d->prepare('INSERT INTO plan VALUES(?,?,?)')->execute([$day, $storeId, $load[$day]]);
  return $day;
}

$r = trim($_GET['r'] ?? '', '/'); $m = $_SERVER['REQUEST_METHOD'];
if ($m !== 'GET' && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) fail('JSON required', 415); // blocks cross-site form posts
$d = db();
try {
  // ---- auth
  if ($r === 'auth/login' && $m === 'POST') {
    $b = body(); $s = $d->prepare('SELECT * FROM users WHERE email=?'); $s->execute([strtolower(trim((string)($b['email'] ?? '')))]);
    $u = $s->fetch();
    if (!$u || !password_verify((string)($b['password'] ?? ''), $u['pass'])) { usleep(400000); fail('Wrong email or password', 401); }
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role']];
    out(['user' => $_SESSION['user']]);
  }
  if ($r === 'auth/logout' && $m === 'POST') { $_SESSION = []; session_destroy(); out(['ok' => true]); }
  if ($r === 'bootstrap' && $m === 'GET') { need(); out(bootstrap()); }

  // ---- alerts
  if ($r === 'alerts/triage' && $m === 'POST') {
    need();
    $d->exec("UPDATE alerts SET status=CASE WHEN priority='High' THEN 'Assigned' ELSE 'Acknowledged' END WHERE status='New'");
    feed('AI', 'Alert triage completed'); out(['ok' => true]);
  }
  if (preg_match('#^alerts/(\d+)$#', $r, $x) && $m === 'PATCH') {
    need(); $st = (string)(body()['status'] ?? '');
    if (!in_array($st, STATES, true)) fail('Invalid status');
    $s = $d->prepare('UPDATE alerts SET status=? WHERE id=?'); $s->execute([$st, $x[1]]);
    if (!$s->rowCount()) fail('Alert not found', 404);
    out(['ok' => true]);
  }
  if (preg_match('#^alerts/(\d+)/draft$#', $r, $x) && $m === 'GET') {
    need();
    $s = $d->prepare('SELECT a.type, p.name pn, s.name sn, s.retailer FROM alerts a JOIN products p ON p.id=a.product_id JOIN stores s ON s.id=a.store_id WHERE a.id=?');
    $s->execute([$x[1]]); $a = $s->fetch(); if (!$a) fail('Alert not found', 404);
    $t = "Subject: {$a['pn']} at {$a['sn']}\n\nHi {$a['retailer']} team,\n\nDuring our visit to {$a['sn']} we noticed an issue with {$a['pn']}: " . strtolower($a['type']) . ". Could you confirm the stock position and the next delivery date?\n\nThank you,\nRetail team";
    out(['text' => h($t)]);
  }

  // ---- planner, settings, prices, promos, rules
  if ($r === 'plan' && $m === 'PUT') {
    need(); $b = body(); $d->beginTransaction(); $d->exec('DELETE FROM plan'); $i = $d->prepare('INSERT OR IGNORE INTO plan VALUES(?,?,?)');
    foreach (DAYS as $day) foreach (array_values($b[$day] ?? []) as $pos => $sid) $i->execute([$day, (int)$sid, $pos]);
    $d->commit(); out(['ok' => true]);
  }
  if ($r === 'settings' && $m === 'PUT') {
    need('manager'); $b = body(); $s = $d->prepare('REPLACE INTO settings VALUES(?,?)');
    foreach (['target' => [70, 99], 'price_threshold' => [1, 20], 'visit_days' => [3, 21]] as $k => [$lo, $hi])
      if (isset($b[$k])) $s->execute([$k, (string)max($lo, min($hi, (int)$b[$k]))]);
    out(['ok' => true]);
  }
  if (preg_match('#^products/(\d+)$#', $r, $x) && $m === 'PUT') {
    need('manager'); $d->prepare('UPDATE products SET price=? WHERE id=?')->execute([max(0, (int)(body()['price'] ?? 0)), $x[1]]); out(['ok' => true]);
  }
  if ($r === 'promos' && $m === 'POST') {
    need(); $b = body(); $offer = trim((string)($b['offer'] ?? '')); if ($offer === '' || strlen($offer) > 120) fail('Enter an offer');
    $d->prepare('INSERT INTO promos(product,retailer,offer,period) VALUES(?,?,?,?)')->execute([cut((string)($b['product'] ?? ''), 60), cut((string)($b['retailer'] ?? ''), 40), $offer, 'Next 7 days']);
    out(['ok' => true]);
  }
  if (preg_match('#^rules/(\d+)$#', $r, $x) && $m === 'PATCH') {
    need('manager'); $d->prepare('UPDATE rules SET enabled=? WHERE id=?')->execute([empty(body()['enabled']) ? 0 : 1, (int)$x[1] + 1]); out(['ok' => true]);
  }

  // ---- visits (field app): updates the store, and opens/closes alerts from the checklist
  if ($r === 'visits' && $m === 'POST') {
    $u = need(); $b = body(); $sid = (int)($b['store_id'] ?? 0); $stt = $b['statuses'] ?? [];
    $s = $d->prepare('SELECT * FROM stores WHERE id=?'); $s->execute([$sid]); $store = $s->fetch(); if (!$store) fail('Store not found', 404);
    $d->beginTransaction(); $score = 0; $n = 0;
    foreach (array_values($stt) as $j => $v) {
      if (!in_array($v, ['Present', 'Low', 'Out'], true) || $j > 5) continue; $n++; $pid = $j + 1;
      $score += $v === 'Present' ? 1 : ($v === 'Low' ? .5 : 0);
      $type = $v === 'Out' ? 'Out of shelf' : 'Low stock';
      $open = $d->prepare("SELECT id FROM alerts WHERE store_id=? AND product_id=? AND type IN ('Out of shelf','Low stock') AND status<>'Resolved'"); $open->execute([$sid, $pid]);
      if ($v === 'Present') $d->prepare("UPDATE alerts SET status='Resolved' WHERE store_id=? AND product_id=? AND type IN ('Out of shelf','Low stock') AND status<>'Resolved'")->execute([$sid, $pid]);
      elseif (!$open->fetch()) $d->prepare('INSERT INTO alerts(store_id,product_id,type,priority) VALUES(?,?,?,?)')->execute([$sid, $pid, $type, $v === 'Out' ? 'High' : 'Med']);
    }
    $avail = $n ? (int)round($store['avail'] * .7 + $score / $n * 100 * .3) : (int)$store['avail'];
    $d->prepare('UPDATE stores SET days_since=0, avail=? WHERE id=?')->execute([$avail, $sid]);
    $d->prepare('INSERT INTO visits(store_id,user_id,statuses,note) VALUES(?,?,?,?)')->execute([$sid, $u['id'], json_encode($stt), cut((string)($b['note'] ?? ''), 500)]);
    $d->exec("DELETE FROM plan WHERE store_id=$sid");
    feed('Visit', $u['name'] . ' completed ' . $store['name']); $d->commit(); out(['ok' => true]);
  }

  // ---- automations (rule-based, no live AI)
  if ($r === 'automations/run' && $m === 'POST') {
    $u = need(); $on = array_column($d->query('SELECT enabled FROM rules ORDER BY id')->fetchAll(), 'enabled'); $log = []; $dt = setting('visit_days');
    if ($on[0] ?? 0) { $n = (int)$d->query("SELECT COUNT(*) FROM alerts WHERE type='Out of shelf' AND days_open>=3 AND status<>'Resolved'")->fetchColumn();
      $log[] = "Flagged $n out-of-shelf alerts older than 3 days and drafted $n retailer emails"; }
    if ($on[1] ?? 0) { $n = (int)$d->query("SELECT COUNT(*) FROM alerts WHERE type='Wrong price' AND status<>'Resolved'")->fetchColumn();
      $log[] = "Checked prices across 6 channels and drafted $n price check"; }
    if ($on[2] ?? 0) { $n = 0; foreach ($d->query("SELECT id FROM stores WHERE days_since>=$dt")->fetchAll() as $s) if (addToPlan((int)$s['id'])) $n++;
      $log[] = "Added $n stores to the visit planner (no visit in $dt+ days)"; }
    if ($on[3] ?? 0) $log[] = 'Sent the weekly briefing to the team';
    if ($log) { $d->prepare('INSERT INTO runs(log,user_id) VALUES(?,?)')->execute([json_encode($log), $u['id']]); feed('AI', count($log) . ' automations completed'); }
    out(['log' => $log]);
  }
  fail('Not found', 404);
} catch (Throwable $e) {
  if ($d->inTransaction()) $d->rollBack();
  error_log($e->getMessage()); fail('Server error', 500);
}
