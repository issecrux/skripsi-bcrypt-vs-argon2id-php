<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Config;

session_name(Config::sessionName());
session_start();
session_unset();
session_destroy();

header('Location: index.php');
exit;
