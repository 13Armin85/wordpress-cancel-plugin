<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
wp_clear_scheduled_hook('wcsoc_scan');
foreach (['wcsoc_config', 'wcsoc_last', 'wcsoc_offset'] as $name) {
    delete_option($name);
}
