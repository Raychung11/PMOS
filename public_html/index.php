<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';
if (isLoggedIn()) { header('Location: ' . getDashboardUrl()); } 
else { header('Location: ' . APP_URL . '/login.php'); }
exit;
