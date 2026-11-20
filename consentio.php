<?php
/**
 * Plugin Name:       GetConsentio Cookie Banner – GDPR Cookie Consent
 * Plugin URI:        https://getconsentio.com/banner-cookies/wordpress
 * Description:       Lightweight cookie banner with real script blocking, Google Consent Mode v2, multi-language, geo-targeting and cookie declaration. Configure it under Settings → GetConsentio.
 * Version:           1.2.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Consentio
 * Author URI:        https://getconsentio.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       getconsentio-cookie-banner
 *
 * @package Consentio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Acceso directo no permitido.
}

define( 'CONSENTIO_VERSION', '1.2.4' );
define( 'CONSENTIO_SCRIPT_URL', 'https://getconsentio.com/consentio.min.js' );
define( 'CONSENTIO_OPTION', 'consentio_settings' );

/**
 * Valores por defecto de la configuración.
 *
 * @return array
 */
function consentio_defaults() {
	return array(
		'site_key'    => '',
		'company'     => get_bloginfo( 'name' ),
		'policy_url'  => '',
		'position'    => 'center',
		'theme'       => 'light',
		'accent'      => '#4f46e5',
		'locale'      => 'auto',
		'region'      => 'gdpr',
		'autoblock'   => 0,
		'analytics'   => 1,
		'marketing'   => 1,
		'preferences' => 1,
	);
}

/**
 * Devuelve la configuración guardada combinada con los valores por defecto.
 *
 * @return array
 */
function consentio_get_settings() {
	$saved = get_option( CONSENTIO_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, consentio_defaults() );
}

/* -------------------------------------------------------------------------
 * Registro del banner vía la cola de scripts de WordPress, lo antes posible
 * (prioridad 0 en wp_enqueue_scripts) para que cargue antes que Google
 * Analytics y los pixels que añadan otros plugins/tema.
 * ---------------------------------------------------------------------- */

/**
 * Registra y encola el script de Consentio con su configuración inline.
 */
function consentio_enqueue_banner() {
	$s = consentio_get_settings();
	if ( empty( $s['site_key'] ) ) {
		return; // Sin clave de sitio no encolamos nada.
	}

	wp_register_script( 'consentio', CONSENTIO_SCRIPT_URL, array(), CONSENTIO_VERSION, false );

	$config = array(
		'siteKey'     => $s['site_key'],
		'company'     => $s['company'],
		'policyUrl'   => $s['policy_url'] ? $s['policy_url'] : '#',
		'position'    => $s['position'],
		'theme'       => $s['theme'],
		'accentColor' => $s['accent'],
		'locale'      => $s['locale'],
		'region'      => $s['region'],
		'categories'  => array(
			'analytics'   => (bool) $s['analytics'],
			'marketing'   => (bool) $s['marketing'],
			'preferences' => (bool) $s['preferences'],
		),
	);
	if ( ! empty( $s['autoblock'] ) ) {
		$config['autoBlock'] = true;
	}

	wp_add_inline_script(
		'consentio',
		'window.ConsentioConfig = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';',
		'before'
	);

	wp_enqueue_script( 'consentio' );
}
add_action( 'wp_enqueue_scripts', 'consentio_enqueue_banner', 0 );

/**
 * Añade el atributo `defer` al tag del script de Consentio.
 *
 * @param string $tag    HTML del <script>.
 * @param string $handle Handle del script.
 * @return string
 */
function consentio_script_defer( $tag, $handle ) {
	if ( 'consentio' !== $handle ) {
		return $tag;
	}
	if ( false === strpos( $tag, ' defer' ) ) {
		$tag = str_replace( ' src=', ' defer src=', $tag );
	}
	return $tag;
}
add_filter( 'script_loader_tag', 'consentio_script_defer', 10, 2 );

/* -------------------------------------------------------------------------
 * Shortcode para insertar la declaración de cookies:
 *   [consentio_cookie_declaration]
 * ---------------------------------------------------------------------- */

/**
 * Encola el pequeño script inline que dispara la declaración de cookies,
 * solo cuando el shortcode se usa en la página actual.
 */
function consentio_maybe_enqueue_declaration_script() {
	global $post;
	if ( ! $post || ! has_shortcode( $post->post_content, 'consentio_cookie_declaration' ) ) {
		return;
	}
	// No hay JS propio que encolar (el registro lo hace consentio_enqueue_banner);
	// wp_add_inline_script() requiere un handle ya registrado, así que registramos
	// un handle vacío dedicado para este inline script.
	wp_register_script( 'consentio-declaration', false, array(), CONSENTIO_VERSION, true );
	wp_enqueue_script( 'consentio-declaration' );
	wp_add_inline_script(
		'consentio-declaration',
		'window.addEventListener("load",function(){window.Consentio&&Consentio.renderDeclaration("#consentio-cookies")});'
	);
}
add_action( 'wp_enqueue_scripts', 'consentio_maybe_enqueue_declaration_script' );

/**
 * Renderiza el contenedor de la declaración de cookies que rellena el script.
 *
 * @return string
 */
function consentio_declaration_shortcode() {
	return '<div id="consentio-cookies"></div>';
}
add_shortcode( 'consentio_cookie_declaration', 'consentio_declaration_shortcode' );

/* -------------------------------------------------------------------------
 * Página de ajustes (Ajustes → Consentio).
 * ---------------------------------------------------------------------- */

/**
 * Registra la opción y su saneamiento.
 */
function consentio_register_settings() {
	register_setting(
		'consentio_group',
		CONSENTIO_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'consentio_sanitize',
			'default'           => consentio_defaults(),
		)
	);
}
add_action( 'admin_init', 'consentio_register_settings' );

/**
 * Sanea y valida la configuración antes de guardarla.
 *
 * @param array $input Datos del formulario.
 * @return array
 */
function consentio_sanitize( $input ) {
	$d   = consentio_defaults();
	$out = array();

	$out['site_key']    = isset( $input['site_key'] ) ? sanitize_text_field( $input['site_key'] ) : '';
	$out['company']     = isset( $input['company'] ) ? sanitize_text_field( $input['company'] ) : $d['company'];
	$out['policy_url']  = isset( $input['policy_url'] ) ? esc_url_raw( $input['policy_url'] ) : '';

	$out['position']    = ( isset( $input['position'] ) && in_array( $input['position'], array( 'center', 'bottom' ), true ) ) ? $input['position'] : $d['position'];
	$out['theme']       = ( isset( $input['theme'] ) && in_array( $input['theme'], array( 'light', 'dark' ), true ) ) ? $input['theme'] : $d['theme'];

	$accent             = isset( $input['accent'] ) ? sanitize_hex_color( $input['accent'] ) : '';
	$out['accent']      = $accent ? $accent : $d['accent'];

	$locales            = array( 'auto', 'geo', 'es', 'en', 'fr', 'de', 'it', 'pt' );
	$out['locale']      = ( isset( $input['locale'] ) && in_array( $input['locale'], $locales, true ) ) ? $input['locale'] : $d['locale'];

	$regions            = array( 'gdpr', 'optout', 'auto', 'off' );
	$out['region']      = ( isset( $input['region'] ) && in_array( $input['region'], $regions, true ) ) ? $input['region'] : $d['region'];

	$out['autoblock']   = ! empty( $input['autoblock'] ) ? 1 : 0;
	$out['analytics']   = ! empty( $input['analytics'] ) ? 1 : 0;
	$out['marketing']   = ! empty( $input['marketing'] ) ? 1 : 0;
	$out['preferences'] = ! empty( $input['preferences'] ) ? 1 : 0;

	return $out;
}

/**
 * Añade la página de ajustes bajo "Ajustes".
 */
function consentio_admin_menu() {
	add_options_page(
		__( 'GetConsentio', 'getconsentio-cookie-banner' ),
		__( 'GetConsentio', 'getconsentio-cookie-banner' ),
		'manage_options',
		'consentio',
		'consentio_settings_page'
	);
}
add_action( 'admin_menu', 'consentio_admin_menu' );

/**
 * Enlace rápido a "Ajustes" en la lista de plugins.
 *
 * @param array $links Enlaces de acción del plugin.
 * @return array
 */
function consentio_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=consentio' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'getconsentio-cookie-banner' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'consentio_action_links' );

/**
 * Renderiza la pantalla de ajustes.
 */
function consentio_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s   = consentio_get_settings();
	$opt = esc_attr( CONSENTIO_OPTION );
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'GetConsentio Cookie Banner', 'getconsentio-cookie-banner' ); ?></h1>
		<p>
			<?php echo esc_html__( 'Cookie banner with real script blocking, Google Consent Mode v2, multi-language and automatic cookie declaration.', 'getconsentio-cookie-banner' ); ?>
			<?php echo esc_html__( "Don't have a site key? Create one for free at", 'getconsentio-cookie-banner' ); ?>
			<a href="https://getconsentio.com/registro?src=wp-plugin" target="_blank" rel="noopener">getconsentio.com</a>.
		</p>

		<?php if ( empty( $s['site_key'] ) ) : ?>
			<div class="notice notice-warning"><p><?php echo esc_html__( 'Enter your site key to activate the banner.', 'getconsentio-cookie-banner' ); ?> <a href="https://getconsentio.com/registro?src=wp-plugin" target="_blank" rel="noopener"><?php echo esc_html__( 'Create your free site key (about one minute)', 'getconsentio-cookie-banner' ); ?></a></p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'consentio_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cs_site_key"><?php echo esc_html__( 'Site key', 'getconsentio-cookie-banner' ); ?></label></th>
					<td>
						<input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constante ya escapada arriba. ?>[site_key]" id="cs_site_key" type="text" class="regular-text" value="<?php echo esc_attr( $s['site_key'] ); ?>" placeholder="cs_xxxxxxxx" />
						<p class="description"><?php echo esc_html__( 'Your site key from getconsentio.com (starts with cs_).', 'getconsentio-cookie-banner' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_company"><?php echo esc_html__( 'Company name', 'getconsentio-cookie-banner' ); ?></label></th>
					<td><input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[company]" id="cs_company" type="text" class="regular-text" value="<?php echo esc_attr( $s['company'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_policy_url"><?php echo esc_html__( 'Cookie policy URL', 'getconsentio-cookie-banner' ); ?></label></th>
					<td><input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[policy_url]" id="cs_policy_url" type="url" class="regular-text" value="<?php echo esc_attr( $s['policy_url'] ); ?>" placeholder="https://yoursite.com/cookies" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_region"><?php echo esc_html__( 'Legal region', 'getconsentio-cookie-banner' ); ?></label></th>
					<td>
						<select name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[region]" id="cs_region">
							<option value="gdpr" <?php selected( $s['region'], 'gdpr' ); ?>><?php echo esc_html__( 'GDPR / EU (opt-in)', 'getconsentio-cookie-banner' ); ?></option>
							<option value="optout" <?php selected( $s['region'], 'optout' ); ?>><?php echo esc_html__( 'US (opt-out)', 'getconsentio-cookie-banner' ); ?></option>
							<option value="auto" <?php selected( $s['region'], 'auto' ); ?>><?php echo esc_html__( 'Automatic by country', 'getconsentio-cookie-banner' ); ?></option>
							<option value="off" <?php selected( $s['region'], 'off' ); ?>><?php echo esc_html__( 'No banner', 'getconsentio-cookie-banner' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_locale"><?php echo esc_html__( 'Language', 'getconsentio-cookie-banner' ); ?></label></th>
					<td>
						<select name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[locale]" id="cs_locale">
							<?php
							$locales = array(
								'auto' => __( "Automatic (visitor's language)", 'getconsentio-cookie-banner' ),
								'geo'  => __( 'Automatic by country', 'getconsentio-cookie-banner' ),
								'es'   => 'Español',
								'en'   => 'English',
								'fr'   => 'Français',
								'de'   => 'Deutsch',
								'it'   => 'Italiano',
								'pt'   => 'Português',
							);
							foreach ( $locales as $k => $label ) {
								printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $s['locale'], $k, false ), esc_html( $label ) );
							}
							?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_position"><?php echo esc_html__( 'Position', 'getconsentio-cookie-banner' ); ?></label></th>
					<td>
						<select name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[position]" id="cs_position">
							<option value="center" <?php selected( $s['position'], 'center' ); ?>><?php echo esc_html__( 'Center', 'getconsentio-cookie-banner' ); ?></option>
							<option value="bottom" <?php selected( $s['position'], 'bottom' ); ?>><?php echo esc_html__( 'Bottom', 'getconsentio-cookie-banner' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_theme"><?php echo esc_html__( 'Theme', 'getconsentio-cookie-banner' ); ?></label></th>
					<td>
						<select name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[theme]" id="cs_theme">
							<option value="light" <?php selected( $s['theme'], 'light' ); ?>><?php echo esc_html__( 'Light', 'getconsentio-cookie-banner' ); ?></option>
							<option value="dark" <?php selected( $s['theme'], 'dark' ); ?>><?php echo esc_html__( 'Dark', 'getconsentio-cookie-banner' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_accent"><?php echo esc_html__( 'Accent color', 'getconsentio-cookie-banner' ); ?></label></th>
					<td><input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[accent]" id="cs_accent" type="text" value="<?php echo esc_attr( $s['accent'] ); ?>" placeholder="#4f46e5" /></td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Categories', 'getconsentio-cookie-banner' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[analytics]" value="1" <?php checked( $s['analytics'], 1 ); ?> /> <?php echo esc_html__( 'Analytics', 'getconsentio-cookie-banner' ); ?></label><br />
						<label><input type="checkbox" name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[marketing]" value="1" <?php checked( $s['marketing'], 1 ); ?> /> <?php echo esc_html__( 'Marketing', 'getconsentio-cookie-banner' ); ?></label><br />
						<label><input type="checkbox" name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[preferences]" value="1" <?php checked( $s['preferences'], 1 ); ?> /> <?php echo esc_html__( 'Preferences', 'getconsentio-cookie-banner' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Auto-block', 'getconsentio-cookie-banner' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[autoblock]" value="1" <?php checked( $s['autoblock'], 1 ); ?> /> <?php echo esc_html__( 'Automatically block known trackers until consent.', 'getconsentio-cookie-banner' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr />
		<h2><?php echo esc_html__( 'Cookie declaration', 'getconsentio-cookie-banner' ); ?></h2>
		<p><?php echo esc_html__( 'Insert the cookie table into any page or post with the shortcode:', 'getconsentio-cookie-banner' ); ?></p>
		<code>[consentio_cookie_declaration]</code>
	</div>
	<?php
}
