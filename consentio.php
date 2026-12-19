<?php
/**
 * Plugin Name:       GetConsentio Cookie Banner – GDPR Cookie Consent
 * Plugin URI:        https://getconsentio.com/banner-cookies/wordpress
 * Description:       Cookie banner that works as soon as you activate it: real script blocking, Google Consent Mode v2 and 6 languages. No account needed. Customize it under Settings → GetConsentio.
 * Version:           1.6.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Consentio
 * Author URI:        https://getconsentio.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       getconsentio-cookie-banner
 * Domain Path:       /languages
 *
 * @package Consentio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Acceso directo no permitido.
}

define( 'CONSENTIO_VERSION', '1.6.4' );
define( 'CONSENTIO_SCRIPT_URL', 'https://getconsentio.com/consentio.min.js' );
define( 'CONSENTIO_OPTION', 'consentio_settings' );
define( 'CONSENTIO_SIGNUP_URL', 'https://getconsentio.com/registro?src=wp-plugin' );
define( 'CONSENTIO_CONNECT_URL', 'https://getconsentio.com' );
define( 'CONSENTIO_REVIEW_OPTION', 'consentio_review' );
define( 'CONSENTIO_PLAN_OPTION', 'consentio_plan' );
define( 'CONSENTIO_SCAN_OPTION', 'consentio_scan' );
define( 'CONSENTIO_CONFIG_URL', 'https://getconsentio.com/api/public/banner-config' );
define( 'CONSENTIO_REVIEW_URL', 'https://wordpress.org/support/plugin/getconsentio-cookie-banner/reviews/#new-post' );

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
		'credit'      => 0,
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

/**
 * Carga las traducciones incluidas en /languages.
 */
function consentio_load_textdomain() {
	load_plugin_textdomain( 'getconsentio-cookie-banner', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'consentio_load_textdomain' );

/**
 * Al activar, marca una redirección a la pantalla de ajustes (solo si aún no hay clave).
 */
function consentio_on_activate() {
	$s = consentio_get_settings();
	if ( empty( $s['site_key'] ) ) {
		set_transient( 'consentio_activation_redirect', 1, 60 );
	}
}
register_activation_hook( __FILE__, 'consentio_on_activate' );

/**
 * Redirige a los ajustes tras activar el plugin (no en activaciones masivas ni en multisitio de red).
 */
function consentio_maybe_redirect_after_activation() {
	if ( ! get_transient( 'consentio_activation_redirect' ) ) {
		return;
	}
	delete_transient( 'consentio_activation_redirect' );
	if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	wp_safe_redirect( admin_url( 'options-general.php?page=consentio' ) );
	exit;
}
add_action( 'admin_init', 'consentio_maybe_redirect_after_activation' );

/**
 * Indica si el sitio está conectado a una cuenta de GetConsentio (tiene clave de sitio).
 * Sin cuenta el banner funciona en modo básico: script local, sin peticiones externas.
 *
 * @param array $s Ajustes.
 * @return bool
 */
function consentio_is_connected( $s ) {
	return ! empty( $s['site_key'] );
}

/**
 * Plan de la cuenta conectada: "paid", "free" o "" (sin cuenta o aún sin comprobar).
 * Se guarda lo último que respondió GetConsentio; nunca se consulta al cargar la web pública.
 *
 * @param array $s Ajustes.
 * @return string
 */
function consentio_plan( $s ) {
	if ( ! consentio_is_connected( $s ) ) {
		return '';
	}
	$p = get_option( CONSENTIO_PLAN_OPTION, array() );
	if ( ! is_array( $p ) || empty( $p['key'] ) || $p['key'] !== $s['site_key'] || empty( $p['plan'] ) ) {
		return '';
	}
	return 'paid' === $p['plan'] ? 'paid' : 'free';
}

/**
 * Pregunta a GetConsentio si la cuenta conectada es de pago (sin marca) y lo guarda.
 * Solo se ejecuta en el panel de administración o por cron, y solo si hay cuenta conectada.
 *
 * @param bool $force Consultar aunque el dato sea reciente.
 */
function consentio_refresh_plan( $force = false ) {
	$s = consentio_get_settings();
	if ( ! consentio_is_connected( $s ) ) {
		delete_option( CONSENTIO_PLAN_OPTION );
		return;
	}
	$p = get_option( CONSENTIO_PLAN_OPTION, array() );
	if ( ! $force && is_array( $p ) && isset( $p['key'], $p['checked'] ) && $p['key'] === $s['site_key'] && ( time() - (int) $p['checked'] ) < 12 * HOUR_IN_SECONDS ) {
		return;
	}
	$plan = ( is_array( $p ) && isset( $p['key'], $p['plan'] ) && $p['key'] === $s['site_key'] ) ? $p['plan'] : '';
	$res  = wp_remote_get( add_query_arg( 'siteKey', rawurlencode( $s['site_key'] ), CONSENTIO_CONFIG_URL ), array( 'timeout' => 5 ) );
	if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $data ) && array_key_exists( 'branding', $data ) ) {
			$plan = ( false === $data['branding'] ) ? 'paid' : 'free';
		}
	}
	// Si la consulta falla se conserva el último dato conocido y se reintenta más tarde.
	update_option(
		CONSENTIO_PLAN_OPTION,
		array(
			'key'     => $s['site_key'],
			'plan'    => $plan,
			'checked' => time(),
		),
		true
	);
}
add_action( 'consentio_refresh_plan_event', 'consentio_refresh_plan' );

/**
 * Mantiene el plan al día: al abrir los ajustes del plugin y una vez al día por cron.
 */
function consentio_maybe_refresh_plan() {
	if ( ! wp_next_scheduled( 'consentio_refresh_plan_event' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'consentio_refresh_plan_event' );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo lectura del nombre de la pantalla.
	if ( isset( $_GET['page'] ) && 'consentio' === $_GET['page'] && current_user_can( 'manage_options' ) ) {
		// Recién conectado o recién guardado: se comprueba al momento.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		consentio_refresh_plan( isset( $_GET['consentio_connected'] ) || isset( $_GET['settings-updated'] ) );
	}
}
add_action( 'admin_init', 'consentio_maybe_refresh_plan', 20 );

/**
 * Al desactivar el plugin se retira la tarea programada.
 */
function consentio_on_deactivate() {
	wp_clear_scheduled_hook( 'consentio_refresh_plan_event' );
}
register_deactivation_hook( __FILE__, 'consentio_on_deactivate' );

/**
 * URL de la página de planes en el idioma del usuario.
 *
 * @return string
 */
function consentio_pricing_url() {
	$lang   = substr( (string) get_user_locale(), 0, 2 );
	$prefix = in_array( $lang, array( 'en', 'de', 'fr', 'it', 'pt' ), true ) ? '/' . $lang : '';
	return CONSENTIO_CONNECT_URL . $prefix . '/precios?src=wp-plugin';
}

/**
 * Región legal efectiva. "Automático por país" necesita la API de GetConsentio;
 * sin cuenta se aplica el régimen más estricto (RGPD, opt-in).
 *
 * @param array $s Ajustes.
 * @return string
 */
function consentio_effective_region( $s ) {
	if ( 'auto' === $s['region'] && ! consentio_is_connected( $s ) ) {
		return 'gdpr';
	}
	return $s['region'];
}

/**
 * Indica si el banner debe cargarse en la petición actual.
 * No se carga en el personalizador ni en los editores/vistas previas de constructores de páginas.
 *
 * @return bool
 */
function consentio_should_load() {
	$load = true;
	if ( is_admin() || is_customize_preview() ) {
		$load = false;
	}
	// Elementor (editor y vista previa), Beaver Builder, Divi y Bricks.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['bricks'] ) ) {
		$load = false;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return (bool) apply_filters( 'consentio_should_load', $load );
}

/**
 * URL de la política de cookies: la configurada o, si no hay, la página de privacidad de WordPress.
 *
 * @param array $s Ajustes.
 * @return string
 */
function consentio_policy_url( $s ) {
	if ( ! empty( $s['policy_url'] ) ) {
		return $s['policy_url'];
	}
	$wp_policy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
	return $wp_policy ? $wp_policy : '#';
}

/**
 * Fija Consent Mode v2 en "denied" antes que cualquier otra etiqueta (modo GDPR).
 * El script principal se carga con defer; sin esto, las etiquetas de Google que otros plugins
 * escriben en el <head> podrían ejecutarse antes de que se establezca el valor por defecto.
 */
function consentio_print_consent_default() {
	$s = consentio_get_settings();
	if ( 'gdpr' !== consentio_effective_region( $s ) || ! consentio_should_load() ) {
		return;
	}
	$js = '(function(){window.dataLayer=window.dataLayer||[];function g(){window.dataLayer.push(arguments);}'
		. 'g("consent","default",{ad_storage:"denied",analytics_storage:"denied",ad_user_data:"denied",ad_personalization:"denied",'
		. 'functionality_storage:"denied",personalization_storage:"denied",security_storage:"granted",wait_for_update:500});})();';
	wp_print_inline_script_tag( $js );
}
add_action( 'wp_head', 'consentio_print_consent_default', -1000 );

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
	if ( 'off' === $s['region'] || ! consentio_should_load() || wp_script_is( 'consentio', 'registered' ) ) {
		return; // Banner desactivado, vistas previas del editor, o ya encolado.
	}

	// Con cuenta: script servido por GetConsentio (registro de consentimientos, estadísticas).
	// Sin cuenta: copia incluida en el plugin; no se hace ninguna petición externa.
	$connected = consentio_is_connected( $s );
	$src       = $connected ? CONSENTIO_SCRIPT_URL : plugins_url( 'assets/consentio.min.js', __FILE__ );
	wp_register_script( 'consentio', $src, array(), CONSENTIO_VERSION, false );

	$config = array(
		'company'     => $s['company'],
		'policyUrl'   => consentio_policy_url( $s ),
		'position'    => $s['position'],
		'theme'       => $s['theme'],
		'accentColor' => $s['accent'],
		'locale'      => ( 'geo' === $s['locale'] && ! $connected ) ? 'auto' : $s['locale'],
		'region'      => consentio_effective_region( $s ),
		'categories'  => array(
			'analytics'   => (bool) $s['analytics'],
			'marketing'   => (bool) $s['marketing'],
			'preferences' => (bool) $s['preferences'],
		),
	);
	if ( $connected ) {
		$config['siteKey'] = $s['site_key'];
		if ( 'paid' === consentio_plan( $s ) && empty( $s['credit'] ) ) {
			$config['branding'] = false; // Planes de pago: banner sin marca (salvo que el usuario elija mostrarla).
		}
	} else {
		// Sin cuenta: nunca hay enlace de crédito salvo que el usuario lo active expresamente.
		$config['branding'] = ! empty( $s['credit'] );
	}
	if ( ! empty( $s['autoblock'] ) ) {
		$config['autoBlock'] = true;
	}

	wp_add_inline_script(
		'consentio',
		'window.ConsentioConfig = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
		'before'
	);
	wp_add_inline_script( 'consentio', consentio_wp_consent_api_js( $s ), 'before' );

	wp_enqueue_script( 'consentio' );
}
add_action( 'wp_enqueue_scripts', 'consentio_enqueue_banner', 0 );

/**
 * Con bloqueo automático, imprime el script al principio del <head> (justo tras el
 * valor por defecto de Consent Mode), antes que las etiquetas de otros plugins o del tema.
 */
function consentio_print_banner_early() {
	$s = consentio_get_settings();
	if ( empty( $s['autoblock'] ) ) {
		return;
	}
	consentio_enqueue_banner();
	if ( wp_script_is( 'consentio', 'enqueued' ) ) {
		wp_print_scripts( array( 'consentio' ) );
	}
}
add_action( 'wp_head', 'consentio_print_banner_early', -999 );

/* -------------------------------------------------------------------------
 * Integración con WP Consent API (https://wordpress.org/plugins/wp-consent-api/).
 * Si ese plugin está activo, la elección del visitante se comunica con su
 * estándar para que otros plugins (analítica, anuncios...) la respeten.
 * ---------------------------------------------------------------------- */
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

/**
 * Puente entre el banner y WP Consent API (solo actúa si wp_set_consent existe).
 *
 * @param array $s Ajustes.
 * @return string
 */
function consentio_wp_consent_api_js( $s ) {
	$type = ( 'optout' === consentio_effective_region( $s ) ) ? 'optout' : 'optin';
	return 'window.wp_consent_type=' . wp_json_encode( $type ) . ';'
		. 'try{document.dispatchEvent(new CustomEvent("wp_consent_type_defined"));}catch(e){}'
		. 'window.addEventListener("consentio:change",function(e){'
		. 'if(typeof window.wp_set_consent!=="function"){return;}'
		. 'var s=e.detail||{},v=function(x){return x?"allow":"deny";};'
		. 'window.wp_set_consent("functional","allow");'
		. 'window.wp_set_consent("preferences",v(s.preferences));'
		. 'window.wp_set_consent("statistics",v(s.analytics));'
		. 'window.wp_set_consent("statistics-anonymous",v(s.analytics));'
		. 'window.wp_set_consent("marketing",v(s.marketing));'
		. '});';
}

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
	// Atributos que respetan los optimizadores más usados (Autoptimize, LiteSpeed, WP Rocket,
	// WP-Optimize, SG Optimizer, Cloudflare Rocket Loader, PageSpeed...) para no combinar, retrasar
	// ni minificar este script: el banner debe ejecutarse antes que las etiquetas de seguimiento.
	$skip = ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-noptimize="1" data-cfasync="false" data-pagespeed-no-defer nowprocket';
	$s    = consentio_get_settings();
	// Con bloqueo automático el script no lleva `defer`: debe ejecutarse antes que el resto de la página.
	$defer = empty( $s['autoblock'] ) && false === strpos( $tag, ' defer' ) ? ' defer' : '';
	return str_replace( ' src=', $skip . $defer . ' src=', $tag );
}
add_filter( 'script_loader_tag', 'consentio_script_defer', 10, 2 );

/**
 * Pide a los optimizadores que no combinen, minifiquen ni retrasen el script de Consentio
 * (los que no leen los atributos del tag lo hacen por estos filtros).
 *
 * @param array $list Lista de exclusiones del optimizador.
 * @return array
 */
function consentio_optimizer_exclusions( $list ) {
	if ( is_array( $list ) ) {
		$list[] = 'consentio.min.js';
		$list[] = 'getconsentio-cookie-banner';
		return $list;
	}
	return $list;
}
foreach ( array( 'rocket_exclude_js', 'rocket_exclude_defer_js', 'rocket_delay_js_exclusions', 'litespeed_optm_js_excl', 'litespeed_optm_js_defer_exc', 'wp-optimize-minify-default-exclusions', 'sgo_js_minify_exclude', 'sgo_javascript_combine_excluded_external_paths', 'sgo_js_async_exclude' ) as $consentio_hook ) {
	add_filter( $consentio_hook, 'consentio_optimizer_exclusions' );
}

/**
 * Autoptimize recibe la exclusión como cadena separada por comas.
 *
 * @param string $exclude Exclusiones actuales.
 * @return string
 */
function consentio_autoptimize_exclude( $exclude ) {
	return ( is_string( $exclude ) && '' !== $exclude ? $exclude . ', ' : '' ) . 'consentio.min.js, getconsentio-cookie-banner';
}
add_filter( 'autoptimize_filter_js_exclude', 'consentio_autoptimize_exclude' );
add_filter( 'autoptimize_filter_js_defer_exclude', 'consentio_autoptimize_exclude' );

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
 * Shortcode para un enlace "Configuración de cookies" que reabre el banner:
 *   [consentio_preferences_link text="Cookie settings"]
 * Permite al visitante cambiar o retirar su consentimiento en cualquier momento.
 * ---------------------------------------------------------------------- */

/**
 * Renderiza el enlace y activa el pequeño script de reapertura (una sola vez).
 *
 * @param array $atts Atributos del shortcode.
 * @return string
 */
function consentio_preferences_link_shortcode( $atts ) {
	static $printed = false;
	$atts = shortcode_atts(
		array( 'text' => __( 'Cookie settings', 'getconsentio-cookie-banner' ) ),
		$atts,
		'consentio_preferences_link'
	);
	if ( ! $printed ) {
		$printed = true;
		add_action(
			'wp_footer',
			function () {
				wp_print_inline_script_tag( 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest(".consentio-open");if(a){e.preventDefault();if(window.Consentio&&Consentio.open){Consentio.open();}}});' );
			},
			99
		);
	}
	return '<a href="#" class="consentio-open">' . esc_html( $atts['text'] ) . '</a>';
}
add_shortcode( 'consentio_preferences_link', 'consentio_preferences_link_shortcode' );

/* -------------------------------------------------------------------------
 * "Conectar con GetConsentio": el usuario crea la cuenta o inicia sesión en
 * getconsentio.com y la clave del sitio vuelve a esta pantalla automáticamente.
 * El `state` (aleatorio, de un solo uso, ligado al usuario) evita que un tercero
 * pueda inyectar una clave ajena mediante un enlace manipulado.
 * ---------------------------------------------------------------------- */

/**
 * Nombre del transient que guarda el `state` del usuario actual.
 *
 * @return string
 */
function consentio_state_key() {
	return 'consentio_connect_state_' . get_current_user_id();
}

/**
 * Host normalizado (sin "www.") de una URL.
 *
 * @param string $url URL.
 * @return string
 */
function consentio_host( $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	$host = is_string( $host ) ? strtolower( $host ) : '';
	return preg_replace( '/^www\./', '', $host );
}

/**
 * URL para iniciar la conexión, o cadena vacía si no se puede usar (p. ej. entorno local
 * o administración en otro dominio); en ese caso queda el pegado manual de la clave.
 *
 * @return string
 */
function consentio_connect_url() {
	$home_host  = consentio_host( home_url( '/' ) );
	$admin_url  = admin_url( 'options-general.php?page=consentio' );
	if ( '' === $home_host || 'https' !== wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) || false === strpos( $home_host, '.' ) || consentio_host( $admin_url ) !== $home_host ) {
		return '';
	}
	$state = get_transient( consentio_state_key() );
	if ( ! is_string( $state ) || ! preg_match( '/^[a-f0-9]{32}$/', $state ) ) {
		$state = bin2hex( random_bytes( 16 ) );
		set_transient( consentio_state_key(), $state, 30 * MINUTE_IN_SECONDS );
	}
	$lang   = substr( (string) get_user_locale(), 0, 2 );
	$prefix = in_array( $lang, array( 'en', 'de', 'fr', 'it', 'pt' ), true ) ? '/' . $lang : '';
	return add_query_arg(
		array(
			'domain' => rawurlencode( $home_host ),
			'return' => rawurlencode( $admin_url ),
			'state'  => rawurlencode( $state ),
		),
		CONSENTIO_CONNECT_URL . $prefix . '/conectar'
	);
}

/**
 * Recibe la clave que devuelve getconsentio.com, la valida y la guarda.
 */
function consentio_handle_connect_return() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- el `state` aleatorio y de un solo uso cumple la función de nonce.
	if ( ! isset( $_GET['page'], $_GET['consentio_key'], $_GET['consentio_state'] ) || 'consentio' !== $_GET['page'] ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$key      = sanitize_text_field( wp_unslash( $_GET['consentio_key'] ) );
	$received = sanitize_text_field( wp_unslash( $_GET['consentio_state'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$expected = get_transient( consentio_state_key() );
	$valid    = is_string( $expected ) && '' !== $expected && hash_equals( $expected, $received ) && preg_match( '/^cs_[A-Za-z0-9]{16,64}$/', $key );

	delete_transient( consentio_state_key() ); // De un solo uso.
	$target = admin_url( 'options-general.php?page=consentio' );
	if ( $valid ) {
		$s             = consentio_get_settings();
		$s['site_key'] = $key;
		update_option( CONSENTIO_OPTION, $s );
		$target = add_query_arg( 'consentio_connected', '1', $target );
	} else {
		$target = add_query_arg( 'consentio_connect_error', '1', $target );
	}
	wp_safe_redirect( $target );
	exit;
}
add_action( 'admin_init', 'consentio_handle_connect_return' );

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

	$key = isset( $input['site_key'] ) ? trim( sanitize_text_field( $input['site_key'] ) ) : '';
	if ( '' !== $key && ! preg_match( '/^cs_[A-Za-z0-9]{16,64}$/', $key ) ) {
		add_settings_error(
			CONSENTIO_OPTION,
			'consentio_invalid_key',
			__( 'That does not look like a valid site key. It starts with cs_ followed by letters and numbers. Copy it again from your GetConsentio dashboard.', 'getconsentio-cookie-banner' ),
			'error'
		);
		$previous = get_option( CONSENTIO_OPTION, array() );
		$key      = ( is_array( $previous ) && ! empty( $previous['site_key'] ) ) ? $previous['site_key'] : '';
	}
	$out['site_key']    = $key;
	$out['company']     = isset( $input['company'] ) ? sanitize_text_field( $input['company'] ) : $d['company'];
	$out['policy_url']  = isset( $input['policy_url'] ) ? esc_url_raw( $input['policy_url'] ) : '';

	$out['position']    = ( isset( $input['position'] ) && in_array( $input['position'], array( 'center', 'bottom' ), true ) ) ? $input['position'] : $d['position'];
	$out['theme']       = ( isset( $input['theme'] ) && in_array( $input['theme'], array( 'light', 'dark' ), true ) ) ? $input['theme'] : $d['theme'];

	$accent             = isset( $input['accent'] ) ? sanitize_hex_color( $input['accent'] ) : '';
	if ( $accent && 4 === strlen( $accent ) ) {
		$accent = '#' . $accent[1] . $accent[1] . $accent[2] . $accent[2] . $accent[3] . $accent[3];
	}
	$out['accent']      = $accent ? $accent : $d['accent'];

	$locales            = array( 'auto', 'geo', 'es', 'en', 'fr', 'de', 'it', 'pt' );
	$out['locale']      = ( isset( $input['locale'] ) && in_array( $input['locale'], $locales, true ) ) ? $input['locale'] : $d['locale'];

	$regions            = array( 'gdpr', 'optout', 'auto', 'off' );
	$out['region']      = ( isset( $input['region'] ) && in_array( $input['region'], $regions, true ) ) ? $input['region'] : $d['region'];

	$out['autoblock']   = ! empty( $input['autoblock'] ) ? 1 : 0;
	$out['credit']      = ! empty( $input['credit'] ) ? 1 : 0;
	$out['analytics']   = ! empty( $input['analytics'] ) ? 1 : 0;
	$out['marketing']   = ! empty( $input['marketing'] ) ? 1 : 0;
	$out['preferences'] = ! empty( $input['preferences'] ) ? 1 : 0;

	return $out;
}

/**
 * Estado del aviso de reseña: desde cuándo está activo el banner y qué eligió el usuario.
 *
 * @return array
 */
function consentio_review_state() {
	$r = get_option( CONSENTIO_REVIEW_OPTION, array() );
	return wp_parse_args( is_array( $r ) ? $r : array(), array( 'since' => 0, 'snooze' => 0, 'done' => 0 ) );
}

/**
 * Indica si toca mostrar el aviso de reseña: banner activo desde hace 14 días,
 * no descartado ni pospuesto. La primera vez que hay clave solo anota la fecha.
 *
 * @return bool
 */
function consentio_review_due() {
	$s = consentio_get_settings();
	if ( 'off' === $s['region'] ) {
		return false;
	}
	$r = consentio_review_state();
	if ( empty( $r['since'] ) ) {
		$r['since'] = time();
		update_option( CONSENTIO_REVIEW_OPTION, $r, false );
		return false;
	}
	if ( ! empty( $r['done'] ) || (int) $r['snooze'] > time() ) {
		return false;
	}
	return ( time() - (int) $r['since'] ) >= 14 * DAY_IN_SECONDS;
}

/**
 * Aviso discreto y descartable pidiendo una reseña (solo administradores, solo en
 * la lista de plugins y en los ajustes del plugin).
 */
function consentio_review_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_consentio' ), true ) ) {
		return;
	}
	if ( ! consentio_review_due() ) {
		return;
	}
	$base = admin_url( 'admin-post.php?action=consentio_review' );
	$link = function ( $choice ) use ( $base ) {
		return wp_nonce_url( add_query_arg( 'choice', $choice, $base ), 'consentio_review' );
	};
	?>
	<div class="notice notice-info">
		<p>
			<strong><?php echo esc_html__( 'Is GetConsentio working well for you?', 'getconsentio-cookie-banner' ); ?></strong>
			<?php echo esc_html__( 'Your cookie banner has been running for a couple of weeks. An honest review on WordPress.org takes two minutes and helps other site owners find it.', 'getconsentio-cookie-banner' ); ?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( $link( 'rate' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Leave a review', 'getconsentio-cookie-banner' ); ?></a>
			<a class="button" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php echo esc_html__( 'Maybe later', 'getconsentio-cookie-banner' ); ?></a>
			<a href="<?php echo esc_url( $link( 'never' ) ); ?>" style="margin-left:8px"><?php echo esc_html__( "Don't show again", 'getconsentio-cookie-banner' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'consentio_review_notice' );

/**
 * Guarda la elección del aviso de reseña y redirige (a WordPress.org o de vuelta).
 */
function consentio_handle_review_choice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'getconsentio-cookie-banner' ), 403 );
	}
	check_admin_referer( 'consentio_review' );
	$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
	$r      = consentio_review_state();
	if ( 'later' === $choice ) {
		$r['snooze'] = time() + 30 * DAY_IN_SECONDS;
	} elseif ( 'rate' === $choice || 'never' === $choice ) {
		$r['done'] = time();
	}
	update_option( CONSENTIO_REVIEW_OPTION, $r, false );
	if ( 'rate' === $choice ) {
		wp_redirect( CONSENTIO_REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- destino fijo en WordPress.org.
		exit;
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url( 'options-general.php?page=consentio' ) );
	exit;
}
add_action( 'admin_post_consentio_review', 'consentio_handle_review_choice' );

/* -------------------------------------------------------------------------
 * Escáner: busca en la portada servicios conocidos que ponen cookies.
 * La petición se hace al propio sitio; no se envía nada a terceros.
 * ---------------------------------------------------------------------- */

/**
 * Servicios reconocidos: nombre, categoría y patrón (los mismos que bloquea el banner).
 *
 * @return array
 */
function consentio_known_services() {
	return array(
		array( 'Google Analytics', 'analytics', '#google-analytics\.com|googletagmanager\.com/gtag|analytics\.google\.com#i' ),
		array( 'Google Tag Manager', 'analytics', '#googletagmanager\.com/gtm|googletagmanager\.com/ns\.html#i' ),
		array( 'Meta (Facebook) Pixel', 'marketing', '#connect\.facebook\.net|facebook\.com/tr#i' ),
		array( 'Google Ads / AdSense', 'marketing', '#googlesyndication\.com|doubleclick\.net|googleadservices\.com#i' ),
		array( 'TikTok Pixel', 'marketing', '#analytics\.tiktok\.com|tiktok\.com/i18n/pixel#i' ),
		array( 'LinkedIn Insight', 'marketing', '#snap\.licdn\.com|ads\.linkedin\.com#i' ),
		array( 'X (Twitter) Ads', 'marketing', '#static\.ads-twitter\.com|analytics\.twitter\.com#i' ),
		array( 'Hotjar', 'analytics', '#static\.hotjar\.com|script\.hotjar\.com#i' ),
		array( 'Microsoft Clarity', 'analytics', '#clarity\.ms#i' ),
		array( 'Mixpanel', 'analytics', '#cdn\.mxpnl\.com|mixpanel#i' ),
		array( 'HubSpot', 'marketing', '#js\.hs-scripts\.com|js\.hsforms\.net|hs-analytics\.net#i' ),
		array( 'Microsoft Advertising', 'marketing', '#bat\.bing\.com#i' ),
		array( 'Intercom', 'preferences', '#widget\.intercom\.io|js\.intercomcdn\.com#i' ),
		array( 'YouTube / Vimeo', 'preferences', '#player\.vimeo\.com|youtube\.com/(embed|iframe_api)|youtube-nocookie\.com#i' ),
	);
}

/**
 * Categoría de un script según su URL, o '' si no es un servicio conocido.
 *
 * @param string $src URL del script.
 * @return string
 */
function consentio_service_category( $src ) {
	foreach ( consentio_known_services() as $svc ) {
		if ( preg_match( $svc[2], $src ) ) {
			return $svc[1];
		}
	}
	return '';
}

/**
 * Marca los <script src> de servicios conocidos como bloqueados
 * (type="text/plain" data-consentio="categoría"): el navegador no los descarga
 * ni ejecuta, y el banner los activa cuando el visitante acepta esa categoría.
 *
 * @param string $html HTML de la página.
 * @return string
 */
function consentio_block_markup( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, '<script' ) || false === stripos( $html, '</html>' ) ) {
		return $html;
	}
	$out = preg_replace_callback(
		'#<script\b([^>]*)>#i',
		function ( $m ) {
			$attrs = $m[1];
			if ( false !== stripos( $attrs, 'data-consentio' ) || ! preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#i', $attrs, $sm ) ) {
				return $m[0];
			}
			if ( preg_match( '#\stype\s*=\s*(["\'])(.*?)\1#i', $attrs, $tm ) ) {
				if ( ! in_array( strtolower( trim( $tm[2] ) ), array( '', 'text/javascript', 'application/javascript' ), true ) ) {
					return $m[0]; // Módulos, JSON, plantillas... no se tocan.
				}
				$attrs = str_replace( $tm[0], '', $attrs );
			}
			$cat = consentio_service_category( html_entity_decode( $sm[2], ENT_QUOTES ) );
			if ( '' === $cat ) {
				return $m[0];
			}
			return '<script type="text/plain" data-consentio="' . esc_attr( $cat ) . '"' . $attrs . '>';
		},
		$html
	);
	return is_string( $out ) ? $out : $html;
}

/**
 * Con bloqueo automático, procesa el HTML de las páginas públicas antes de enviarlo.
 */
function consentio_start_blocking_buffer() {
	$s = consentio_get_settings();
	if ( empty( $s['autoblock'] ) || 'off' === $s['region'] || ! consentio_should_load() ) {
		return;
	}
	if ( is_feed() || is_robots() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	ob_start( 'consentio_block_markup' );
}
add_action( 'template_redirect', 'consentio_start_blocking_buffer', 0 );

/**
 * Devuelve los servicios encontrados en un HTML.
 *
 * @param string $html HTML de la página.
 * @return array Lista de [ nombre, categoría ].
 */
function consentio_scan_html( $html ) {
	$found = array();
	foreach ( consentio_known_services() as $svc ) {
		if ( preg_match( $svc[2], $html ) ) {
			$found[] = array( $svc[0], $svc[1] );
		}
	}
	return $found;
}

/**
 * Acciones del escáner: analizar la portada o activar el bloqueo automático.
 */
function consentio_handle_scan() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'getconsentio-cookie-banner' ), 403 );
	}
	check_admin_referer( 'consentio_scan' );
	$do = isset( $_POST['consentio_do'] ) ? sanitize_key( wp_unslash( $_POST['consentio_do'] ) ) : 'scan';
	if ( 'block' === $do ) {
		$saved = get_option( CONSENTIO_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$saved['autoblock'] = 1;
		update_option( CONSENTIO_OPTION, wp_parse_args( $saved, consentio_defaults() ) );
	} else {
		$res = wp_remote_get(
			add_query_arg( 'consentio_scan', time(), home_url( '/' ) ),
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'cookies'     => array(),
			)
		);
		$out = array(
			'time'  => time(),
			'ok'    => false,
			'found' => array(),
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$out['ok']    = true;
			$out['found'] = consentio_scan_html( (string) wp_remote_retrieve_body( $res ) );
		}
		update_option( CONSENTIO_SCAN_OPTION, $out, false );
	}
	wp_safe_redirect( admin_url( 'options-general.php?page=consentio&consentio_scanned=1' ) );
	exit;
}
add_action( 'admin_post_consentio_scan', 'consentio_handle_scan' );

/**
 * Bloque del escáner en la pantalla de ajustes.
 *
 * @param array $s Ajustes.
 */
function consentio_render_scan_box( $s ) {
	$scan   = get_option( CONSENTIO_SCAN_OPTION, array() );
	$labels = array(
		'analytics'   => __( 'Analytics', 'getconsentio-cookie-banner' ),
		'marketing'   => __( 'Marketing', 'getconsentio-cookie-banner' ),
		'preferences' => __( 'Preferences', 'getconsentio-cookie-banner' ),
	);
	?>
	<div class="card" style="max-width:none;margin:16px 0">
		<h2 class="title"><?php echo esc_html__( 'Which services on my site set cookies?', 'getconsentio-cookie-banner' ); ?></h2>
		<?php if ( is_array( $scan ) && ! empty( $scan['time'] ) ) : ?>
			<?php if ( empty( $scan['ok'] ) ) : ?>
				<p><?php echo esc_html__( 'We could not read your home page. Check that the site is public and try again.', 'getconsentio-cookie-banner' ); ?></p>
			<?php elseif ( empty( $scan['found'] ) ) : ?>
				<p><?php echo esc_html__( 'No known tracking services were found on your home page.', 'getconsentio-cookie-banner' ); ?></p>
			<?php else : ?>
				<p><?php echo esc_html__( 'Found on your home page:', 'getconsentio-cookie-banner' ); ?></p>
				<ul style="list-style:disc;margin-left:20px">
					<?php foreach ( $scan['found'] as $f ) : ?>
						<li><strong><?php echo esc_html( $f[0] ); ?></strong> &mdash; <?php echo esc_html( isset( $labels[ $f[1] ] ) ? $labels[ $f[1] ] : $f[1] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( empty( $s['autoblock'] ) ) : ?>
					<p><strong><?php echo esc_html__( 'These services can set cookies before the visitor chooses.', 'getconsentio-cookie-banner' ); ?></strong> <?php echo esc_html__( 'Auto-block holds them back until the visitor accepts their category.', 'getconsentio-cookie-banner' ); ?></p>
				<?php else : ?>
					<p><?php echo esc_html__( 'Auto-block is on: these services wait until the visitor accepts their category.', 'getconsentio-cookie-banner' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<p class="description">
				<?php
				/* translators: %s: date and time of the last scan. */
				echo esc_html( sprintf( __( 'Last scan: %s. Only the home page and well-known services are checked; tags loaded inside Google Tag Manager are not visible here.', 'getconsentio-cookie-banner' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $scan['time'] ) ) );
				?>
			</p>
		<?php else : ?>
			<p><?php echo esc_html__( 'Check your home page for well-known analytics and advertising services. Nothing is sent to third parties.', 'getconsentio-cookie-banner' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:12px">
			<input type="hidden" name="action" value="consentio_scan" />
			<?php wp_nonce_field( 'consentio_scan' ); ?>
			<?php if ( is_array( $scan ) && ! empty( $scan['found'] ) && empty( $s['autoblock'] ) ) : ?>
				<button type="submit" name="consentio_do" value="block" class="button button-primary"><?php echo esc_html__( 'Block them until consent', 'getconsentio-cookie-banner' ); ?></button>
			<?php endif; ?>
			<button type="submit" name="consentio_do" value="scan" class="button"><?php echo esc_html__( 'Scan my home page', 'getconsentio-cookie-banner' ); ?></button>
		</form>
	</div>
	<?php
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
	if ( 'free' === consentio_plan( consentio_get_settings() ) ) {
		$links[] = '<a href="' . esc_url( consentio_pricing_url() ) . '" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Upgrade to Pro', 'getconsentio-cookie-banner' ) . '</a>';
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'consentio_action_links' );

/**
 * Enlace "Rate" junto a la versión y el autor en la lista de plugins.
 * Es un enlace normal, igual para todos: no se filtra por satisfacción.
 *
 * @param array  $meta Enlaces meta del plugin.
 * @param string $file Fichero principal del plugin.
 * @return array
 */
function consentio_row_meta( $meta, $file ) {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $meta;
	}
	$meta[] = '<a href="' . esc_url( CONSENTIO_REVIEW_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Rate this plugin', 'getconsentio-cookie-banner' ) . ' &#9733;</a>';
	return $meta;
}
add_filter( 'plugin_row_meta', 'consentio_row_meta', 10, 2 );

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
		</p>

		<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended ?>
		<?php if ( isset( $_GET['consentio_connected'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Connected! Your site key was saved and the banner is now active.', 'getconsentio-cookie-banner' ); ?></p></div>
		<?php elseif ( isset( $_GET['consentio_connect_error'] ) ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php echo esc_html__( 'The connection could not be verified. Please try again or paste your site key manually.', 'getconsentio-cookie-banner' ); ?></p></div>
		<?php endif; ?>
		<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

		<?php if ( 'off' === $s['region'] ) : ?>
			<div class="notice notice-warning inline">
				<p><strong><?php echo esc_html__( 'The banner is turned off.', 'getconsentio-cookie-banner' ); ?></strong> <?php echo esc_html__( 'Choose a legal region below to show it again.', 'getconsentio-cookie-banner' ); ?></p>
			</div>
		<?php elseif ( ! consentio_is_connected( $s ) ) : ?>
			<?php $connect_url = consentio_connect_url(); ?>
			<div class="notice notice-success inline">
				<p>
					<strong><?php echo esc_html__( 'Your banner is already active.', 'getconsentio-cookie-banner' ); ?></strong>
					<?php echo esc_html__( 'It works without an account: nothing is sent to external servers and each choice is stored in the visitor\'s browser.', 'getconsentio-cookie-banner' ); ?>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'View my site', 'getconsentio-cookie-banner' ); ?></a>
				</p>
			</div>
			<div class="notice notice-info inline">
				<p><strong><?php echo esc_html__( 'Optional: connect a free GetConsentio account', 'getconsentio-cookie-banner' ); ?></strong></p>
				<p><?php echo esc_html__( 'It adds a record of every consent (the proof GDPR asks you to keep), statistics, the automatic cookie declaration and rules by visitor country.', 'getconsentio-cookie-banner' ); ?></p>
				<?php if ( $connect_url ) : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( $connect_url ); ?>"><?php echo esc_html__( 'Connect with GetConsentio', 'getconsentio-cookie-banner' ); ?></a></p>
				<?php endif; ?>
				<p class="description">
					<?php echo esc_html__( 'Prefer to do it by hand?', 'getconsentio-cookie-banner' ); ?>
					<a href="<?php echo esc_url( CONSENTIO_SIGNUP_URL ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Create your free GetConsentio account (about one minute)', 'getconsentio-cookie-banner' ); ?></a>
					<?php echo esc_html__( 'and paste your site key below.', 'getconsentio-cookie-banner' ); ?>
				</p>
			</div>
			<div class="notice notice-info inline">
				<p><strong><?php echo esc_html__( 'Running a business or several websites?', 'getconsentio-cookie-banner' ); ?></strong></p>
				<ul style="list-style:disc;margin-left:20px">
					<li><?php echo esc_html__( 'Pro (9 € a month or 90 € a year): downloadable proof of every consent (CSV and JSON), a PDF compliance report and up to 3 websites.', 'getconsentio-cookie-banner' ); ?></li>
					<li><?php echo esc_html__( 'Agency (29 € a month or 290 € a year): up to 25 websites and 10 team seats, for freelancers and agencies.', 'getconsentio-cookie-banner' ); ?></li>
				</ul>
				<p>
					<a class="button" href="<?php echo esc_url( consentio_pricing_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'See plans', 'getconsentio-cookie-banner' ); ?></a>
					<span class="description" style="margin-left:8px"><?php echo esc_html__( 'Prices include VAT. No contract, cancel whenever you want.', 'getconsentio-cookie-banner' ); ?></span>
				</p>
			</div>
		<?php else : ?>
			<div class="notice notice-success inline">
				<p>
					<strong><?php echo esc_html__( 'Banner active.', 'getconsentio-cookie-banner' ); ?></strong>
					<?php echo esc_html__( 'Open your site in a private window to check it.', 'getconsentio-cookie-banner' ); ?>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'View my site', 'getconsentio-cookie-banner' ); ?></a>
					&middot;
					<a href="https://getconsentio.com/panel" target="_blank" rel="noopener"><?php echo esc_html__( 'Open my dashboard', 'getconsentio-cookie-banner' ); ?></a>
				</p>
			</div>
			<?php $plan = consentio_plan( $s ); ?>
			<?php if ( 'free' === $plan ) : ?>
				<div class="notice notice-info inline">
					<p><strong><?php echo esc_html__( 'Running a business site? Go Pro for 9 € a month', 'getconsentio-cookie-banner' ); ?></strong></p>
					<ul style="list-style:disc;margin-left:20px">
						<li><?php echo esc_html__( 'Remove the "Powered by Consentio" line your visitors see on the banner, and add your own logo.', 'getconsentio-cookie-banner' ); ?></li>
						<li><?php echo esc_html__( 'Download a PDF compliance report and a legal pack to hand to clients, auditors or authorities.', 'getconsentio-cookie-banner' ); ?></li>
						<li><?php echo esc_html__( 'Use it on up to 3 websites for the same price, with no traffic limits.', 'getconsentio-cookie-banner' ); ?></li>
						<li><?php echo esc_html__( 'Managing client sites? Agency covers up to 25 websites for 29 € a month or 290 € a year.', 'getconsentio-cookie-banner' ); ?></li>
					</ul>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( consentio_pricing_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'See Pro plans', 'getconsentio-cookie-banner' ); ?></a>
						<span class="description" style="margin-left:8px"><?php echo esc_html__( '9 € a month or 90 € a year. No contract, cancel whenever you want.', 'getconsentio-cookie-banner' ); ?></span>
					</p>
				</div>
			<?php elseif ( 'paid' === $plan ) : ?>
				<p class="description"><?php echo esc_html__( 'Paid plan active: your banner is shown without GetConsentio branding.', 'getconsentio-cookie-banner' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>

		<?php consentio_render_scan_box( $s ); ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'consentio_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cs_site_key"><?php echo esc_html__( 'Site key', 'getconsentio-cookie-banner' ); ?></label></th>
					<td>
						<input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constante ya escapada arriba. ?>[site_key]" id="cs_site_key" type="text" class="regular-text" value="<?php echo esc_attr( $s['site_key'] ); ?>" placeholder="cs_xxxxxxxx" />
						<p class="description"><?php echo esc_html__( 'Optional. Your site key from getconsentio.com (starts with cs_).', 'getconsentio-cookie-banner' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_company"><?php echo esc_html__( 'Company name', 'getconsentio-cookie-banner' ); ?></label></th>
					<td><input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[company]" id="cs_company" type="text" class="regular-text" value="<?php echo esc_attr( $s['company'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="cs_policy_url"><?php echo esc_html__( 'Cookie policy URL', 'getconsentio-cookie-banner' ); ?></label></th>
					<td><input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[policy_url]" id="cs_policy_url" type="url" class="regular-text" value="<?php echo esc_attr( $s['policy_url'] ); ?>" placeholder="<?php echo esc_attr( function_exists( 'get_privacy_policy_url' ) && get_privacy_policy_url() ? get_privacy_policy_url() : 'https://yoursite.com/cookies' ); ?>" />
						<p class="description"><?php echo esc_html__( 'Leave empty to use your WordPress privacy policy page.', 'getconsentio-cookie-banner' ); ?></p></td>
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
						<?php if ( ! consentio_is_connected( $s ) ) : ?>
							<p class="description"><?php echo esc_html__( '"Automatic by country" needs a connected account; without one, GDPR (opt-in) is applied to everyone.', 'getconsentio-cookie-banner' ); ?></p>
						<?php endif; ?>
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
					<td><input name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[accent]" id="cs_accent" type="color" value="<?php echo esc_attr( $s['accent'] ); ?>" /></td>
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
				<tr>
					<th scope="row"><?php echo esc_html__( 'Credit', 'getconsentio-cookie-banner' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[credit]" value="1" <?php checked( $s['credit'], 1 ); ?> /> <?php echo esc_html__( 'Show a small "Powered by Consentio" link in the banner.', 'getconsentio-cookie-banner' ); ?></label>
						<p class="description"><?php echo esc_html__( 'Optional and off by default. Nothing is shown unless you tick this.', 'getconsentio-cookie-banner' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr />
		<h2><?php echo esc_html__( 'Cookie declaration', 'getconsentio-cookie-banner' ); ?></h2>
		<p><?php echo esc_html__( 'Insert the cookie table into any page or post with the shortcode:', 'getconsentio-cookie-banner' ); ?></p>
		<code>[consentio_cookie_declaration]</code>

		<h2><?php echo esc_html__( 'Cookie settings link', 'getconsentio-cookie-banner' ); ?></h2>
		<p><?php echo esc_html__( 'Add a link, for example in your footer, so visitors can change or withdraw their consent at any time:', 'getconsentio-cookie-banner' ); ?></p>
		<code>[consentio_preferences_link]</code>
	</div>
	<?php
}
