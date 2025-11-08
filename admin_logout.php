<?php
require_once 'db_config.php';
session_start();
session_unset();
session_destroy();
redirect_safe('admin_login.php');
exit;
?>