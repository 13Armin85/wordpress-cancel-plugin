<?php
namespace Armin\SmartCancel;

defined('ABSPATH') || exit;

final class Runner
{
    private const LIMIT = 50;
    private const OFFSET = 'wcsoc_offset';

    public function run(string $source, bool $preview = false): array
    {
        global $wpdb;
        $logger = wc_get_logger();
        $context = ['source' => 'wc-smart-cancel', 'trigger' => $source, 'user' => get_current_user_id()];
        $lock = 'wcsoc_' . md5(DB_NAME . $wpdb->prefix);
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock));
        if ((string) $acquired !== '1') {
            $logger->warning('Run skipped: lock unavailable', $context);
            return ['state' => $acquired === null ? 'error' : 'busy'];
        }

        $report = ['state' => 'ok', 'time' => time(), 'trigger' => $source,
            'checked' => 0, 'cancelled' => 0, 'skipped' => 0, 'failed' => 0, 'eligible' => []];
        try {
            $minutes = (int) Schedule::config()['minutes'];
            if ($minutes < 1 || $minutes > 43200) {
                throw new \RuntimeException('Invalid payment timeout');
            }
            $cutoff = time() - $minutes * MINUTE_IN_SECONDS;
            $offset = absint(get_option(self::OFFSET, 0));
            $ids = $this->candidates($cutoff, $offset);
            if (!$ids && $offset) {
                $offset = 0;
                $ids = $this->candidates($cutoff, 0);
            }
            $cancellation = null;
            foreach ($ids as $id) {
                $report['checked']++;
                try {
                    $order = wc_get_order($id);
                    if (!$this->eligible($order, $cutoff)) {
                        $report['skipped']++;
                        continue;
                    }
                    if ($preview) {
                        $report['eligible'][] = (int) $id;
                        continue;
                    }
                    $note = sprintf('مهلت پرداخت %d دقیقه‌ای پایان یافت. اجرای %s', $minutes, $source);
                    $cancellation ??= new OrderCancellation($wpdb);
                    if (!$cancellation->cancel((int) $id, $cutoff, $note)) {
                        $report['skipped']++;
                        continue;
                    }
                    $report['cancelled']++;
                    $logger->info("Cancelled order #$id", $context);
                } catch (\Throwable $e) {
                    $report['failed']++;
                    $logger->error("Order #$id: " . $e->getMessage(), $context);
                }
            }
            // Cancelled rows leave the result set. Advance past retained rows only.
            if (!$preview) {
                $next = count($ids) === self::LIMIT ? $offset + count($ids) - $report['cancelled'] : 0;
                update_option(self::OFFSET, $next, false);
            }
        } catch (\Throwable $e) {
            $report['state'] = 'error';
            $logger->error('Scan failed: ' . get_class($e), $context);
        } finally {
            try {
                if (!$preview) {
                    unset($report['eligible']);
                    update_option('wcsoc_last', $report, false);
                }
            } finally {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
        $logger->info('Scan: ' . wp_json_encode($report), $context);
        return $report;
    }

    private function candidates(int $cutoff, int $offset): array
    {
        return wc_get_orders([
            'type' => 'shop_order', 'status' => ['wc-pending'],
            'date_created' => '<=' . $cutoff, 'return' => 'ids',
            'orderby' => 'ID', 'order' => 'ASC',
            'limit' => self::LIMIT, 'offset' => $offset,
        ]);
    }

    private function eligible($order, int $cutoff): bool
    {
        return $order instanceof \WC_Order
            && $order->get_type() === 'shop_order'
            && $order->has_status('pending')
            && !$order->is_paid() && !$order->get_date_paid('edit')
            && (string) $order->get_transaction_id('edit') === ''
            && $order->get_date_created()
            && $order->get_date_created()->getTimestamp() <= $cutoff
            && apply_filters('wcsoc_allow_cancel', true, $order);
    }
}
