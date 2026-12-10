<?php
/**
 * The discount math, with no WordPress calls, so it can be tested on its own.
 *
 * @package Ceacliu_Quantity_Deals_Lite
 */

defined( 'ABSPATH' ) || exit;

class Ceacliu_QDL_Engine {

	/** Units above this per line are not expanded (a safety limit for huge quantities). */
	const MAX_UNITS = 500;

	/**
	 * Apply deals to cart lines.
	 *
	 * @param array $lines [ key => [ 'price' => float, 'qty' => int, 'cats' => int[], 'product' => int, 'parent' => int ] ].
	 * @param array $deals Deal settings in order of priority, each with 'id'.
	 * @return array [ 'lines' => [ key => discount ], 'deals' => [ id => discount ], 'used' => [ key => [ deal ids ] ] ]
	 */
	public static function apply( $lines, $deals ) {
		$units = array();
		foreach ( $lines as $key => $l ) {
			$qty = min( self::MAX_UNITS, max( 0, (int) $l['qty'] ) );
			for ( $i = 0; $i < $qty; $i++ ) {
				$units[] = array(
					'key'   => $key,
					'price' => max( 0.0, (float) $l['price'] ),
					'line'  => $l,
					'taken' => false,
				);
			}
		}
		$out = array(
			'lines' => array(),
			'deals' => array(),
			'used'  => array(),
		);
		foreach ( $deals as $d ) {
			$idx = array();
			foreach ( $units as $i => $u ) {
				if ( ! $u['taken'] && self::matches( $d, $u['line'] ) ) {
					$idx[] = $i;
				}
			}
			if ( ! $idx ) {
				continue;
			}
			// Most expensive first: the cheaper units in each group get the discount.
			usort(
				$idx,
				static function ( $a, $b ) use ( $units ) {
					return $units[ $b ]['price'] <=> $units[ $a ]['price'] ?: $a <=> $b;
				}
			);
			$hits = self::discounts( $d, $idx, $units );
			if ( ! $hits ) {
				continue;
			}
			foreach ( $hits['taken'] as $i ) {
				$units[ $i ]['taken'] = true;
			}
			foreach ( $hits['off'] as $i => $amount ) {
				$key                    = $units[ $i ]['key'];
				$out['lines'][ $key ]   = ( isset( $out['lines'][ $key ] ) ? $out['lines'][ $key ] : 0 ) + $amount;
				$out['deals'][ $d['id'] ] = ( isset( $out['deals'][ $d['id'] ] ) ? $out['deals'][ $d['id'] ] : 0 ) + $amount;
				$out['used'][ $key ][ $d['id'] ] = $d['id'];
			}
		}
		foreach ( $out['lines'] as $k => $v ) {
			$out['lines'][ $k ] = round( $v, 4 );
		}
		foreach ( $out['deals'] as $k => $v ) {
			$out['deals'][ $k ] = round( $v, 4 );
		}
		return $out;
	}

	/** Does a cart line count for a deal? No categories and no products chosen means every product. */
	public static function matches( $d, $line ) {
		if ( empty( $d['cats'] ) && empty( $d['products'] ) ) {
			return true;
		}
		if ( $d['products'] && ( in_array( (int) $line['product'], $d['products'], true ) || in_array( (int) $line['parent'], $d['products'], true ) ) ) {
			return true;
		}
		return $d['cats'] && (bool) array_intersect( $d['cats'], $line['cats'] );
	}

	/**
	 * Which units get how much off, for one deal.
	 *
	 * @return array|null [ 'off' => [ unit index => amount ], 'taken' => unit indexes ]
	 */
	private static function discounts( $d, $idx, $units ) {
		$pct   = min( 100, max( 0, (float) $d['percent'] ) ) / 100;
		$off   = array();
		$taken = array();
		$count = count( $idx );
		if ( 'tiered' === $d['type'] ) {
			$rate = self::tier_percent( $d['tiers'], $count ) / 100;
			if ( $rate <= 0 ) {
				return null;
			}
			foreach ( $idx as $i ) {
				$off[ $i ] = $units[ $i ]['price'] * $rate;
				$taken[]   = $i;
			}
			return array( 'off' => $off, 'taken' => $taken );
		}
		if ( 'nth' === $d['type'] ) {
			$size = max( 2, (int) $d['n'] );
			$free = 1;
		} else { // bxgy: buy X, get Y.
			$size = max( 1, (int) $d['buy'] ) + max( 1, (int) $d['get'] );
			$free = max( 1, (int) $d['get'] );
		}
		if ( $pct <= 0 ) {
			return null;
		}
		$groups = intdiv( $count, $size );
		if ( ! $d['repeat'] ) {
			$groups = min( 1, $groups );
		}
		for ( $g = 0; $g < $groups; $g++ ) {
			$group = array_slice( $idx, $g * $size, $size );
			foreach ( array_slice( $group, -$free ) as $i ) {
				$off[ $i ] = $units[ $i ]['price'] * $pct;
			}
			$taken = array_merge( $taken, $group );
		}
		return $off ? array( 'off' => $off, 'taken' => $taken ) : null;
	}

	/** The highest tier the quantity reaches, in percent. */
	public static function tier_percent( $tiers, $count ) {
		$rate = 0;
		foreach ( (array) $tiers as $t ) {
			if ( $count >= (int) $t['min'] && (float) $t['percent'] > $rate ) {
				$rate = (float) $t['percent'];
			}
		}
		return min( 100, $rate );
	}

	/**
	 * How many more matching items unlock the next reward (0 when there is nothing to say).
	 *
	 * @param array $d     Deal.
	 * @param int   $count Matching items in the cart that no earlier deal used.
	 */
	public static function missing( $d, $count ) {
		if ( 'tiered' === $d['type'] ) {
			$next = 0;
			foreach ( (array) $d['tiers'] as $t ) {
				if ( (int) $t['min'] > $count && ( ! $next || (int) $t['min'] < $next ) ) {
					$next = (int) $t['min'];
				}
			}
			return $next ? $next - $count : 0;
		}
		$size = 'nth' === $d['type'] ? max( 2, (int) $d['n'] ) : max( 1, (int) $d['buy'] ) + max( 1, (int) $d['get'] );
		if ( ! $d['repeat'] && $count >= $size ) {
			return 0;
		}
		$rest = $count % $size;
		return 0 === $count ? 0 : ( $rest ? $size - $rest : 0 );
	}
}
