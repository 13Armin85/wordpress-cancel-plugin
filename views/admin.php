<?php
namespace Armin\SmartCancel;

use Automattic\WooCommerce\Utilities\OrderUtil;

defined('ABSPATH') || exit;

$states = [
    'saved' => 'تنظیمات ذخیره شد',
    'ok' => 'بررسی انجام شد',
    'busy' => 'اجرای دیگری در جریان است',
    'error' => 'بررسی کامل نشد',
];
$triggers = ['manual' => 'دستی', 'cron' => 'خودکار'];
$metrics = ['checked' => 'بررسی‌شده', 'cancelled' => 'لغوشده', 'skipped' => 'بدون تغییر', 'failed' => 'خطا'];
$enabled = (bool) $config['enabled'];
$action = admin_url('admin-post.php');
$nonce = wp_create_nonce('wcsoc_control');
$flashState = $flash['state'] ?? '';
$flashErrors = (int) ($flash['failed'] ?? 0);
$flashTone = $flashState === 'error' ? 'error' : ($flashState === 'busy' || $flashErrors ? 'warning' : 'success');
?>
<div class="wrap wcsoc" dir="rtl" lang="fa">
    <header class="wcsoc-header">
        <div class="wcsoc-heading">
            <h1>لغو سفارش‌های در انتظار پرداخت</h1>
            <p>مهلت پرداخت را تعیین کنید و سفارش‌های منقضی را در ووکامرس بررسی کنید.</p>
        </div>
        <div class="wcsoc-schedule-state" data-enabled="<?= $enabled ? 'true' : 'false' ?>">
            <strong><span class="wcsoc-state-dot" aria-hidden="true"></span><?= $enabled ? 'زمان‌بندی روشن' : 'زمان‌بندی خاموش' ?></strong>
            <div class="wcsoc-next">
                <span>اجرای بعدی</span>
                <?php if ($enabled && $next): ?>
                    <time datetime="<?= esc_attr(wp_date(DATE_ATOM, $next)) ?>" dir="ltr"><?= esc_html(wp_date('Y/m/d H:i', $next)) ?></time>
                <?php else: ?>
                    <span><?= $enabled ? 'زمان‌بندی ثبت نشده است' : 'پس از فعال‌سازی' ?></span>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <?php if ($flashState): ?>
        <section class="notice notice-<?= esc_attr($flashTone) ?> inline wcsoc-feedback"
            role="<?= $flashTone === 'error' ? 'alert' : 'status' ?>" aria-label="نتیجهٔ عملیات">
            <p class="wcsoc-feedback-title"><?= esc_html($states[$flashState] ?? $states['error']) ?></p>
            <?php if ($flashState === 'ok' && isset($flash['eligible'])): ?>
                <?php if ($flash['eligible']): ?>
                    <p class="wcsoc-preview-orders">
                        <span>سفارش‌های مشمول در این دسته</span>
                        <?php foreach ($flash['eligible'] as $id): ?>
                            <?php $url = is_callable([OrderUtil::class, 'get_order_admin_edit_url'])
                                ? OrderUtil::get_order_admin_edit_url((int) $id) : get_edit_post_link((int) $id); ?>
                            <a href="<?= esc_url($url) ?>" dir="ltr" aria-label="<?= esc_attr(sprintf('باز کردن سفارش %d', $id)) ?>">#<?= (int) $id ?></a>
                        <?php endforeach; ?>
                    </p>
                <?php else: ?>
                    <p>در این دسته سفارشی مشمول لغو نیست.</p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($flashErrors): ?>
                <p><?= esc_html(sprintf('%s سفارش با خطا روبه‌رو شد. جزئیات را در گزارش ووکامرس ببینید.', number_format_i18n($flashErrors))) ?></p>
            <?php elseif ($flashState === 'error'): ?>
                <p>جزئیات خطا را در گزارش ووکامرس ببینید.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="wcsoc-grid">
        <section class="wcsoc-panel" aria-labelledby="wcsoc-settings-heading">
            <h2 id="wcsoc-settings-heading">تنظیمات زمان‌بندی</h2>
            <p class="wcsoc-description">مهلت پرداخت از زمان ثبت سفارش محاسبه می‌شود.</p>
            <form method="post" action="<?= esc_url($action) ?>">
                <input type="hidden" name="action" value="wcsoc_control">
                <input type="hidden" name="_wpnonce" value="<?= esc_attr($nonce) ?>">
                <input type="hidden" name="mode" value="save">

                <label class="wcsoc-toggle">
                    <input type="checkbox" name="enabled" <?php checked($enabled); ?>>
                    <span>فعال‌سازی اجرای خودکار</span>
                </label>

                <div class="wcsoc-fields">
                    <label class="wcsoc-field">
                        <span>مهلت پرداخت</span>
                        <span class="wcsoc-input-unit">
                            <input type="number" name="minutes" min="1" max="43200" required
                                inputmode="numeric" value="<?= (int) $config['minutes'] ?>">
                            <span>دقیقه</span>
                        </span>
                    </label>
                    <label class="wcsoc-field">
                        <span>فاصلهٔ بررسی</span>
                        <select name="interval">
                            <?php foreach (Schedule::INTERVALS as $n): ?>
                                <option value="<?= $n ?>" <?php selected($config['interval'], $n); ?>>
                                    <?= esc_html(sprintf('%s دقیقه', number_format_i18n($n))) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <?php if (get_option('woocommerce_manage_stock') === 'yes' && (int) get_option('woocommerce_hold_stock_minutes') > 0): ?>
                    <p class="wcsoc-stock-note">تنظیم «نگه‌داشت موجودی» ووکامرس ممکن است سفارش‌های پرداخت‌نشده را زودتر لغو کند.</p>
                <?php endif; ?>

                <button class="button button-primary wcsoc-button" type="submit">ذخیره تنظیمات</button>
            </form>
        </section>

        <section class="wcsoc-panel" aria-labelledby="wcsoc-manual-heading">
            <h2 id="wcsoc-manual-heading">بررسی دستی</h2>
            <p class="wcsoc-description">با تنظیمات ذخیره‌شده، حداکثر ۵۰ سفارش را در هر نوبت بررسی کنید.</p>
            <form method="post" action="<?= esc_url($action) ?>">
                <input type="hidden" name="action" value="wcsoc_control">
                <input type="hidden" name="_wpnonce" value="<?= esc_attr($nonce) ?>">
                <button class="button wcsoc-button wcsoc-preview" type="submit" name="mode" value="preview">پیش‌نمایش بدون لغو</button>
            </form>

            <details class="wcsoc-manual">
                <summary>لغو سفارش‌های مشمول</summary>
                <p>افزونه در لحظهٔ اجرا دوباره بررسی می‌کند کدام سفارش‌ها مشمول لغو هستند.</p>
                <form method="post" action="<?= esc_url($action) ?>">
                    <input type="hidden" name="action" value="wcsoc_control">
                    <input type="hidden" name="_wpnonce" value="<?= esc_attr($nonce) ?>">
                    <label class="wcsoc-confirm">
                        <input type="checkbox" name="confirm" value="on" required>
                        <span>لغو واقعی سفارش‌ها را تأیید می‌کنم</span>
                    </label>
                    <button class="button wcsoc-button wcsoc-danger" type="submit" name="mode" value="manual">اجرای لغو</button>
                </form>
            </details>
        </section>
    </div>

    <section class="wcsoc-panel wcsoc-report" aria-labelledby="wcsoc-report-heading">
        <div class="wcsoc-report-heading">
            <div>
                <h2 id="wcsoc-report-heading">آخرین اجرای لغو</h2>
                <?php if (isset($last['time'])): ?>
                    <p class="wcsoc-description">
                        <time datetime="<?= esc_attr(wp_date(DATE_ATOM, (int) $last['time'])) ?>" dir="ltr"><?= esc_html(wp_date('Y/m/d H:i', (int) $last['time'])) ?></time>
                        <span><?= esc_html($triggers[$last['trigger'] ?? ''] ?? '') ?></span>
                        <?php if (($last['state'] ?? '') === 'error'): ?>
                            <strong class="wcsoc-report-error"><?= esc_html($states['error']) ?></strong>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
            <a href="<?= esc_url(admin_url('admin.php?page=wc-status&tab=logs&source=wc-smart-cancel')) ?>">گزارش‌های ووکامرس</a>
        </div>
        <?php if (isset($last['time'])): ?>
            <dl class="wcsoc-metrics">
                <?php foreach ($metrics as $key => $label): ?>
                    <div class="wcsoc-metric wcsoc-metric-<?= esc_attr($key) ?>">
                        <dt><?= esc_html($label) ?></dt>
                        <dd><?= esc_html(number_format_i18n((int) ($last[$key] ?? 0))) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php else: ?>
            <p class="wcsoc-empty">نتیجهٔ اولین اجرای دستی یا خودکار اینجا نمایش داده می‌شود.</p>
        <?php endif; ?>
    </section>
</div>
