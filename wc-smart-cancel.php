<?php
/**
 * Plugin Name: WC Smart Cancel
 * Description: لغو سفارش‌های پرداخت‌نشده با زمان‌بندی و گزارش عملکرد
 * Version: 1.1.0
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 */
namespace Armin\SmartCancel;

defined('ABSPATH') || exit;

foreach (['Schedule', 'OrderCancellation', 'Runner', 'Trigger', 'Admin'] as $class) {
    require_once __DIR__ . "/src/$class.php";
}

add_filter('cron_schedules', [Schedule::class, 'intervals']);
register_activation_hook(__FILE__, [Schedule::class, 'sync']);
register_deactivation_hook(__FILE__, [Schedule::class, 'clear']);

add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        return;
    }
    $runner = new Runner();
    (new ScheduledTrigger($runner))->register();
    if (is_admin()) {
        (new Admin($runner))->register();
        add_action('admin_init', [Schedule::class, 'sync']);
    }
}, 20);
