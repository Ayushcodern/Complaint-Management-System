<?php
// logout.php — works for both citizens and admins.
session_start();
$_SESSION = [];
session_destroy();
header('Location: index.php');
exit;
