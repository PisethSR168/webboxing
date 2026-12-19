<?php
if (defined('ADMIN_LAYOUT_BUFFER') && ob_get_level() > 0) {
    $pageContent = ob_get_clean();
    require __DIR__ . '/header-sidebar.php';
}
?>
