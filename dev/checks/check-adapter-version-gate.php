<?php
/**
 * Regression checks for AdminKit_Integration_Base version gating, paused metadata,
 * centralized maybe_init() lifecycle and wordmark badge/entity stripping.
 */
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$registered_hooks = array();
$current_screen   = (object) array( 'id' => 'toplevel_page_test-host' );

function apply_filters( $hook, $value ) {
	return $value;
}
function add_action( $hook, $callback, $priority = 10 ) {
	global $registered_hooks;
	$registered_hooks[] = array( $hook, $callback, $priority );
}
function add_filter( $hook, $callback, $priority = 10 ) {
	add_action( $hook, $callback, $priority );
}
function get_current_screen() {
	global $current_screen;
	return $current_screen;
}
function wp_strip_all_tags( $text ) {
	return strip_tags( (string) $text );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

require dirname( __DIR__, 2 ) . '/inc/integrations/abstract-integration.php';

class Test_Adapter_Versioned extends AdminKit_Integration_Base {
	public static $active   = true;
	public static $cur      = '2.2.95';
	public static $max      = '2.2.95';
	public static $assets   = 0;
	public static $booted   = 0;

	public static function slug() {
		return 'test-host';
	}
	public static function is_active() {
		return self::$active;
	}
	public static function owns_screen( $screen ) {
		return is_object( $screen ) && 'toplevel_page_test-host' === $screen->id;
	}
	protected static function host_version() {
		return self::$cur;
	}
	protected static function max_tested_host_version() {
		return self::$max;
	}
	public static function register_assets() {
		++self::$assets;
	}
	protected static function boot() {
		++self::$booted;
	}
}

function check_gate( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		throw new RuntimeException( $msg );
	}
}

// 1. Major-only bound ('3', '11') allows any minor/patch in that major and pauses on next major (including pre-release).
Test_Adapter_Versioned::$max = '3';
Test_Adapter_Versioned::$cur = '3.17.0.1';
check_gate( Test_Adapter_Versioned::host_within_tested_range(), 'Major-only gate rejected valid 3.17.0.1' );
check_gate( null === Test_Adapter_Versioned::paused_version_info(), 'In-range adapter reported paused_version_info' );

Test_Adapter_Versioned::$cur = '4.0.0-beta1';
check_gate( ! Test_Adapter_Versioned::host_within_tested_range(), 'Major-only gate allowed 4.0.0-beta1' );
check_gate( array( 'current' => '4.0.0-beta1', 'max' => '3.x' ) === Test_Adapter_Versioned::paused_version_info(), 'Major-only paused_version_info mismatch' );

// 2. Major.minor bound ('2.2.95') allows patch updates (2.2.99) and pauses on untested minor (2.3.0 / 2.9.0).
Test_Adapter_Versioned::$max = '2.2.95';
Test_Adapter_Versioned::$cur = '2.2.99';
check_gate( Test_Adapter_Versioned::host_within_tested_range(), 'Major.minor gate rejected patch update 2.2.99' );

Test_Adapter_Versioned::$cur = '2.9.0';
check_gate( ! Test_Adapter_Versioned::host_within_tested_range(), 'Major.minor gate allowed untested minor 2.9.0' );
check_gate( array( 'current' => '2.9.0', 'max' => '2.2.x' ) === Test_Adapter_Versioned::paused_version_info(), 'Major.minor paused_version_info mismatch' );

// 3. Centralized maybe_init() skips register_assets(), boot(), and wordmark hook when paused.
$registered_hooks            = array();
Test_Adapter_Versioned::$assets = 0;
Test_Adapter_Versioned::$booted = 0;
Test_Adapter_Versioned::maybe_init();
check_gate( 0 === Test_Adapter_Versioned::$assets && 0 === Test_Adapter_Versioned::$booted && empty( $registered_hooks ), 'Paused adapter executed register_assets/boot/hooks' );

// In-range adapter runs all three.
Test_Adapter_Versioned::$cur = '2.2.95';
Test_Adapter_Versioned::maybe_init();
check_gate( 1 === Test_Adapter_Versioned::$assets && 1 === Test_Adapter_Versioned::$booted && 1 === count( $registered_hooks ), 'Active in-range adapter failed maybe_init()' );

// 4. print_menu_wordmark() strips nested count bubbles and decodes HTML entities.
$GLOBALS['menu'] = array(
	array(
		'AT&amp;T &ldquo;Orders&rdquo; <span class="awaiting-mod count-3"><span class="processing-count">3</span></span>',
		'manage_options',
		'test-host',
	),
);
ob_start();
Test_Adapter_Versioned::print_menu_wordmark();
$wordmark_css = ob_get_clean();
check_gate(
	false !== strpos( $wordmark_css, '--ak-wordmark:"AT&T “Orders”"' ) && false === strpos( $wordmark_css, '3' ),
	'Wordmark leaked count bubble or raw HTML entities: ' . $wordmark_css
);

$GLOBALS['menu'][0][2] = 'renamed-host-route';
$GLOBALS['menu'][0][5] = 'toplevel_page_test-host';
ob_start();Test_Adapter_Versioned::print_menu_wordmark();$renamed_wordmark=ob_get_clean();
check_gate(strpos($renamed_wordmark,'AT&T “Orders”')!==false,'Stable menu hook must resolve wordmark after a host rewrites its URL');

echo "OK: adapter version gates (major & major.minor), paused_version_info, maybe_init guard, and wordmark sanitization.\n";

// HappyFiles 1.x must load the real adapter across minor/patch updates, while 2.x pauses.
require dirname( __DIR__, 2 ) . '/inc/integrations/plugins/happyfiles/class-happyfiles.php';
class Test_Happyfiles_Adapter extends AdminKit_Integration_Happyfiles {
	public static $version = '1.9';
	protected static function host_version() {
		return self::$version;
	}
}
check_gate( Test_Happyfiles_Adapter::host_within_tested_range(), 'HappyFiles 1.9 skin unexpectedly paused' );
Test_Happyfiles_Adapter::$version = '1.9.99';
check_gate( Test_Happyfiles_Adapter::host_within_tested_range(), 'HappyFiles 1.9 patch skin unexpectedly paused' );
Test_Happyfiles_Adapter::$version = '1.10.0';
check_gate( Test_Happyfiles_Adapter::host_within_tested_range(), 'HappyFiles 1.10 minor unexpectedly paused' );
Test_Happyfiles_Adapter::$version = '2.0.0';
check_gate( ! Test_Happyfiles_Adapter::host_within_tested_range(), 'Untested HappyFiles major was allowed' );
echo "OK: HappyFiles 1.x adapter version regression.\n";

// FluentSMTP toolbar evolves independently from its legacy settings skin.
class AdminKit_Assets {
	const TOKENS_HANDLE = 'tokens';
	const ELEMENT_PLUS_HANDLE = 'element-plus';
	public static $registered = array();
	public static function register( $asset ) {
		self::$registered[] = $asset;
	}
}
require dirname( __DIR__, 2 ) . '/inc/integrations/plugins/fluent-smtp/class-fluent-smtp.php';
class Test_Fluent_Smtp_Adapter extends AdminKit_Integration_Fluent_Smtp {
	public static $version = '2.4.5';
	public static function is_active() { return true; }
	protected static function host_version() { return self::$version; }
}
foreach ( array( '2.2.95' => 3, '2.3.0' => 2, '2.4.5' => 3, '2.5.0' => 3, '3.0.0' => 0 ) as $version => $count ) {
	Test_Fluent_Smtp_Adapter::$version = $version;
	AdminKit_Assets::$registered = array();
	Test_Fluent_Smtp_Adapter::maybe_init();
	check_gate( count( AdminKit_Assets::$registered ) === $count, 'FluentSMTP asset boundary mismatch: ' . $version );
	foreach ( AdminKit_Assets::$registered as $asset ) {
		if ( false !== strpos( $asset['handle'], '-toolbar-' ) ) {
			check_gate( 'is_admin_bar_showing' === $asset['condition'], 'FluentSMTP toolbar must require a visible admin bar' );
		}
	}
}
echo "OK: FluentSMTP toolbar/settings version boundaries and visible-toolbar condition.\n";

// Embedded ACF fields must be skinned on native screens only when ACF queues them.
$acf_input_enqueued = false;
function wp_style_is( $handle, $state ) {
	global $acf_input_enqueued;
	return 'acf-input' === $handle && 'enqueued' === $state && $acf_input_enqueued;
}
require dirname( __DIR__, 2 ) . '/inc/integrations/plugins/acf/class-acf.php';
$native_taxonomy = (object) array( 'id' => 'edit-collection_fle', 'post_type' => 'ressource' );
check_gate( ! AdminKit_Integration_Acf::owns_screen( $native_taxonomy ), 'Native taxonomy was treated as an ACF settings page' );
check_gate( ! AdminKit_Integration_Acf::owns_input_screen( $native_taxonomy ), 'ACF field styles loaded without native inputs' );
$acf_input_enqueued = true;
check_gate( AdminKit_Integration_Acf::owns_input_screen( $native_taxonomy ), 'Embedded native ACF inputs were not detected' );
echo "OK: ACF embedded-field stylesheet boundary.\n";

// A moved Slim SEO page keeps its adapter, without claiming unrelated screens.
function get_plugin_page_hookname( $slug, $parent ) { return str_replace( '.php', '', $parent ) . '_page_' . $slug; }
require dirname( __DIR__, 2 ) . '/inc/integrations/plugins/slim-seo/class-slim-seo.php';
$GLOBALS['_parent_pages']['slim-seo'] = 'plugins.php';
$current_screen = (object) array( 'id' => 'plugins_page_slim-seo' );
check_gate( AdminKit_Integration_Slim_Seo::owns_screen( $current_screen ), 'Moved Slim SEO page lost its adapter' );
$classes = AdminKit_Integration_Slim_Seo::settings_body_class( 'adminkit plugins_page_slim-seo' );
check_gate( 1 === substr_count( AdminKit_Integration_Slim_Seo::settings_body_class( $classes ), 'settings_page_slim-seo' ), 'Moved native CSS scope missing or repeated' );
$current_screen = (object) array( 'id' => 'plugins_page_other' );
check_gate( ! AdminKit_Integration_Slim_Seo::owns_screen( $current_screen ) && 'adminkit' === AdminKit_Integration_Slim_Seo::settings_body_class( 'adminkit' ), 'Slim SEO adapter leaked to another moved page' );
echo "OK: moved Slim SEO screen and native CSS scope boundaries.\n";

// Builder's legacy bump/offer editors and moved app menus keep their adapter.
require dirname( __DIR__, 2 ) . '/inc/integrations/plugins/funnel-builder/class-funnel-builder.php';
foreach ( array( 'woofunnels_page_bwf', 'plugins_page_bwf', 'edit-wfob_bump', 'wfob_bump', 'wfocu_offer', 'wfacp_checkout' ) as $id ) {
 check_gate( AdminKit_Integration_Funnel_Builder::owns_screen( (object) array( 'id' => $id, 'post_type' => '' ) ), 'FunnelKit screen missed: ' . $id );
}
foreach ( array( 'wfob_bump', 'wfocu_offer' ) as $post_type ) {
 check_gate( AdminKit_Integration_Funnel_Builder::owns_screen( (object) array( 'id' => 'post', 'post_type' => $post_type ) ), 'FunnelKit native editor missed' );
}
foreach ( array( 'dashboard', 'edit-post', 'plugins_page_my-bwf-tools' ) as $id ) {
 check_gate( ! AdminKit_Integration_Funnel_Builder::owns_screen( (object) array( 'id' => $id, 'post_type' => 'post' ) ), 'FunnelKit scope leaked: ' . $id );
}
check_gate( ! AdminKit_Integration_Funnel_Builder::owns_screen( null ), 'Null FunnelKit screen accepted' );
echo "OK: FunnelKit app, legacy editors and unrelated-screen boundaries.\n";

// Native widget stylesheet must not acquire unrelated screens.
check_gate( AdminKit_Integration_Funnel_Builder::owns_dashboard( (object) array( 'id' => 'dashboard' ) ), 'Native FunnelKit widget missed' );
foreach ( array( 'dashboard-network', 'edit-post', 'woofunnels_page_bwf' ) as $id ) {
 check_gate( ! AdminKit_Integration_Funnel_Builder::owns_dashboard( (object) array( 'id' => $id ) ), 'Widget stylesheet escaped dashboard: ' . $id );
}
check_gate( ! AdminKit_Integration_Funnel_Builder::owns_dashboard( null ), 'Null widget screen accepted' );

require dirname(__DIR__, 2).'/inc/integrations/plugins/wp-marketing-automations/class-wp-marketing-automations.php';
class Test_Funnel_Builder_Host extends AdminKit_Integration_Funnel_Builder {
 public static $version='3.17.0.1'; protected static function host_version(){return self::$version;}
}
class Test_Funnel_Automations_Host extends AdminKit_Integration_Wp_Marketing_Automations {
 public static $version='3.8.6.2'; protected static function host_version(){return self::$version;}
}
check_gate(Test_Funnel_Builder_Host::host_within_tested_range()&&Test_Funnel_Automations_Host::host_within_tested_range(),'Installed FunnelKit versions must be supported');
Test_Funnel_Builder_Host::$version='3.19';Test_Funnel_Automations_Host::$version='3.9.0.1';
check_gate(Test_Funnel_Builder_Host::host_within_tested_range()&&Test_Funnel_Automations_Host::host_within_tested_range(),'FunnelKit 3.x minor updates must remain supported');
Test_Funnel_Builder_Host::$version='4.0.0';Test_Funnel_Automations_Host::$version='4.0.0';
check_gate(!Test_Funnel_Builder_Host::host_within_tested_range()&&!Test_Funnel_Automations_Host::host_within_tested_range(),'Untested FunnelKit majors must retain native UI');
foreach(array('plugins_page_bwf','toplevel_page_bwf','woofunnels_page_wffn') as $id){check_gate(AdminKit_Integration_Funnel_Builder::owns_screen((object)array('id'=>$id,'post_type'=>'')),'Moved builder screen lost its adapter: '.$id);}
check_gate(!AdminKit_Integration_Funnel_Builder::owns_screen((object)array('id'=>'plugins','post_type'=>'')),'Builder adapter leaked onto plugin list');
require dirname(__DIR__, 2).'/inc/integrations/plugins/cart-for-woocommerce/class-cart-for-woocommerce.php';
class Test_Funnel_Cart_Host extends AdminKit_Integration_Cart_For_Woocommerce {
 public static $version='1.9.1.2'; protected static function host_version(){return self::$version;}
}
check_gate(Test_Funnel_Cart_Host::host_within_tested_range(),'Installed FunnelKit Cart 1.9.1.2 must be supported');
Test_Funnel_Cart_Host::$version='1.10.0';
check_gate(Test_Funnel_Cart_Host::host_within_tested_range(),'FunnelKit Cart 1.x minor updates must remain supported');
Test_Funnel_Cart_Host::$version='2.0.0';
check_gate(!Test_Funnel_Cart_Host::host_within_tested_range(),'Untested FunnelKit Cart major 2.0.0 must retain native UI');
foreach(array('toplevel_page_fkcart','woofunnels_page_fkcart','plugins_page_fkcart') as $id){check_gate(AdminKit_Integration_Cart_For_Woocommerce::owns_screen((object)array('id'=>$id,'post_type'=>'')),'FunnelKit Cart screen missed: '.$id);}
foreach(array('dashboard','plugins') as $id){check_gate(!AdminKit_Integration_Cart_For_Woocommerce::owns_screen((object)array('id'=>$id,'post_type'=>'')),'FunnelKit Cart adapter leaked: '.$id);}
require dirname(__DIR__, 2).'/inc/integrations/plugins/fluent-toolkit/class-fluent-toolkit.php';
class Test_Fluent_Toolkit_Host extends AdminKit_Integration_Fluent_Toolkit {
 public static $version='2.2.0'; protected static function host_version(){return self::$version;}
}
check_gate(Test_Fluent_Toolkit_Host::host_within_tested_range(),'Installed FluentHub 2.2.0 must be supported');
Test_Fluent_Toolkit_Host::$version='2.3.0';
check_gate(Test_Fluent_Toolkit_Host::host_within_tested_range(),'FluentHub 2.x minor updates must remain supported');
Test_Fluent_Toolkit_Host::$version='3.0.0';
check_gate(!Test_Fluent_Toolkit_Host::host_within_tested_range(),'Untested FluentHub major 3.0.0 must retain native UI');
echo "OK: FunnelKit host ranges, rewritten/moved routes and native fallbacks.\n";

// Fluent Forms dual 6.x legacy / 7.x modern SPA & Editor routing and version gating.
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) { return abs( (int) $maybeint ); }
}
require dirname( __DIR__, 2 ) . '/inc/integrations/plugins/fluentform/class-fluentform.php';
class Test_FluentForm_Host extends AdminKit_Integration_Fluentform {
	public static $version = '6.2.17';
	protected static function host_version() { return self::$version; }
	public static function modern_host() { return static::is_modern_host(); }
}
$ff_screen = (object) array( 'id' => 'toplevel_page_fluent_forms' );
$_GET = array();
check_gate( Test_FluentForm_Host::host_within_tested_range() && ! Test_FluentForm_Host::modern_host(), 'Fluent Forms 6.2.17 must remain in legacy mode' );
check_gate( Test_FluentForm_Host::is_legacy_screen( $ff_screen ) && ! Test_FluentForm_Host::is_modern_spa_screen( $ff_screen ) && ! Test_FluentForm_Host::is_modern_editor_screen( $ff_screen ), 'Fluent Forms 6.2.17 must select legacy stylesheet only' );
Test_FluentForm_Host::$version = '7.0.0';
check_gate( Test_FluentForm_Host::host_within_tested_range() && Test_FluentForm_Host::modern_host(), 'Fluent Forms 7.0.0 must enable modern host mode' );
check_gate( Test_FluentForm_Host::is_modern_spa_screen( $ff_screen ) && ! Test_FluentForm_Host::is_modern_editor_screen( $ff_screen ) && ! Test_FluentForm_Host::is_legacy_screen( $ff_screen ), 'Fluent Forms 7.0.0 list screen must load modern SPA CSS only' );
$_GET = array( 'route' => 'editor', 'form_id' => '1' );
check_gate( Test_FluentForm_Host::is_modern_editor_screen( $ff_screen ) && ! Test_FluentForm_Host::is_modern_spa_screen( $ff_screen ) && ! Test_FluentForm_Host::is_legacy_screen( $ff_screen ), 'Fluent Forms 7.0.0 editor screen must load editor-modern CSS only' );
$_GET = array( 'ff_legacy' => '1' );
check_gate( Test_FluentForm_Host::is_legacy_screen( $ff_screen ) && ! Test_FluentForm_Host::is_modern_spa_screen( $ff_screen ), 'Fluent Forms 7.0.0 ff_legacy=1 must fall back to legacy admin.css' );
$_GET = array();
Test_FluentForm_Host::$version = '8.0.0';
check_gate( ! Test_FluentForm_Host::host_within_tested_range(), 'Untested Fluent Forms 8.0.0 major must pause adapter' );
$apps = Test_FluentForm_Host::enable_fluenthub_dark_mode( array( 'fluent_forms' => array( 'has_dark_mode' => false ), 'fluent-crm' => array( 'has_dark_mode' => true ) ) );
check_gate( true === $apps['fluent_forms']['has_dark_mode'] && true === $apps['fluent-crm']['has_dark_mode'], 'FluentHub dark mode opt-in must enable fluent_forms without altering siblings' );
echo "OK: Fluent Forms 6.x legacy, 7.x modern SPA/Editor, ff_legacy fallback and 8.x pause.\n";
