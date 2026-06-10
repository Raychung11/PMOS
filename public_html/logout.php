<?php
// logout.php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session.php';
session_unset();
session_destroy();
header('Location: ' . APP_URL . '/login.php');
exit;
