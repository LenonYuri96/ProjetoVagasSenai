<?php
require_once dirname(__DIR__, 2) . '/core/session.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
session_unset();
session_destroy();
header('Location: ../../../index.php');
exit;