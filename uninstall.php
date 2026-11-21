<?php
/**
 * Desinstalación de Consentio: elimina las opciones guardadas.
 *
 * @package Consentio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'consentio_settings' );
delete_option( 'consentio_review' );
delete_option( 'consentio_plan' );
delete_option( 'consentio_scan' );
wp_clear_scheduled_hook( 'consentio_refresh_plan_event' );
