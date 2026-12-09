<?php
require __DIR__ . '/config.php';
auth_logout();
header('Location: index.php');
exit;
