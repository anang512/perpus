<?php
require_once __DIR__ . '/../lib/koneksi.php';
session_unset();
session_destroy();
header("Location: index.php");
exit;
