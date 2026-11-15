<?php
/**
 * Desinstalación de Consentio: elimina la opción guardada.
 *
 * @package Consentio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'consentio_settings' );
