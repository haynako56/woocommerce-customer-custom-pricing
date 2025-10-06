<?php 

/**
 * Plugin Name: Woo Creadev Customer Customer Pricing
 * Plugin URI: 
 * Description: Create custom pricing for each user
 * Version: 1.0.0
 * Author: Richard Bahillo
 * Author URI: 
 * Developer: Richard Bahillo
 * Developer URI: 
 * Text Domain: creadev-custom-pricing
 * Domain Path: /languages
 *
 *
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activation and deactivation hooks for WordPress
 */
function creadev_extension_activate() {
    //Check Version Compatibility
    if( version_compare( get_bloginfo('version'), '6.8', '<')){
        wp_die( __('You must have wordpress 6.8 version or above') );
    }

    //Create database for custom prices
    global $wpdb;

    $table_name = $wpdb->prefix . 'creadev_custom_price'; // wp_creadev_custom_price
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        product_id bigint(20) unsigned NOT NULL,
        price int(11) NOT NULL,
        sku varchar(100) DEFAULT NULL,
        product_name varchar(255) NOT NULL,
        PRIMARY KEY  (id),
        KEY user_id (user_id),
        KEY product_id (product_id)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );

}
register_activation_hook( __FILE__, 'creadev_extension_activate' );

function creadev_extension_deactivate() {

    //deactivation logic goes here.

}
register_deactivation_hook( __FILE__, 'creadev_extension_deactivate' );

function creadev_admin_scripts() {
    // Check if we are in the admin area

    if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'creadev-custom-pricing' ) {
        return;
    }
    
    // Enqueue Select2 CSS from a CDN
    wp_register_style(
        'select2-css',
        'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css',
        array(),
        '4.1.0-rc.0'
    );
    wp_enqueue_style('select2-css');

    // Enqueue Select2 JS from a CDN
    wp_register_script(
        'select2-js',
        'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js',
        array('jquery'), 
        '4.1.0-rc.0',
        true
    );
    wp_enqueue_script('select2-js');

    add_thickbox();
    wp_enqueue_script( 'jquery' );
    wp_enqueue_script(
        'creadev-custom-pricing',
        plugin_dir_url(__FILE__) . 'assets/creadev-pricing.js',
        ['jquery'],
        '1.0',
        true
    );

}
add_action( 'admin_enqueue_scripts', 'creadev_admin_scripts' );

/**
 * AJAX callback to search for product.
 */
function my_custom_select_search_callback() {
    global $wpdb;

    $search_term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';

    $posts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT ID, post_title 
             FROM {$wpdb->posts} 
             WHERE post_type = 'product'
               AND post_status = 'publish'
               AND post_title LIKE %s
             LIMIT 20",
            '%' . $wpdb->esc_like( $search_term ) . '%'
        )
    );
    
    $results = array();
    
    if ( $posts ) {
        foreach ( $posts as $post ) {
            $results[] = array(
                'id'   => $post->ID,
                'text' => $post->post_title,
            );
        }
    }
    wp_send_json( $results );    
    wp_die(); // Always die() at the end of an AJAX callback
}
add_action( 'wp_ajax_my_custom_select_search', 'my_custom_select_search_callback' );


add_action( 'pre_get_posts', 'creadev_override_shop_query' );
function creadev_override_shop_query( $query ) {
    if ( ! is_admin() && $query->is_main_query() && ( is_shop() || is_product_category() ) ) {
        add_filter( 'posts_clauses', 'creadev_join_custom_price_table', 20, 2 );
    }
}

function creadev_join_custom_price_table( $clauses, $query ) {
    global $wpdb;

    if ( ! is_user_logged_in() ) {
        return $clauses; // Only apply for logged in users
    }

    $user_id    = get_current_user_id();
    $table_name = $wpdb->prefix . 'creadev_custom_price';

    // JOIN custom table with posts (products)
    $clauses['join'] .= " 
        LEFT JOIN {$table_name} cp 
        ON cp.product_id = {$wpdb->posts}.ID 
        AND cp.user_id = {$user_id} 
    ";

    // Add custom price to SELECT
    $clauses['fields'] .= ", cp.price AS custom_price";

    return $clauses;
}

add_filter( 'woocommerce_product_get_price', 'creadev_use_joined_custom_price', 20, 2 );
function creadev_use_joined_custom_price( $price, $product ) {
    global $post;

    if ( isset( $post->custom_price ) && $post->custom_price !== null ) {
        return $post->custom_price;
    }

    return $price;
}

add_filter( 'woocommerce_product_get_price', 'creadev_maybe_use_custom_price', 20, 2 );
add_filter( 'woocommerce_product_get_regular_price', 'creadev_maybe_use_custom_price', 20, 2 );
add_filter( 'woocommerce_product_variation_get_price', 'creadev_maybe_use_custom_price', 20, 2 );
add_filter( 'woocommerce_product_variation_get_regular_price', 'creadev_maybe_use_custom_price', 20, 2 );

function creadev_maybe_use_custom_price( $price, $product ) {
    if ( ! is_user_logged_in() ) {
        return $price;
    }

    global $wpdb;
    $user_id    = get_current_user_id();
    $table_name = $wpdb->prefix . 'creadev_custom_price';

    // Check for custom price for this user + product
    $custom_price = $wpdb->get_var( $wpdb->prepare(
        "SELECT price FROM {$table_name} WHERE user_id = %d AND product_id = %d LIMIT 1",
        $user_id,
        $product->get_id()
    ) );

    if ( $custom_price !== null ) {
        return $custom_price;
    }

    return $price;
}


add_action( 'admin_post_creadev_save_custom_pricing', 'creadev_handle_save_custom_pricing' );
function creadev_handle_save_custom_pricing() {
    // 1. Verify nonce
    if ( ! isset( $_POST['creadev_nonce'] ) || 
         ! wp_verify_nonce( $_POST['creadev_nonce'], 'creadev_save_custom_pricing' ) ) {
        wp_die( 'Security check failed.' );
    }
    global $wpdb;

    // 2. Get and sanitize data
    $user_id    = isset( $_POST['creadev_user_id'] ) ? intval( $_POST['creadev_user_id'] ) : 0;
    $product_id = isset( $_POST['creadev_product_id'] ) ? intval( $_POST['creadev_product_id'] ) : 0;
    $price      = isset( $_POST['creadev_price'] ) ? floatval( $_POST['creadev_price'] ) : 0;

    if ( ! $user_id || ! $product_id || $price < 0 ) {
        wp_die( 'Invalid form data.' );
    }

    // 3. Save to custom table (wp_creadev_custom_price)
    $table_name = $wpdb->prefix . 'creadev_custom_price';

    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO $table_name (user_id, product_id, price) 
             VALUES (%d, %d, %f) 
             ON DUPLICATE KEY UPDATE price = VALUES(price)",
            $user_id,
            $product_id,
            $price
        )
    );

    wp_redirect( add_query_arg(
        array(
            'page'    => 'creadev-custom-pricing',
            'user_id' => $user_id,
            'updated' => 'true',
        ),
        admin_url( 'users.php' )
    ) );
    exit;
}

add_action( 'wp_ajax_creadev_update_price', function() {
    global $wpdb;

    check_ajax_referer( 'creadev_update_price', 'security' );

    $user_id    = intval( $_POST['user_id'] ?? 0 );
    $product_id = intval( $_POST['product_id'] ?? 0 );
    $price      = floatval( $_POST['custom_price'] ?? 0 );

    if ( ! $user_id || ! $product_id ) {
        wp_send_json_error( [ 'message' => 'Invalid data' ] );
    }

    $table_name = $wpdb->prefix . 'creadev_custom_price';
    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO $table_name (user_id, product_id, price) 
             VALUES (%d, %d, %f) 
             ON DUPLICATE KEY UPDATE price = VALUES(price)",
            $user_id, $product_id, $price
        )
    );

    wp_send_json_success( [ 'message' => 'Price updated!' ] );
});


if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// 1. Add a new column header
add_filter( 'manage_users_columns', 'creadev_add_custom_pricing_column' );
function creadev_add_custom_pricing_column( $columns ) {
    $columns['custom_pricing'] = __( 'Custom Pricing', 'creadev' );
    return $columns;
}

// 2. Populate the column with a link
add_filter( 'manage_users_custom_column', 'creadev_show_custom_pricing_link', 10, 3 );
function creadev_show_custom_pricing_link( $output, $column_name, $user_id ) {
    if ( 'custom_pricing' === $column_name ) {
        $url = admin_url( 'users.php?page=creadev-custom-pricing&user_id=' . $user_id );
        $output = '<a href="' . esc_url( $url ) . '">View Pricing</a>';
    }
    return $output;
}

//Custom Price table
class Creadev_WC_Custom_Table extends WP_List_Table {

    protected $user_id;

    public function __construct( $user_id = null ) {
        parent::__construct([
            'singular' => 'custom_price',
            'plural'   => 'custom_prices',
            'ajax'     => false,
        ]);

        $this->user_id = $user_id ? intval( $user_id ) : null;
    }
    
    public function get_columns() {
        return [
            'user_id'        => 'Image',
            'product_name'   => 'Product Name',
            'product_id'     => 'Product ID',
            'sku'            => 'SKU',
            'original_price' => 'Original Price',
            'custom_price'   => 'Custom Price',
            'actions'        => 'Actions',
        ];
    }

    public function prepare_items() {
        global $wpdb;
    
        $table_name = $wpdb->prefix . 'creadev_custom_price';
    
        $sql = "
            SELECT 
                up.user_id, 
                up.product_id, 
                p.post_title AS product_name,
                sku_meta.meta_value AS sku,
                price_meta.meta_value AS original_price,
                up.price AS custom_price
            FROM {$table_name} up
            JOIN {$wpdb->posts} p 
                ON up.product_id = p.ID
            LEFT JOIN {$wpdb->postmeta} sku_meta 
                ON sku_meta.post_id = p.ID AND sku_meta.meta_key = '_sku'
            LEFT JOIN {$wpdb->postmeta} price_meta 
                ON price_meta.post_id = p.ID AND price_meta.meta_key = '_price'
        ";
    
        // If this table instance has a user_id, filter by it
        if ( $this->user_id ) {
            $sql .= $wpdb->prepare( " WHERE up.user_id = %d", $this->user_id );
        }
    
        $results = $wpdb->get_results( $sql, ARRAY_A );
    
        $this->_column_headers = [ $this->get_columns(), [], [] ];
        $this->items = $results;
    }
    
    public function column_default( $item, $column_name ) {
        return $item[ $column_name ] ?? '';
    }

    public function column_user_id( $item ) {
        // Instead of showing user_id, we show product thumbnail
        $product_id = $item['product_id'];
    
        $image = get_the_post_thumbnail( 
            $product_id, 
            [40, 40], // size: 40x40 px
            [ 'style' => 'border-radius:4px;' ] 
        );
    
        if ( ! $image ) {
            $image = '<span class="dashicons dashicons-format-image"></span>';
        }
    
        return $image;
    }

    public function column_actions( $item ) {
        $edit_id = "creadev-edit-modal-{$item['user_id']}-{$item['product_id']}";
    
        $edit_btn = sprintf(
            '<a href="#TB_inline?width=400&height=200&inlineId=%s" class="thickbox" title="Edit Price">
                <span class="dashicons dashicons-edit"></span>
            </a>',
            esc_attr( $edit_id )
        );
    
        $delete_btn = sprintf(
            '<a href="%s" class="creadev-delete" data-user-id="%d" data-product-id="%d">
                <span class="dashicons dashicons-trash"></span>
            </a>',
            esc_url( add_query_arg([
                'page'       => 'creadev-custom-pricing',
                'action'     => 'delete',
                'user_id'    => $item['user_id'],
                'product_id' => $item['product_id'],
                '_wpnonce'   => wp_create_nonce( 'creadev_delete_price' ),
            ], admin_url( 'users.php' ) ) ),
            $item['user_id'],
            $item['product_id']
        );
    
        return $edit_btn . ' ' . $delete_btn;
    }
    
}

// Register a hidden top-level admin page
add_action( 'admin_menu', function() {
    add_menu_page(
        'Custom Prices',
        'Custom Prices',
        'manage_options',
        'creadev-custom-pricing',
        'creadev_render_custom_pricing_page',
    );

    // Hide menu item
    remove_menu_page( 'creadev-custom-pricing' );
}, 99 );

//Custom Price list page
function creadev_render_custom_pricing_page() {

    if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && 
     isset( $_GET['user_id'], $_GET['product_id'] ) && 
     wp_verify_nonce( $_GET['_wpnonce'], 'creadev_delete_price' ) ) {

    global $wpdb;
    $table_name = $wpdb->prefix . 'creadev_custom_price';

    $wpdb->delete(
        $table_name,
        [
            'user_id'    => intval( $_GET['user_id'] ),
            'product_id' => intval( $_GET['product_id'] ),
        ],
        [ '%d', '%d' ]
    );

        echo '<div class="notice notice-success"><p>Custom price deleted successfully.</p></div>';
    }

    if ( ! isset( $_GET['user_id'] ) ) {
        wp_die( 'No user selected.' );
    }

    $user_id = intval( $_GET['user_id'] ) ?? '';
    $user    = get_userdata( $user_id );

    if ( ! $user ) {
        wp_die( 'User not found.' );
    }

    $table = new Creadev_WC_Custom_Table($_GET['user_id']);
    $table->prepare_items();

    ?>
    <div class="wrap">
        <h2><?php esc_html_e( 'Assign Custom Pricing', 'creadev' ); ?></h2>

        <form method="post" action="<?php echo esc_url( admin_url('admin-post.php') ); ?>">
            <?php wp_nonce_field( 'creadev_save_custom_pricing', 'creadev_nonce' ); ?>
            <input type="hidden" name="action" value="creadev_save_custom_pricing" />
            <input type="hidden" name="creadev_user_id" value="<?php echo esc_attr( $user->ID ); ?>" />

            <table class="form-table">
                <tr>
                    <th><label for="creadev_product_id"><?php esc_html_e( 'Product ID', 'creadev' ); ?></label></th>
                    <td>
                        <select id="my-custom-select-field" name="creadev_product_id" class="my-searchable-select-ajax">
                        <?php
                            // If a value is already set, display it
                            if ( ! empty( $current_value ) ) {
                                $post = get_post( $current_value );
                                if ( $post ) {
                                    echo '<option value="' . esc_attr( $post->ID ) . '" selected="selected">' . esc_html( $post->post_title ) . '</option>';
                                }
                            }
                        ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="creadev_price"><?php esc_html_e( 'Custom Price', 'creadev' ); ?></label></th>
                    <td>
                        <input type="number" step="0.01" name="creadev_price" id="creadev_price" min="0" required />
                        <p class="description">Set a special price for this user and product.</p>
                    </td>
                </tr>
            </table>

            <?php submit_button( __( 'Save Custom Price', 'creadev' ) ); ?>
        </form>

        <div class="wrap">
                <h1>Custom Prices</h1>
                <form method="post">
                    <?php
                    $table->display();
                    ?>
                </form>

                <?php
                foreach ( $table->items as $item ) {
                    printf(
                        '<div id="creadev-edit-modal-%d-%d" style="display:none;">
                            <h2>Edit Price for %s</h2>
                            <form class="creadev-edit-form" method="post" data-user-id="%d" data-product-id="%d">
                                %s
                                <p><label>Custom Price</label><br>
                                <input type="number" step="0.01" min="0" name="custom_price" value="%s" /></p>
                                <p><button type="submit" class="button button-primary">Save</button></p>
                            </form>
                        </div>',
                        $item['user_id'],
                        $item['product_id'],
                        esc_html( $item['product_name'] ),
                        $item['user_id'],
                        $item['product_id'],
                        wp_nonce_field( 'creadev_update_price', 'creadev_nonce', true, false ),
                        esc_attr( $item['custom_price'] )
                    );
                }
                ?>
        </div>

        <p><a href="<?php echo admin_url( 'users.php' ); ?>" class="button">← Back to Users List</a></p>
    </div>
<?php

}