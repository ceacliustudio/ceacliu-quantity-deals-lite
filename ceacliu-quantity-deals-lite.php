<?php
/**
 * Plugin Name:       Ceacliu Quantity Deals Lite – BOGO, Buy X Get Y & Tiered Discounts for WooCommerce
 * Plugin URI:        https://ceacliustudio.github.io/ceacliu-quantity-deals-demo/
 * Description:       One quantity deal for your shop: second pizza half price, buy 2 get 1 free, or 3+ items 10% off. Applied to line prices on the server, so taxes and receipts stay correct.
 * Version:           1.0.0
 * Author:            Ceacliu Studios
 * Author URI:        https://github.com/ceacliustudio
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ceacliu-quantity-deals-lite
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Ceacliu_Quantity_Deals_Lite
 */

defined( 'ABSPATH' ) || exit;

define( 'CEACLIU_QDL_VERSION', '1.0.0' );
define( 'CEACLIU_QDL_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-cqdl-engine.php';
require_once __DIR__ . '/includes/class-cqdl-deal.php';
require_once __DIR__ . '/includes/class-cqdl-admin.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CEACLIU_QDL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CEACLIU_QDL_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					$screen = get_current_screen();
					if ( $screen && 'plugins' === $screen->base ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'Ceacliu Quantity Deals Lite needs WooCommerce. Please install and activate WooCommerce.', 'ceacliu-quantity-deals-lite' ) . '</p></div>';
					}
				}
			);
			return;
		}
		if ( class_exists( 'Ceacliu_QD_Deals' ) ) {
			// The full version is active: it handles the deals, so Lite stays out of the way (no double discount).
			add_action(
				'admin_notices',
				static function () {
					$screen = get_current_screen();
					if ( $screen && 'plugins' === $screen->base ) {
						echo '<div class="notice notice-info"><p>' . esc_html__( 'Ceacliu Quantity Deals (full version) is active, so Ceacliu Quantity Deals Lite is paused. You can deactivate Lite.', 'ceacliu-quantity-deals-lite' ) . '</p></div>';
					}
				}
			);
			return;
		}
		Ceacliu_QDL_Deal::init();
		if ( is_admin() ) {
			Ceacliu_QDL_Admin::init();
		}
	}
);
