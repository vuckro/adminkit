<?php
/**
 * Fluent Forms integration — covers both the modern Vue 3 + Element Plus admin
 * introduced in 7.0.0 (`modern.css`, `editor-modern.css`, `tinymce.css`) and
 * the legacy Vue 2 + Element UI admin (`admin.css` for 6.x and `?ff_legacy=1`
 * / legacy sub-routes in 7.x), plus the dashboard widget & Gutenberg inspector.
 *
 * @package AdminKit
 */

defined( 'ABSPATH' ) || exit;

class AdminKit_Integration_Fluentform extends AdminKit_Integration_Base {

	/** @return string */
	public static function slug() {
		return 'fluentform';
	}

	/** @return string */
	public static function label() {
		return 'Fluent Forms';
	}

	/** @return string[] */
	public static function host_files() {
		return array( 'fluentform/fluentform.php', 'fluentformpro/fluentformpro.php' );
	}

	/** @return string */
	protected static function wordmark_menu_slug() {
		return 'fluent_forms';
	}

	/** @return bool */
	public static function is_active() {
		return defined( 'FLUENTFORM_VERSION' );
	}

	/** @return string|null */
	protected static function host_version() {
		return defined( 'FLUENTFORM_VERSION' ) ? FLUENTFORM_VERSION : null;
	}

	/** @return string|null */
	protected static function max_tested_host_version() {
		return '7';
	}

	/**
	 * Whether the installed host ships the 7.0+ modern admin SPA & editor skin.
	 *
	 * @return bool
	 */
	protected static function is_modern_host() {
		$version = static::host_version();
		return null !== $version && version_compare( ltrim( trim( (string) $version ), 'vV' ), '7.0.0-alpha', '>=' );
	}

	/**
	 * @param \WP_Screen|null $screen Screen object.
	 * @return bool
	 */
	public static function owns_screen( $screen ) {
		return $screen && false !== strpos( $screen->id, 'fluent_forms' );
	}

	/**
	 * True when the current request is the 7.0+ modern form editor (`route=editor`).
	 *
	 * @param \WP_Screen|null $screen Screen object.
	 * @return bool
	 */
	public static function is_modern_editor_screen( $screen ) {
		if ( ! self::owns_screen( $screen ) || ! static::is_modern_host() ) {
			return false;
		}
		if ( class_exists( '\FluentForm\App\Services\ModernAdmin\ModernAdmin' ) ) {
			if ( ! \FluentForm\App\Services\ModernAdmin\ModernAdmin::isActive() ) {
				return false;
			}
		}
		$route   = isset( $_GET['route'] ) ? sanitize_key( wp_unslash( $_GET['route'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'editor' === $route && $form_id > 0;
	}

	/**
	 * True when the current request mounts the 7.0+ Vue 3 modern admin SPA.
	 *
	 * @param \WP_Screen|null $screen Screen object.
	 * @return bool
	 */
	public static function is_modern_spa_screen( $screen ) {
		if ( ! self::owns_screen( $screen ) || ! static::is_modern_host() ) {
			return false;
		}
		if ( class_exists( '\FluentForm\App\Services\ModernAdmin\ModernAdmin' ) ) {
			return \FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernScreen();
		}
		if ( self::is_modern_editor_screen( $screen ) ) {
			return false;
		}
		$legacy = isset( $_GET['ff_legacy'] ) ? sanitize_text_field( wp_unslash( $_GET['ff_legacy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return '1' !== $legacy;
	}

	/**
	 * True when the current screen renders the legacy Vue 2 + Element UI layout
	 * (all 6.x screens, or 7.x fallback screens like `?ff_legacy=1`, legacy add-on
	 * tabs, and non-modern per-form settings sub-routes).
	 *
	 * @param \WP_Screen|null $screen Screen object.
	 * @return bool
	 */
	public static function is_legacy_screen( $screen ) {
		if ( ! self::owns_screen( $screen ) ) {
			return false;
		}
		if ( ! static::is_modern_host() ) {
			return true;
		}
		return ! self::is_modern_spa_screen( $screen ) && ! self::is_modern_editor_screen( $screen );
	}

	/** @return void */
	public static function register_assets() {
		AdminKit_Assets::register( array(
			'handle'    => 'adminkit-fluentform-dashboard',
			'src'       => 'inc/integrations/plugins/fluentform/css/dashboard.css',
			'deps'      => array( AdminKit_Assets::TOKENS_HANDLE ),
			'context'   => 'admin',
			'condition' => static function ( $screen ) { return $screen && 'dashboard' === $screen->id; },
		) );
		AdminKit_Assets::register( array(
			'handle'  => 'adminkit-fluentform-editor',
			'src'     => 'inc/integrations/plugins/fluentform/css/editor.css',
			'deps'    => array( AdminKit_Assets::TOKENS_HANDLE ),
			'context' => 'editor',
		) );
		if ( static::is_modern_host() ) {
			AdminKit_Assets::register( array(
				'handle'    => 'adminkit-fluentform-modern',
				'src'       => 'inc/integrations/plugins/fluentform/css/modern.css',
				'deps'      => array( AdminKit_Assets::TOKENS_HANDLE, AdminKit_Assets::ELEMENT_PLUS_HANDLE ),
				'context'   => 'admin',
				'condition' => array( __CLASS__, 'is_modern_spa_screen' ),
			) );
			AdminKit_Assets::register( array(
				'handle'    => 'adminkit-fluentform-editor-modern',
				'src'       => 'inc/integrations/plugins/fluentform/css/editor-modern.css',
				'deps'      => array( AdminKit_Assets::TOKENS_HANDLE ),
				'context'   => 'admin',
				'condition' => array( __CLASS__, 'is_modern_editor_screen' ),
			) );
			AdminKit_Assets::register( array(
				'handle'    => 'adminkit-fluentform-admin',
				'src'       => 'inc/integrations/plugins/fluentform/css/admin.css',
				'deps'      => array( AdminKit_Assets::TOKENS_HANDLE ),
				'context'   => 'admin',
				'condition' => array( __CLASS__, 'is_legacy_screen' ),
			) );
		} else {
			AdminKit_Assets::register( array(
				'handle'    => 'adminkit-fluentform-admin',
				'src'       => 'inc/integrations/plugins/fluentform/css/admin.css',
				'deps'      => array( AdminKit_Assets::TOKENS_HANDLE ),
				'context'   => 'admin',
				'condition' => array( __CLASS__, 'owns_screen' ),
			) );
		}
	}

	/** @return bool */
	protected static function bails_core_forms() {
		return true;
	}

	/** @return string */
	protected static function menu_icon() {
		return 'email';
	}

	/** @return void */
	protected static function boot() {
		if ( static::is_modern_host() ) {
			add_action( 'admin_head', array( __CLASS__, 'sync_theme' ), 0 );
			add_filter( 'fluent_toolkit/unified_apps', array( __CLASS__, 'enable_fluenthub_dark_mode' ) );
		}
	}

	/**
	 * Tell FluentHub that Fluent Forms 7.x supports dark mode so it preserves
	 * `body.fluent_theme_dark` instead of stripping it on mount.
	 *
	 * @param mixed $apps FluentHub unified apps configuration map.
	 * @return mixed
	 */
	public static function enable_fluenthub_dark_mode( $apps ) {
		if ( is_array( $apps ) && isset( $apps['fluent_forms'] ) && is_array( $apps['fluent_forms'] ) ) {
			$apps['fluent_forms']['has_dark_mode'] = true;
		}
		return $apps;
	}

	/** @return void */
	public static function sync_theme() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! self::owns_screen( $screen ) ) {
			return;
		}
		AdminKit_Fluent_Theme::print_spa_sync( array(
			'id'                  => 'adminkit-fluentform-theme-sync',
			'storage_key'         => 'ff_modern_admin_theme_mode',
			'dark_classes'        => array( 'fluent_theme_dark' ),
			'include_wpbody'      => true,
			'custom_event'        => 'onFluentFormThemeChange',
			'editor_css'          => 'inc/integrations/plugins/fluentform/css/tinymce.css',
			'editor_style_id'     => 'adminkit-fluentform-tinymce',
			'observe_immediately' => true,
		) );
	}
}
