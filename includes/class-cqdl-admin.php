<?php
/**
 * Admin: the deal settings page under WooCommerce, and a link on the Plugins screen.
 *
 * @package Ceacliu_Quantity_Deals_Lite
 */

defined( 'ABSPATH' ) || exit;

class Ceacliu_QDL_Admin {

	const PAGE = 'ceacliu-quantity-deal';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_ceacliu_qdl_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CEACLIU_QDL_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Quantity deal', 'ceacliu-quantity-deals-lite' ), __( 'Quantity deal', 'ceacliu-quantity-deals-lite' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'ceacliu-quantity-deals-lite' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_register_style( 'ceacliu-qdl-admin', false, array(), CEACLIU_QDL_VERSION );
		wp_enqueue_style( 'ceacliu-qdl-admin' );
		wp_add_inline_style( 'ceacliu-qdl-admin', '.qdl-admin{max-width:860px}.qdl-admin .qdl-types label{display:block;margin:4px 0}.qdl-admin .qdl-cats{max-height:180px;overflow:auto;border:1px solid #dcdcde;padding:6px 8px;background:#fff}.qdl-admin .qdl-cats label{display:inline-block;margin:2px 16px 2px 0}.qdl-admin input[type=number]{width:80px}.qdl-admin .qdl-only{padding:10px 12px;background:#fff;border-left:3px solid #dba617;margin-top:8px}' );
		wp_register_script( 'ceacliu-qdl-admin', false, array(), CEACLIU_QDL_VERSION, true );
		wp_enqueue_script( 'ceacliu-qdl-admin' );
		wp_add_inline_script( 'ceacliu-qdl-admin', 'document.addEventListener("change",function(e){if(e.target.name!=="ceacliu_qdl[type]")return;document.querySelectorAll(".qdl-only").forEach(function(b){b.hidden=b.getAttribute("data-type")!==e.target.value;});});' );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s     = Ceacliu_QDL_Deal::get();
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads a flag set by our own redirect.
		$saved = isset( $_GET['saved'] );
		$types = array(
			'nth'    => __( 'Second item (or every Nth item) at a discount – e.g. second pizza half price', 'ceacliu-quantity-deals-lite' ),
			'bxgy'   => __( 'Buy X, get Y – e.g. buy 2 pizzas, get the 3rd free', 'ceacliu-quantity-deals-lite' ),
			'tiered' => __( 'Quantity tiers – e.g. 3+ items 10% off, 5+ items 15% off', 'ceacliu-quantity-deals-lite' ),
		);
		?>
		<div class="wrap qdl-admin">
			<h1><?php esc_html_e( 'Quantity deal', 'ceacliu-quantity-deals-lite' ); ?></h1>
			<p><?php esc_html_e( 'One deal for the whole shop, e.g. "Second pizza half price". The discount lowers the line prices in the cart, so taxes and receipts stay correct.', 'ceacliu-quantity-deals-lite' ); ?></p>
			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Deal saved.', 'ceacliu-quantity-deals-lite' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceacliu_qdl_save">
				<?php wp_nonce_field( 'ceacliu_qdl_save', 'ceacliu_qdl_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Deal', 'ceacliu-quantity-deals-lite' ); ?></th>
						<td><label><input type="checkbox" name="ceacliu_qdl[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'On', 'ceacliu-quantity-deals-lite' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Type', 'ceacliu-quantity-deals-lite' ); ?></th>
						<td class="qdl-types">
							<?php foreach ( $types as $k => $label ) : ?>
								<label><input type="radio" name="ceacliu_qdl[type]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['type'], $k ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
							<div class="qdl-only" data-type="nth" <?php echo 'nth' === $s['type'] ? '' : 'hidden'; ?>>
								<label><?php esc_html_e( 'Every item no.', 'ceacliu-quantity-deals-lite' ); ?> <input type="number" min="2" max="20" name="ceacliu_qdl[n]" value="<?php echo esc_attr( $s['n'] ); ?>"></label>
								<p class="description"><?php esc_html_e( '2 = every second item. The cheaper item in each group gets the discount.', 'ceacliu-quantity-deals-lite' ); ?></p>
							</div>
							<div class="qdl-only" data-type="bxgy" <?php echo 'bxgy' === $s['type'] ? '' : 'hidden'; ?>>
								<label><?php esc_html_e( 'Buy', 'ceacliu-quantity-deals-lite' ); ?> <input type="number" min="1" max="20" name="ceacliu_qdl[buy]" value="<?php echo esc_attr( $s['buy'] ); ?>"></label>
								<label><?php esc_html_e( 'get', 'ceacliu-quantity-deals-lite' ); ?> <input type="number" min="1" max="20" name="ceacliu_qdl[get]" value="<?php echo esc_attr( $s['get'] ); ?>"></label>
								<p class="description"><?php esc_html_e( 'The cheapest items in each group get the discount.', 'ceacliu-quantity-deals-lite' ); ?></p>
							</div>
							<div class="qdl-only" data-type="tiered" <?php echo 'tiered' === $s['type'] ? '' : 'hidden'; ?>>
								<table><tr><th><?php esc_html_e( 'From quantity', 'ceacliu-quantity-deals-lite' ); ?></th><th><?php esc_html_e( 'Discount %', 'ceacliu-quantity-deals-lite' ); ?></th></tr>
								<?php
								for ( $i = 0; $i < 5; $i++ ) :
									$t = isset( $s['tiers'][ $i ] ) ? $s['tiers'][ $i ] : array(
										'min'     => '',
										'percent' => '',
									);
									?>
									<tr><td><input type="number" min="1" name="ceacliu_qdl[tiers][<?php echo (int) $i; ?>][min]" value="<?php echo esc_attr( $t['min'] ); ?>"></td><td><input type="number" min="0" max="100" step="0.01" name="ceacliu_qdl[tiers][<?php echo (int) $i; ?>][percent]" value="<?php echo esc_attr( $t['percent'] ); ?>"></td></tr>
								<?php endfor; ?>
								</table>
								<p class="description"><?php esc_html_e( 'Every matching item gets the discount of the highest tier reached.', 'ceacliu-quantity-deals-lite' ); ?></p>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="qdl-percent"><?php esc_html_e( 'Discount', 'ceacliu-quantity-deals-lite' ); ?></label></th>
						<td><input id="qdl-percent" type="number" min="0" max="100" step="0.01" name="ceacliu_qdl[percent]" value="<?php echo esc_attr( $s['percent'] ); ?>"> %
							<p class="description"><?php esc_html_e( 'For "second item" and "buy X, get Y": 50 = half price, 100 = free.', 'ceacliu-quantity-deals-lite' ); ?></p>
							<label><input type="checkbox" name="ceacliu_qdl[repeat]" value="1" <?php checked( $s['repeat'] ); ?>> <?php esc_html_e( 'Repeat for every full group (4 pizzas = 2 discounts)', 'ceacliu-quantity-deals-lite' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Categories', 'ceacliu-quantity-deals-lite' ); ?></th>
						<td><div class="qdl-cats">
							<?php
							if ( is_array( $terms ) ) {
								foreach ( $terms as $t ) {
									echo '<label><input type="checkbox" name="ceacliu_qdl[cats][]" value="' . esc_attr( $t->term_id ) . '"' . checked( in_array( (int) $t->term_id, $s['cats'], true ), true, false ) . '> ' . esc_html( $t->name ) . '</label>';
								}
							}
							?>
						</div><p class="description"><?php esc_html_e( 'Subcategories count too. Tick none to count every product.', 'ceacliu-quantity-deals-lite' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="qdl-label"><?php esc_html_e( 'Text shown to the customer (optional)', 'ceacliu-quantity-deals-lite' ); ?></label></th>
						<td><input id="qdl-label" type="text" class="regular-text" name="ceacliu_qdl[label]" value="<?php echo esc_attr( $s['label'] ); ?>" placeholder="<?php echo esc_attr( Ceacliu_QDL_Deal::label( array_merge( $s, array( 'label' => '' ) ) ) ); ?>"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save deal', 'ceacliu-quantity-deals-lite' ) ); ?>
			</form>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ceacliu-quantity-deals-lite' ), 403 );
		}
		check_admin_referer( 'ceacliu_qdl_save', 'ceacliu_qdl_nonce' );
		$raw = isset( $_POST['ceacliu_qdl'] ) && is_array( $_POST['ceacliu_qdl'] ) ? map_deep( wp_unslash( $_POST['ceacliu_qdl'] ), 'sanitize_text_field' ) : array();
		$raw['repeat'] = empty( $raw['repeat'] ) ? 0 : 1;
		$raw['_saved'] = 1;
		update_option( Ceacliu_QDL_Deal::OPTION, Ceacliu_QDL_Deal::clean( $raw ), false );
		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}
}
