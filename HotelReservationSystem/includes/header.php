<?php
/* Legacy admin page wrapper: content is rendered in header-sidebar.php. */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('ADMIN_LAYOUT_BUFFER')) {
    define('ADMIN_LAYOUT_BUFFER', true);
    ob_start();
}
