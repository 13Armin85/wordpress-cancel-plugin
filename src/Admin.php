<?php
namespace Armin\SmartCancel;

defined('ABSPATH') || exit;

final class Admin extends Trigger
{
    private const CAP = 'manage_woocommerce';
    private const PAGE = 'wc-smart-cancel';

    public function register(): void
    {
        add_action('admin_menu', function () {
            $page = add_submenu_page('woocommerce', 'لغو خودکار سفارش', 'لغو خودکار سفارش',
                self::CAP, self::PAGE, [$this, 'render']);
            if ($page) {
                add_action('admin_enqueue_scripts', static function ($hook) use ($page) {
                    if ($hook === $page) {
                        $asset = 'assets/admin.css';
                        wp_enqueue_style(self::PAGE, plugins_url($asset, dirname(__DIR__) . '/wc-smart-cancel.php'),
                            [], (string) filemtime(dirname(__DIR__) . '/' . $asset));
                    }
                });
            }
        }, 60);
        add_action('admin_post_wcsoc_control', [$this, 'submit']);
    }

    public function submit(): void
    {
        if (!current_user_can(self::CAP) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('دسترسی غیرمجاز', '', ['response' => 403]);
        }
        check_admin_referer('wcsoc_control');
        $mode = $_POST['mode'] ?? '';
        if ($mode === 'save') {
            $minutes = filter_var($_POST['minutes'] ?? null, FILTER_VALIDATE_INT);
            $interval = filter_var($_POST['interval'] ?? null, FILTER_VALIDATE_INT);
            if ($minutes < 1 || $minutes > 43200 || !in_array($interval, Schedule::INTERVALS, true)) {
                wp_die('زمان نامعتبر است.');
            }
            $enabled = isset($_POST['enabled']);
            update_option(Schedule::OPTION, compact('enabled', 'minutes', 'interval'));
            delete_option('wcsoc_offset');
            Schedule::sync();
            $report = ['state' => 'saved'];
        } elseif ($mode === 'preview' || ($mode === 'manual' && ($_POST['confirm'] ?? '') === 'on')) {
            $report = $this->runner->run($mode, $mode === 'preview');
        } else {
            wp_die('برای لغو واقعی، تأیید را انتخاب کنید.');
        }
        set_transient('wcsoc_flash_' . get_current_user_id(), $report, 120);
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE));
        exit;
    }

    public function render(): void
    {
        if (!current_user_can(self::CAP)) {
            wp_die('دسترسی غیرمجاز');
        }
        $config = Schedule::config();
        $next = wp_next_scheduled(Schedule::HOOK);
        $key = 'wcsoc_flash_' . get_current_user_id();
        $flash = get_transient($key) ?: [];
        delete_transient($key);
        $last = get_option('wcsoc_last', []) ?: [];
        require dirname(__DIR__) . '/views/admin.php';
    }
}
