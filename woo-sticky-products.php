<?php
/**
 * Plugin Name: Woo Sticky Products Pro
 * Description: پین کردن محصولات ووکامرس با تاریخ‌بندی، اولویت نمایش و غیرفعال‌سازی خودکار پس از انقضا
 * Version: 1.2.0
 * Author: plv
 * Author URI: https://aryanplv.ir
 */

if (!defined('ABSPATH')) exit;

class WSP_Sticky_Products {

    public function __construct() {

        // فیلدهای محصول
        add_action('woocommerce_product_options_general_product_data', [$this, 'add_fields']);
        add_action('woocommerce_process_product_meta', [$this, 'save_fields']);

        // تغییر کوئری فروشگاه
        add_action('pre_get_posts', [$this, 'modify_shop_query'], 999);

        // badge
        add_action('woocommerce_before_shop_loop_item_title', [$this, 'display_badge'], 5);

        // ستون پیشخوان
        add_filter('manage_edit-product_columns', [$this, 'add_admin_column']);
        add_action('manage_product_posts_custom_column', [$this, 'render_admin_column'], 10, 2);

        // تنظیمات
        add_action('admin_menu', [$this, 'add_settings_page']);

        // غیرفعال‌سازی خودکار منقضی‌شده‌ها
        add_action('init', [$this, 'auto_disable_expired_sticky']);
    }

    // ===============================
    // غیرفعال کردن خودکار پین منقضی شده
    // ===============================
    public function auto_disable_expired_sticky() {

        $today = date('Y-m-d');

        $expired_products = get_posts([
            'post_type' => 'product',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => '_wsp_sticky_enable',
                    'value' => 'yes'
                ],
                [
                    'key' => '_wsp_sticky_end',
                    'value' => $today,
                    'compare' => '<',
                    'type' => 'DATE'
                ]
            ]
        ]);

        if ($expired_products) {
            foreach ($expired_products as $product) {
                update_post_meta($product->ID, '_wsp_sticky_enable', 'no');
                delete_post_meta($product->ID, '_wsp_sticky_priority');
            }
        }
    }

    // ===============================
    // فیلدهای محصول
    // ===============================
    public function add_fields() {

        echo '<div class="options_group">';

        woocommerce_wp_checkbox([
            'id'    => '_wsp_sticky_enable',
            'label' => 'پین کردن محصول',
        ]);

        woocommerce_wp_text_input([
            'id' => '_wsp_sticky_start',
            'label' => 'تاریخ شروع پین',
            'type' => 'date',
        ]);

        woocommerce_wp_text_input([
            'id' => '_wsp_sticky_end',
            'label' => 'تاریخ پایان پین',
            'type' => 'date',
        ]);

        woocommerce_wp_text_input([
            'id' => '_wsp_sticky_priority',
            'label' => 'اولویت نمایش',
            'type' => 'number',
            'description' => 'عدد کمتر = نمایش بالاتر',
            'custom_attributes' => [
                'min' => 0,
                'step' => 1
            ]
        ]);

        echo '</div>';
    }

    public function save_fields($post_id) {

        $enable = isset($_POST['_wsp_sticky_enable']) ? 'yes' : 'no';
        update_post_meta($post_id, '_wsp_sticky_enable', $enable);

        update_post_meta($post_id, '_wsp_sticky_start', sanitize_text_field($_POST['_wsp_sticky_start'] ?? ''));
        update_post_meta($post_id, '_wsp_sticky_end', sanitize_text_field($_POST['_wsp_sticky_end'] ?? ''));
        update_post_meta($post_id, '_wsp_sticky_priority', intval($_POST['_wsp_sticky_priority'] ?? 0));
    }

    // ===============================
    // تغییر کوئری فروشگاه
    // ===============================
	public function modify_shop_query($query) {

    if (is_admin()) return;
    if (!$query->is_main_query()) return;

    if (is_shop() || is_product_category() || is_product_tag()) {

        add_filter('posts_clauses', function($clauses) {

            global $wpdb;

            $clauses['join'] .= "
                LEFT JOIN {$wpdb->postmeta} wsp_sticky 
                    ON ({$wpdb->posts}.ID = wsp_sticky.post_id 
                    AND wsp_sticky.meta_key = '_wsp_sticky_enable')

                LEFT JOIN {$wpdb->postmeta} wsp_priority 
                    ON ({$wpdb->posts}.ID = wsp_priority.post_id 
                    AND wsp_priority.meta_key = '_wsp_sticky_priority')
            ";

			$clauses['orderby'] = "
				CASE 
					WHEN wsp_sticky.meta_value = 'yes' THEN 0 
					ELSE 1 
				END ASC,
				wsp_priority.meta_value+0 ASC,
				" . $clauses['orderby'];
            return $clauses;

        });

    }
}


    // ===============================
    // badge
    // ===============================
    public function display_badge() {

        if (!get_option('wsp_show_badge', 1)) return;

        global $product;

        $id = $product->get_id();
        $sticky = get_post_meta($id, '_wsp_sticky_enable', true);
        $start = get_post_meta($id, '_wsp_sticky_start', true);
        $end = get_post_meta($id, '_wsp_sticky_end', true);
        $today = date('Y-m-d');

        if ($sticky === 'yes' &&
            (!$start || $start <= $today) &&
            (!$end || $end >= $today)
        ) {
            echo '<span style="
                position:absolute;
                top:10px;
                right:10px;
                background:#ffcc00;
                color:#000;
                padding:5px 8px;
                font-size:12px;
                border-radius:30px;
                z-index:10;
            ">📌</span>';
        }
    }

    // ===============================
    // ستون پیشخوان
    // ===============================
    public function add_admin_column($columns) {
        $columns['wsp_sticky'] = 'پین';
        return $columns;
    }

    public function render_admin_column($column, $post_id) {
        if ($column === 'wsp_sticky') {
            $sticky = get_post_meta($post_id, '_wsp_sticky_enable', true);
            echo $sticky === 'yes' ? '📌' : '';
        }
    }

    // ===============================
    // صفحه تنظیمات
    // ===============================
    public function add_settings_page() {
        add_submenu_page(
            'woocommerce',
            'تنظیمات محصولات پین شده',
            'محصولات پین شده',
            'manage_options',
            'wsp-settings',
            [$this, 'settings_page_html']
        );
    }

    public function settings_page_html() {

        if (isset($_POST['wsp_save_all'])) {

            update_option('wsp_show_badge', isset($_POST['wsp_show_badge']) ? 1 : 0);

            if (!empty($_POST['priority']) && is_array($_POST['priority'])) {
                foreach ($_POST['priority'] as $product_id => $priority) {
                    update_post_meta($product_id, '_wsp_sticky_priority', intval($priority));
                }
            }

            echo '<div class="updated"><p>تنظیمات ذخیره شد.</p></div>';
        }

        $sticky_products = get_posts([
            'post_type' => 'product',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => '_wsp_sticky_enable',
                    'value' => 'yes'
                ]
            ],
            'orderby' => 'meta_value_num',
            'meta_key' => '_wsp_sticky_priority',
            'order' => 'ASC'
        ]);

        $show_badge = get_option('wsp_show_badge', 1);
        ?>

        <div class="wrap">
            <h1>تنظیمات محصولات پین شده</h1>

            <form method="post">

                <h2>تنظیمات اصلی</h2>

                <label>
                    <input type="checkbox" name="wsp_show_badge" value="1" <?php checked(1, $show_badge); ?> />
                    نمایش Badge روی محصولات پین شده
                </label>

                <hr>

                <h2>ترتیب محصولات پین شده</h2>
				<p>(عدد کمتر = نمایش بالاتر)</p>

                <?php if ($sticky_products): ?>

                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>محصول</th>
                                <th width="120">اولویت</th>
                            </tr>
                        </thead>
                        <tbody>

                        <?php foreach ($sticky_products as $product): 
                            $priority = get_post_meta($product->ID, '_wsp_sticky_priority', true);
                        ?>

                            <tr>
                                <td>
                                    <a href="<?php echo get_edit_post_link($product->ID); ?>">
                                        <?php echo esc_html($product->post_title); ?>
                                    </a>
                                </td>
                                <td>
                                    <input type="number"
                                           name="priority[<?php echo $product->ID; ?>]"
                                           value="<?php echo esc_attr($priority); ?>"
                                           min="0"
                                           style="width:80px;">
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>

                <?php else: ?>
                    <p>هیچ محصول پین شده‌ای وجود ندارد.</p>
                <?php endif; ?>

                <br>
                <input type="submit" name="wsp_save_all" class="button button-primary" value="ذخیره تغییرات">

            </form>
        </div>

        <?php
    }

}

new WSP_Sticky_Products();
