<?php
// SQLite connection + first-run schema and sample data (Nutrili Shelf-to-Screen prototype).
function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  $dir = __DIR__ . '/../data';
  if (!is_dir($dir)) mkdir($dir, 0775, true);
  $file = $dir . '/shelf.sqlite';
  $new = !file_exists($file);
  $pdo = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $pdo->exec('PRAGMA foreign_keys=ON');
  if ($new) seed($pdo);
  return $pdo;
}
function seed(PDO $p): void {
  $p->exec(<<<'SQL'
CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT, email TEXT UNIQUE, pass TEXT, role TEXT);
CREATE TABLE products(id INTEGER PRIMARY KEY, name TEXT, price INTEGER, color TEXT, tint TEXT);
CREATE TABLE stores(id INTEGER PRIMARY KEY, name TEXT, retailer TEXT, area TEXT, avail INTEGER, facings INTEGER, days_since INTEGER, status TEXT, rep TEXT);
CREATE TABLE alerts(id INTEGER PRIMARY KEY, store_id INTEGER REFERENCES stores(id), product_id INTEGER REFERENCES products(id), type TEXT, status TEXT DEFAULT 'New', days_open INTEGER DEFAULT 0, priority TEXT);
CREATE TABLE prices(product_id INTEGER, channel TEXT, price INTEGER, PRIMARY KEY(product_id,channel));
CREATE TABLE plan(day TEXT, store_id INTEGER, pos INTEGER, PRIMARY KEY(day,store_id));
CREATE TABLE promos(id INTEGER PRIMARY KEY, product TEXT, retailer TEXT, offer TEXT, period TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE rules(id INTEGER PRIMARY KEY, label TEXT, enabled INTEGER);
CREATE TABLE settings(k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE feed(id INTEGER PRIMARY KEY, kind TEXT, msg TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE visits(id INTEGER PRIMARY KEY, store_id INTEGER, user_id INTEGER, statuses TEXT, note TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE series(name TEXT PRIMARY KEY, vals TEXT);
CREATE TABLE runs(id INTEGER PRIMARY KEY, log TEXT, user_id INTEGER, created TEXT DEFAULT CURRENT_TIMESTAMP);
SQL);
  $p->beginTransaction();
  $u = $p->prepare('INSERT INTO users(name,email,pass,role) VALUES(?,?,?,?)');
  foreach ([['Retail manager','manager@nutrili.demo','manager'],['Rep A','repa@nutrili.demo','rep']] as $r)
    $u->execute([$r[0], $r[1], password_hash('demo1234', PASSWORD_DEFAULT), $r[2]]);
  $ins = fn($sql, $rows) => array_map(fn($r) => $p->prepare($sql)->execute($r), $rows);
  $ins('INSERT INTO products(name,price,color,tint) VALUES(?,?,?,?)', [["Healthy V.",139,"#DC5A67","#F8E1E5"],["Deep Sleep",139,"#5B3FA8","#E6E1F6"],["Happy Tummy",139,"#2F8F5E","#DDF1E6"],["Beauty Collagen Shots",295,"#DC5A67","#FCEFE8"],["Glow & Grow",139,"#D9603B","#FCEFE6"],["Flora Duo",278,"#2F8F5E","#DDEEF0"]]);
  $ins('INSERT INTO stores(name,retailer,area,avail,facings,days_since,status,rep) VALUES(?,?,?,?,?,?,?,?)', [["Spinneys Umm Suqeim","Spinneys","Dubai",94,6,2,"Good","Rep A"],["Spinneys Khalidiyah","Spinneys","Abu Dhabi",88,4,5,"Watch","Rep B"],["Spinneys Motor City","Spinneys","Dubai",71,2,9,"Action","Rep A"],["Aster Al Barsha","Aster","Dubai",91,5,3,"Good","Rep A"],["Aster Muwaileh","Aster","Sharjah",79,3,7,"Watch","Rep C"],["Aster Jumeirah","Aster","Dubai",66,2,12,"Action","Rep B"],["Faces Mall Branch","Faces","Dubai",96,6,1,"Good","Rep A"],["Faces Yas Branch","Faces","Abu Dhabi",84,4,6,"Watch","Rep B"],["Faces Sharjah","Faces","Sharjah",90,5,4,"Good","Rep C"],["Spinneys JLT","Spinneys","Dubai",92,5,2,"Good","Rep A"]]);
  // store_id, product_id, type, status, days_open, priority
  $ins('INSERT INTO alerts(store_id,product_id,type,status,days_open,priority) VALUES(?,?,?,?,?,?)', [[3,3,"Out of shelf","New",3,"High"],[6,4,"Wrong price","New",5,"Med"],[5,2,"Low stock","New",2,"Med"],[2,1,"Missing signage","New",4,"Low"],[8,6,"Low stock","Acknowledged",6,"Med"],[6,5,"Out of shelf","New",8,"High"]]);
  $ch = ["Own store","Spinneys","Aster","Faces","Noon","Amazon"];
  $pm = [[139,139,139,149,139,139],[139,129,139,139,145,139],[139,139,139,139,139,139],[295,299,295,310,295,295],[139,139,135,139,139,139],[278,278,278,289,278,278]];
  $pi = $p->prepare('INSERT INTO prices VALUES(?,?,?)');
  foreach ($pm as $j => $row) foreach ($row as $c => $v) $pi->execute([$j + 1, $ch[$c], $v]);
  $ins('INSERT INTO rules(label,enabled) VALUES(?,?)', [["Out of shelf for 3+ days: notify the rep and draft a retailer email",1],["Price differs by AED 5 or more: flag it and draft a price check",1],["No visit in 7+ days: add the store to the visit planner",1],["Every Monday: send the weekly briefing",0]]);
  $ins('INSERT INTO settings VALUES(?,?)', [["target","90"],["price_threshold","5"],["visit_days","7"]]);
  $ins('INSERT INTO series VALUES(?,?)', [["AV","[78,79,80,80,82,83,86,87,88,87,89,90]"],["OR","[100,102,101,104,103,107,114,118,121,119,124,128]"],["CR","[1,2,1,2,2,3,5,4,6,5,6,7]"]]);
  $ins("INSERT INTO plan(day,store_id,pos) VALUES(?,?,?)", [["Mon",1,0],["Mon",4,1],["Tue",7,0],["Wed",3,0]]);
  $ins("INSERT INTO promos(product,retailer,offer,period) VALUES(?,?,?,?)", [["Happy Tummy","Spinneys","Bundle with Flora Duo, 15% off","Next 7 days"]]);
  foreach ([["AI","Drafted a retailer email for Spinneys Motor City",8],["Visit","Rep A completed Aster Al Barsha",32],["Alert","Aster Jumeirah flagged for wrong price",60],["AI","Weekly briefing prepared",120],["Visit","Rep C started Faces Sharjah",180]] as $f)
    $p->exec("INSERT INTO feed(kind,msg,created) VALUES(" . $p->quote($f[0]) . "," . $p->quote($f[1]) . ",datetime('now','-{$f[2]} minutes'))");
  $p->commit();
}
