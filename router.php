<?php
// Router for `php -S`: keeps the database and PHP internals from being served as files.
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(data|\.)#', $p) || $p === '/api/db.php' || $p === '/router.php') { http_response_code(404); exit; }
return false;
