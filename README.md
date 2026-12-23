# WC Smart Cancel
PHP 8.1+, WordPress 6.5+, WooCommerce. Single-site installation. No Composer required.
Upload ZIP, activate, open WooCommerce > لغو خودکار سفارش. Save settings before preview.
Default off, 60 min since creation, 5 min interval. First scheduled check after one minute.
Only unpaid pending shop orders without a transaction ID qualify, including admin-created and existing orders.
The wcsoc_allow_cancel filter receives true and the order. Return false to exempt an order.
Each run scans up to 50. Repeat manual runs for a backlog. Preview does not freeze the candidate list.
MySQL/MariaDB GET_LOCK prevents overlapping plugin runs. Cancellation requires InnoDB order and payment data tables. Each cancellation rechecks these records under row locks and saves the status through WooCommerce in the same transaction.
Core stock hold cancellation remains independent. WP-Cron depends on traffic or an external scheduler.
Logs use wc-smart-cancel in WooCommerce status. Uninstall removes settings and summary, retaining WC logs and notes.

## Staging checks
1. Keep scheduling off. Create pending test orders aged 61 and 5 minutes, plus processing and on-hold controls.
2. Preview at 60 minutes. Only the older pending order should appear. Verify no status changes.
3. Pay the older order, rerun manually. Verify it remains paid. Repeat with an expired unpaid order and inspect cancellation note.
4. Verify pending with a transaction ID, including the string `0`, is skipped. Complete a payment through a second connection during eligibility checking and verify it remains paid. Repeat with HPOS on and off in isolated stores.
5. Enable scheduling, run wp cron event run wcsoc_scan and inspect logs. Change interval and check wp cron event list for duplicates.
6. Disable and verify event removed. Check unauthorized and invalid nonce submissions are rejected.
