<?php
namespace Armin\SmartCancel;

defined('ABSPATH') || exit;

final class Schedule
{
    public const HOOK = 'wcsoc_scan';
    public const OPTION = 'wcsoc_config';
    public const INTERVALS = [1, 5, 10, 15, 30, 60];

    public static function config(): array
    {
        return (array) get_option(self::OPTION, []) + [
            'enabled' => false, 'minutes' => 60, 'interval' => 5,
        ];
    }

    public static function intervals(array $items): array
    {
        foreach (self::INTERVALS as $n) {
            $items["wcsoc_$n"] = ['interval' => $n * MINUTE_IN_SECONDS, 'display' => "Smart Cancel — $n min"];
        }
        return $items;
    }

    public static function clear(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    public static function sync(): void
    {
        $config = self::config();
        $event = wp_get_scheduled_event(self::HOOK);
        $key = 'wcsoc_' . $config['interval'];
        if ($event && (!$config['enabled'] || $event->schedule !== $key)) {
            self::clear();
        }
        if ($config['enabled'] && !wp_next_scheduled(self::HOOK)) {
            $result = wp_schedule_event(time() + 60, $key, self::HOOK, [], true);
            if (is_wp_error($result) && function_exists('wc_get_logger')) {
                wc_get_logger()->error($result->get_error_message(), ['source' => 'wc-smart-cancel']);
            }
        }
    }
}
