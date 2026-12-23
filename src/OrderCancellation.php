<?php
namespace Armin\SmartCancel;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;

defined('ABSPATH') || exit;

final class OrderCancellation
{
    private readonly bool $hpos;
    private readonly string $orders;
    private readonly string $paymentData;

    public function __construct(private readonly \wpdb $db)
    {
        $this->hpos = class_exists(OrderUtil::class) && OrderUtil::custom_orders_table_usage_is_enabled();
        $this->orders = $this->hpos ? OrdersTableDataStore::get_orders_table_name() : $db->posts;
        $this->paymentData = $this->hpos ? OrdersTableDataStore::get_operational_data_table_name() : $db->postmeta;

        $transactional = $db->get_var($db->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB' AND TABLE_NAME IN (%s, %s)",
            $this->orders,
            $this->paymentData
        ));
        if ((int) $transactional !== 2) {
            throw new \RuntimeException('The order and payment tables must use InnoDB');
        }
    }

    public function cancel(int $id, int $cutoff, string $note): bool
    {
        // Repeatable read also locks the range where a missing legacy payment meta row would be inserted.
        if ($this->db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false
            || $this->db->query('START TRANSACTION') === false) {
            throw new \RuntimeException('Could not start the order transaction');
        }

        $committed = false;
        try {
            $date = gmdate('Y-m-d H:i:s', $cutoff);
            if (!($this->hpos ? $this->lockHposOrder($id, $date) : $this->lockLegacyOrder($id, $date))) {
                return false;
            }

            if (!$this->hpos) {
                wp_cache_delete($id, 'posts');
                wp_cache_delete($id, 'post_meta');
            }
            $order = new \WC_Order($id);
            $created = $order->get_date_created('edit');
            if (!$order->has_status('pending') || $order->get_date_paid('edit')
                || (string) $order->get_transaction_id('edit') !== ''
                || !$created || $created->getTimestamp() > $cutoff) {
                return false;
            }
            if (!$order->update_status('cancelled', $note) || $this->db->last_error !== '') {
                throw new \RuntimeException('Status update failed');
            }
            // Some WooCommerce versions report success even if a database write failed.
            $statusColumn = $this->hpos ? 'status' : 'post_status';
            $status = $this->db->get_var($this->db->prepare(
                'SELECT %i FROM %i WHERE id = %d FOR UPDATE',
                $statusColumn,
                $this->orders,
                $id
            ));
            if ($status !== 'wc-cancelled' || $this->db->query('COMMIT') === false) {
                throw new \RuntimeException('Could not commit the cancellation');
            }
            $committed = true;
            return true;
        } finally {
            if (!$committed) {
                $this->db->query('ROLLBACK');
            }
        }
    }

    private function lockHposOrder(int $id, string $cutoff): bool
    {
        $order = $this->db->get_row($this->db->prepare(
            'SELECT type, status, date_created_gmt, transaction_id FROM %i WHERE id = %d FOR UPDATE',
            $this->orders,
            $id
        ));
        if ($this->db->last_error !== '') {
            throw new \RuntimeException('Could not lock the order');
        }
        if (!$order || $order->type !== 'shop_order' || $order->status !== 'wc-pending'
            || !$order->date_created_gmt || $order->date_created_gmt > $cutoff
            || (string) $order->transaction_id !== '') {
            return false;
        }

        $payment = $this->db->get_row($this->db->prepare(
            'SELECT date_paid_gmt FROM %i WHERE order_id = %d FOR UPDATE',
            $this->paymentData,
            $id
        ));
        if ($this->db->last_error !== '' || !$payment) {
            throw new \RuntimeException('Could not lock the order payment data');
        }
        return $payment->date_paid_gmt === null || $payment->date_paid_gmt === '0000-00-00 00:00:00';
    }

    private function lockLegacyOrder(int $id, string $cutoff): bool
    {
        $order = $this->db->get_row($this->db->prepare(
            'SELECT post_type, post_status, post_date_gmt FROM %i WHERE ID = %d FOR UPDATE',
            $this->orders,
            $id
        ));
        if ($this->db->last_error !== '') {
            throw new \RuntimeException('Could not lock the order');
        }
        if (!$order || $order->post_type !== 'shop_order' || $order->post_status !== 'wc-pending'
            || $order->post_date_gmt > $cutoff) {
            return false;
        }

        $paymentValues = $this->db->get_results($this->db->prepare(
            "SELECT meta_key, meta_value FROM %i FORCE INDEX (post_id) WHERE post_id = %d
             AND meta_key IN ('_transaction_id', '_date_paid', '_paid_date') FOR UPDATE",
            $this->paymentData,
            $id
        ));
        if ($this->db->last_error !== '') {
            throw new \RuntimeException('Could not lock the order payment data');
        }
        foreach ($paymentValues as $payment) {
            $value = (string) $payment->meta_value;
            if ($payment->meta_key === '_transaction_id' ? $value !== ''
                : !in_array($value, ['', '0', '0000-00-00 00:00:00'], true)) {
                return false;
            }
        }
        return true;
    }
}
