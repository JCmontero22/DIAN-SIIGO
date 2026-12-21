<?php
require __DIR__ . '/inc/app.php';
$_SESSION = [];
session_destroy();
header('Location: ' . url('login.php'));
