<?php

$env = require __DIR__ . '/env.php';

define('ADMIN_EMAIL', $env['ADMIN_EMAIL']);
define('ADMIN_NAME', $env['ADMIN_NAME']);
define('ADMIN_PASSWORD_HASH', $env['ADMIN_PASSWORD_HASH']);
?>