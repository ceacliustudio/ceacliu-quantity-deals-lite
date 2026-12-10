<?php
/**
 * The deal: its settings, applying it to line prices (always on the server) and what the customer sees.
 *
 * @package Ceacliu_Quantity_Deals_Lite
 */

defined( 'ABSPATH' ) || exit;

class Ceacliu_QDL_Deal {

	const OPTION = 'ceacliu_qdl_deal';

	/** Prices before our discount, per product object in this request, so a second calculation never discounts twice. */
	private static $base = array();

	public static function init() {
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'price' ), 99 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item' ), 10, 3 );
	}

	public static function defaults() {
		return array(
			'enabled' => 0,
			'type'    => 'nth',
			'n'       => 2,
			'buy'     => 2,
			'get'     => 1,
			'percent' => 50,
			'tiers'   => array(),
			'repeat'  => 1,
			'cats'    => array(),
			'label'   => '',
		);
	}

	/** Clean settings, whatever came in. */
	public static function clean( $s ) {
		$s   = is_array( $s ) ? $s : array();
		$d   = self::defaults();
		$g   = static function ( $k ) use ( $s, $d ) {
			return isset( $s[ $k ] ) ? $s[ $k ] : $d[ $k ];
		};
		$num = static function ( $v, $min, $max ) {
			$v = (float) str_replace( ',', '.', (string) $v );
			return max( $min, min( $max, $v ) );
		};
		$tiers = array();
		foreach ( (array) $g( 'tiers' ) as $t ) {
			$min = isset( $t['min'] ) ? absint( $t['min'] ) : 0;
			$pct = isset( $t['percent'] ) ? $num( $t['percent'], 0, 100 ) : 0;
			if ( $min >= 1 && $pct > 0 ) {
				$tiers[ $min ] = array(
					'min'     => $min,
					'percent' => round( $pct, 2 ),
				);
			}
		}
		ksort( $tiers );
		return array(
			'id'       => 1,
			'enabled'  => empty( $s['enabled'] ) ? 0 : 1,
			'type'     => in_array( $g( 'type' ), array( 'nth', 'bxgy', 'tiered' ), true ) ? $g( 'type' ) : 'nth',
			'n'        => (int) $num( $g( 'n' ), 2, 20 ),
			'buy'      => (int) $num( $g( 'buy' ), 1, 20 ),
			'get'      => (int) $num( $g( 'get' ), 1, 20 ),
			'percent'  => round( $num( $g( 'percent' ), 0, 100 ), 2 ),
			'tiers'    => array_slice( array_values( $tiers ), 0, 5 ),
			'repeat'   => empty( $s ) ? 1 : ( empty( $s['repeat'] ) ? 0 : 1 ),
			'cats'     => array_values( array_unique( array_filter( array_map( 'absint', (array) $g( 'cats' ) ) ) ) ),
			'products' => array(),
			'label'    => sanitize_text_field( $g( 'label' ) ),
		);
	}

	public static function get() {
		return self::clean( get_option( self::OPTION, array() ) );
	}

	/** The text customers see, e.g. "Second pizza half price". */
	public static function label( $s ) {
		if ( '' !== $s['label'] ) {
			return $s['label'];
		}
		$pct = (float) $s['percent'];
		if ( 'tiered' === $s['type'] ) {
			$t = end( $s['tiers'] );
			/* translators: 1: quantity, 2: percent. */
			return $t ? sprintf( __( 'Buy %1$d or more, save up to %2$s%%', 'ceacliu-quantity-deals-lite' ), $s['tiers'][0]['min'], wc_format_localized_decimal( $t['percent'] ) ) : '';
		}
		if ( 'bxgy' === $s['type'] ) {
			return $pct >= 100
				/* translators: 1: items to buy, 2: items free. */
				? sprintf( __( 'Buy %1$d, get %2$d free', 'ceacliu-quantity-deals-lite' ), $s['buy'], $s['get'] )
				/* translators: 1: items to buy, 2: items discounted, 3: percent. */
				: sprintf( __( 'Buy %1$d, get %2$d at %3$s%% off', 'ceacliu-quantity-deals-lite' ), $s['buy'], $s['get'], wc_format_localized_decimal( $pct ) );
		}
		if ( 2 === (int) $s['n'] ) {
			return $pct >= 100
				? __( 'Second item free', 'ceacliu-quantity-deals-lite' )
				/* translators: %s: percent. */
				: sprintf( __( 'Second item at %s%% off', 'ceacliu-quantity-deals-lite' ), wc_format_localized_decimal( $pct ) );
		}
		return $pct >= 100
			/* translators: %d: position, e.g. 3 for "every 3rd item". */
			? sprintf( __( 'Every item no. %d free', 'ceacliu-quantity-deals-lite' ), $s['n'] )
			/* translators: 1: position, 2: percent. */
			: sprintf( __( 'Item no. %1$d at %2$s%% off', 'ceacliu-quantity-deals-lite' ), $s['n'], wc_format_localized_decimal( $pct ) );
	}

	/** Every category id of a product, parents included. */
	private static function product_cats( $product_id ) {
		static $cache = array();
		$product_id = (int) $product_id;
		if ( ! isset( $cache[ $product_id ] ) ) {
			$ids = wc_get_product_term_ids( $product_id, 'product_cat' );
			foreach ( $ids as $id ) {
				$ids = array_merge( $ids, get_ancestors( $id, 'product_cat', 'taxonomy' ) );
			}
			$cache[ $product_id ] = array_map( 'intval', array_unique( $ids ) );
		}
		return $cache[ $product_id ];
	}

	public static function price( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$s = self::get();
		if ( ! $s['enabled'] || ( 'tiered' === $s['type'] && ! $s['tiers'] ) ) {
			return;
		}
		$lines = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item['ceacliu_upsell'] ) || ! empty( $item['ceacliu_col'] ) || empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$oid = spl_object_id( $item['data'] );
			$now = (float) $item['data']->get_price( 'edit' );
			if ( ! isset( self::$base[ $oid ] ) || abs( $now - self::$base[ $oid ]['set'] ) > 0.00001 ) {
				self::$base[ $oid ] = array(
					'base' => $now,
					'set'  => $now,
				);
			}
			$lines[ $key ] = array(
				'price'   => self::$base[ $oid ]['base'],
				'qty'     => (int) $item['quantity'],
				'cats'    => self::product_cats( $item['product_id'] ),
				'product' => (int) ( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] ),
				'parent'  => (int) $item['product_id'],
			);
		}
		$r = Ceacliu_QDL_Engine::apply( $lines, array( $s ) );
		foreach ( $lines as $key => $l ) {
			$item = $cart->cart_contents[ $key ];
			$oid  = spl_object_id( $item['data'] );
			$off  = isset( $r['lines'][ $key ] ) ? $r['lines'][ $key ] : 0;
			$unit = $l['qty'] > 0 ? max( 0, ( $l['price'] * $l['qty'] - $off ) / $l['qty'] ) : $l['price'];
			$item['data']->set_price( $unit );
			self::$base[ $oid ]['set'] = $unit;
			$cart->cart_contents[ $key ]['ceacliu_qdl'] = $off > 0 ? round( $off, 4 ) : 0;
		}
	}

	private static function text( $off ) {
		/* translators: 1: deal name, 2: amount saved. */
		return sprintf( __( '%1$s (you save %2$s)', 'ceacliu-quantity-deals-lite' ), self::label( self::get() ), html_entity_decode( wp_strip_all_tags( wc_price( $off ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	public static function item_data( $out, $item ) {
		if ( ! empty( $item['ceacliu_qdl'] ) ) {
			$out[] = array(
				'key'   => __( 'Deal', 'ceacliu-quantity-deals-lite' ),
				'value' => self::text( $item['ceacliu_qdl'] ),
			);
		}
		return $out;
	}

	public static function order_item( $item, $key, $values ) {
		if ( ! empty( $values['ceacliu_qdl'] ) ) {
			$item->add_meta_data( __( 'Deal', 'ceacliu-quantity-deals-lite' ), self::text( $values['ceacliu_qdl'] ), true );
		}
	}
}
