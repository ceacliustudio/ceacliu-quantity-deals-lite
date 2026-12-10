<?php
/**
 * Removes the deal settings when the plugin is deleted.
 *
 * @package Ceacliu_Quantity_Deals_Lite
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ceacliu_qdl_deal' );
