<?php
/**
 * Menu & toolbar icons — swap WordPress's native dashicons for a cohesive AdminKit
 * icon set (Lucide). Enabled by default via `replace_icons_enabled`.
 *
 * Designed to be NON-DESTRUCTIVE and fully overridable — never a brute override:
 *   - The menu map is keyed by dashicon CLASS (`dashicons-admin-post` …), so it
 *     hits core AND plugin items that still use a stock dashicon — and ONLY those.
 *     An item whose icon was already customised (Admin Menu Editor, a plugin's own
 *     image/SVG) has no matching dashicon class, so our selector never applies and
 *     its icon is left untouched.
 *   - Pure CSS: `content:""` drops the glyph, then `mask-image` + `currentColor`
 *     paints our SVG in the SAME colour the dashicon used (default / hover /
 *     current, light + dark). No recolouring, NO `!important`, modest specificity —
 *     so Admin Menu Editor or any later rule still wins.
 *   - Both maps are filterable: `adminkit/menu_icons` (dashicon-class => SVG) and
 *     `adminkit/toolbar_icons` (node-id => SVG). Integrations register their
 *     plugin's icon there; return '' for an entry to skip it.
 *
 * SVGs are inlined as URL-encoded mask data-URIs; the SVG fill colour is irrelevant
 * (a mask uses alpha only), so the visible colour always comes from currentColor.
 *
 * @package AdminKit
 */

defined( 'ABSPATH' ) || exit;

class AdminKit_Core_Menu_Icons {

	/**
	 * Hook the printers. In wp-admin (admin_head, priority 21 — just after
	 * branding) we print the FULL set: menu + toolbar. On the FRONT END the admin
	 * bar exists for logged-in users too, but #adminmenu does not — so on wp_head
	 * (same priority 21) we print ONLY the toolbar half, gated for the frontend.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_head', array( __CLASS__, 'print_styles' ), 21 );
		add_action( 'wp_head', array( __CLASS__, 'print_toolbar_styles' ), 21 );
	}

	/**
	 * wp-admin printer: menu + toolbar icon CSS — gated by the icon toggle and
	 * the should_load pause.
	 *
	 * @return void
	 */
	public static function print_styles() {
		if ( ! self::enabled( 'admin' ) ) {
			return;
		}
		self::emit( self::menu_css() . self::slug_css() . self::toolbar_css() . self::native_css() );
	}

	/**
	 * Front-end printer: TOOLBAR icon CSS only (no #adminmenu on the front end).
	 * Runs only when the admin bar is actually showing for this request, gated by
	 * the icon toggle and the frontend should_load pause.
	 *
	 * @return void
	 */
	public static function print_toolbar_styles() {
		if ( ! is_admin_bar_showing() ) {
			return;
		}
		if ( ! self::enabled( 'frontend' ) ) {
			return;
		}
		self::emit( self::toolbar_css() );
	}

	/**
	 * Whether the icon feature should print for this context: the icon toggle is
	 * on AND the global should_load pause hasn't disabled AdminKit here.
	 *
	 * @param string $context 'admin' | 'frontend'
	 * @return bool
	 */
	private static function enabled( $context ) {
		if ( ! AdminKit_Settings::get( 'replace_icons_enabled' ) ) {
			return false;
		}
		return (bool) ( apply_filters( 'adminkit/should_load', true, $context ) && apply_filters( 'adminkit/appearance_enabled', true, $context ) );
	}

	/**
	 * Echo a <style> block for the built CSS (skipping an empty build).
	 *
	 * @param string $css
	 * @return void
	 */
	private static function emit( $css ) {
		if ( '' !== $css ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static selectors and URL-encoded SVGs in mask().
			echo '<style id="adminkit-icons">' . $css . "</style>\n";
		}
	}

	/**
	 * Admin-menu icons, keyed by the dashicon class WordPress puts on
	 * `.wp-menu-image`. Filter `adminkit/menu_icons` to add/replace/remove.
	 *
	 * @return array<string,string> dashicon-class => SVG markup ('' = skip)
	 */
	private static function menu_icon_map() {
		$map = array(
			'dashicons-dashboard'        => AdminKit_Icons::svg( 'home' ),
			'dashicons-admin-home'       => AdminKit_Icons::svg( 'home' ),
			'dashicons-admin-post'       => AdminKit_Icons::svg( 'article' ),
			'dashicons-admin-media'      => AdminKit_Icons::svg( 'photo' ),
			'dashicons-admin-page'       => AdminKit_Icons::svg( 'document' ),
			'dashicons-admin-generic'    => AdminKit_Icons::svg( 'settings' ),
			'dashicons-admin-comments'   => AdminKit_Icons::svg( 'chat' ),
			'dashicons-admin-appearance' => AdminKit_Icons::svg( 'brush' ),
			'dashicons-admin-plugins'    => AdminKit_Icons::svg( 'plugin' ),
			'dashicons-admin-users'      => AdminKit_Icons::svg( 'users' ),
			'dashicons-admin-tools'      => AdminKit_Icons::svg( 'wrench' ),
			'dashicons-admin-settings'   => AdminKit_Icons::svg( 'cog' ),
			'dashicons-admin-customizer' => AdminKit_Icons::svg( 'swatch' ),
			// Plugins using the generic gear share Lucide’s settings glyph.
			'dashicons-admin-network'    => AdminKit_Icons::svg( 'globe' ),
			'dashicons-admin-site'       => AdminKit_Icons::svg( 'globe' ),
			'dashicons-admin-site-alt3'  => AdminKit_Icons::svg( 'globe' ),
			// --- Common PLUGIN top-level dashicons. Related variants deliberately
			// share one glyph (e.g. every chart-* and analytics → 'chart'; all
			// email* → 'email'; shield/shield-alt/lock → security glyphs; both id*
			// → 'id'; both book* → 'book'; both money* → 'money'; both calendar* →
			// 'calendar'; gallery/images-alt2 → 'gallery'; screenoptions/layout →
			// 'app'-family grids). Keep core entries above untouched.
			'dashicons-cart'             => AdminKit_Icons::svg( 'cart' ),
			'dashicons-store'            => AdminKit_Icons::svg( 'store' ),
			'dashicons-products'         => AdminKit_Icons::svg( 'tag' ),
			'dashicons-chart-bar'        => AdminKit_Icons::svg( 'chart' ),
			'dashicons-chart-area'       => AdminKit_Icons::svg( 'chart' ),
			'dashicons-chart-pie'        => AdminKit_Icons::svg( 'chart' ),
			'dashicons-chart-line'       => AdminKit_Icons::svg( 'chart' ),
			'dashicons-analytics'        => AdminKit_Icons::svg( 'chart' ),
			'dashicons-email'            => AdminKit_Icons::svg( 'email' ),
			'dashicons-email-alt'        => AdminKit_Icons::svg( 'email' ),
			'dashicons-email-alt2'       => AdminKit_Icons::svg( 'email' ),
			'dashicons-megaphone'        => AdminKit_Icons::svg( 'megaphone' ),
			'dashicons-shield'           => AdminKit_Icons::svg( 'shield' ),
			'dashicons-shield-alt'       => AdminKit_Icons::svg( 'shield' ),
			'dashicons-lock'             => AdminKit_Icons::svg( 'lock' ),
			'dashicons-database'         => AdminKit_Icons::svg( 'database' ),
			'dashicons-cloud'            => AdminKit_Icons::svg( 'cloud' ),
			'dashicons-performance'      => AdminKit_Icons::svg( 'bolt' ),
			'dashicons-money'            => AdminKit_Icons::svg( 'money' ),
			'dashicons-money-alt'        => AdminKit_Icons::svg( 'money' ),
			'dashicons-calendar'         => AdminKit_Icons::svg( 'calendar' ),
			'dashicons-calendar-alt'     => AdminKit_Icons::svg( 'calendar' ),
			'dashicons-forms'            => AdminKit_Icons::svg( 'forms' ),
			'dashicons-feedback'         => AdminKit_Icons::svg( 'feedback' ),
			'dashicons-translation'      => AdminKit_Icons::svg( 'translation' ),
			'dashicons-search'           => AdminKit_Icons::svg( 'search' ),
			'dashicons-book'             => AdminKit_Icons::svg( 'book' ),
			'dashicons-book-alt'         => AdminKit_Icons::svg( 'book' ),
			'dashicons-id'               => AdminKit_Icons::svg( 'id' ),
			'dashicons-id-alt'           => AdminKit_Icons::svg( 'id' ),
			'dashicons-groups'           => AdminKit_Icons::svg( 'users' ),
			'dashicons-businessman'      => AdminKit_Icons::svg( 'users' ),
			'dashicons-tag'              => AdminKit_Icons::svg( 'tag' ),
			'dashicons-tickets-alt'      => AdminKit_Icons::svg( 'ticket' ),
			'dashicons-location'         => AdminKit_Icons::svg( 'location' ),
			'dashicons-art'              => AdminKit_Icons::svg( 'palette' ),
			'dashicons-format-gallery'   => AdminKit_Icons::svg( 'gallery' ),
			'dashicons-images-alt2'      => AdminKit_Icons::svg( 'gallery' ),
			'dashicons-list-view'        => AdminKit_Icons::svg( 'list' ),
			'dashicons-screenoptions'    => AdminKit_Icons::svg( 'app' ),
			'dashicons-layout'           => AdminKit_Icons::svg( 'app' ),
		);
		return (array) apply_filters( 'adminkit/menu_icons', $map );
	}

	/**
	 * The dashicon classes AdminKit remaps to its own glyphs — exposed so the Menu
	 * manager can EXCLUDE them from its "WordPress icons" picker. The mask is keyed
	 * by dashicon class, so picking one as a per-item override would still render the
	 * AdminKit glyph (not the WP dashicon); offering only the UNmapped ones lets the
	 * manager set `$menu[$pos][6]` and have WordPress paint the dashicon natively.
	 *
	 * @return string[]
	 */
	public static function mapped_classes() {
		return array_values( array_unique( array_merge( array_keys( self::menu_icon_map() ), array_keys( self::native_icon_names() ) ) ) );
	}

	private static function native_icon_names() {
		return array(
			'dashicons-yes' => 'check',
			'dashicons-yes-alt' => 'circle-check',
			'dashicons-no' => 'x',
			'dashicons-no-alt' => 'x',
			'dashicons-dismiss' => 'x',
			'dashicons-plus' => 'plus',
			'dashicons-plus-alt' => 'circle-plus',
			'dashicons-minus' => 'minus',
			'dashicons-trash' => 'trash-2',
			'dashicons-edit' => 'pencil',
			'dashicons-edit-page' => 'file-pen-line',
			'dashicons-visibility' => 'eye',
			'dashicons-hidden' => 'eye-off',
			'dashicons-external' => 'external-link',
			'dashicons-download' => 'download',
			'dashicons-upload' => 'upload',
			'dashicons-upload-alt' => 'upload',
			'dashicons-format-image' => 'image',
			'dashicons-format-gallery' => 'images',
			'dashicons-format-audio' => 'music',
			'dashicons-format-video' => 'video',
			'dashicons-format-quote' => 'quote',
			'dashicons-format-status' => 'message-circle',
			'dashicons-format-chat' => 'messages-square',
			'dashicons-format-aside' => 'sticky-note',
			'dashicons-admin-collapse' => 'panel-left-close',
			'dashicons-arrow-left-alt2' => 'chevron-left',
			'dashicons-arrow-right-alt2' => 'chevron-right',
			'dashicons-arrow-up-alt2' => 'chevron-up',
			'dashicons-arrow-down-alt2' => 'chevron-down',
			'dashicons-arrow-left-alt' => 'arrow-left',
			'dashicons-arrow-right-alt' => 'arrow-right',
			'dashicons-arrow-up-alt' => 'arrow-up',
			'dashicons-arrow-down-alt' => 'arrow-down',
			'dashicons-arrow-up' => 'arrow-up',
			'dashicons-arrow-down' => 'arrow-down',
			'dashicons-arrow-left' => 'arrow-left',
			'dashicons-arrow-right' => 'arrow-right',
			'dashicons-sort' => 'arrow-up-down',
			'dashicons-list-view' => 'list',
			'dashicons-excerpt-view' => 'list-collapse',
			'dashicons-grid-view' => 'grid-2x2',
			'dashicons-info' => 'info',
			'dashicons-warning' => 'triangle-alert',
			'dashicons-editor-help' => 'circle-help',
			'dashicons-search' => 'search',
			'dashicons-bell' => 'bell',
			'dashicons-clock' => 'clock',
			'dashicons-backup' => 'history',
			'dashicons-update' => 'refresh-cw',
			'dashicons-update-alt' => 'refresh-cw',
			'dashicons-menu' => 'menu',
			'dashicons-menu-alt' => 'menu',
			'dashicons-menu-alt2' => 'menu',
			'dashicons-menu-alt3' => 'menu',
			'dashicons-heart' => 'heart',
			'dashicons-star-filled' => 'star',
			'dashicons-star-empty' => 'star',
			'dashicons-star-half' => 'star-half',
			'dashicons-category' => 'folder',
			'dashicons-tagcloud' => 'tags',
			'dashicons-tag' => 'tag',
			'dashicons-location' => 'map-pin',
			'dashicons-location-alt' => 'map-pin',
			'dashicons-lightbulb' => 'lightbulb',
			'dashicons-microphone' => 'mic',
			'dashicons-desktop' => 'monitor',
			'dashicons-smartphone' => 'smartphone',
			'dashicons-tablet' => 'tablet',
			'dashicons-laptop' => 'laptop',
			'dashicons-phone' => 'phone',
			'dashicons-clipboard' => 'clipboard',
			'dashicons-nametag' => 'contact-round',
			'dashicons-awards' => 'award',
			'dashicons-portfolio' => 'briefcase-business',
			'dashicons-archive' => 'archive',
			'dashicons-building' => 'building',
			'dashicons-schedule' => 'calendar-clock',
			'dashicons-smiley' => 'smile',
			'dashicons-flag' => 'flag',
			'dashicons-marker' => 'map-pin',
			'dashicons-align-left' => 'align-left',
			'dashicons-align-center' => 'align-center',
			'dashicons-align-right' => 'align-right',
			'dashicons-editor-bold' => 'bold',
			'dashicons-editor-italic' => 'italic',
			'dashicons-editor-underline' => 'underline',
			'dashicons-editor-strikethrough' => 'strikethrough',
			'dashicons-editor-ul' => 'list',
			'dashicons-editor-ol' => 'list-ordered',
			'dashicons-editor-quote' => 'quote',
			'dashicons-editor-code' => 'code',
			'dashicons-admin-links' => 'link',
			'dashicons-editor-unlink' => 'unlink',
			'dashicons-editor-removeformatting' => 'remove-formatting',
			'dashicons-editor-paste-text' => 'clipboard-paste',
			'dashicons-editor-outdent' => 'outdent',
			'dashicons-editor-indent' => 'indent',
			'dashicons-editor-undo' => 'undo',
			'dashicons-editor-redo' => 'redo',
			'dashicons-editor-expand' => 'expand',
			'dashicons-editor-contract' => 'shrink',
			'dashicons-table-col-after' => 'columns-3',
			'dashicons-table-row-after' => 'rows-3',
			'dashicons-align-none' => 'align-justify',
		);
	}

	/** Replace common native action glyphs without touching brand logos or content. */
	private static function native_css() {
		$map = self::menu_icon_map();
		$extra = self::native_icon_names();
		foreach ( $extra as $class => $name ) { $map[ $class ] = AdminKit_Icons::svg( $name ); }
		$css = '';
		foreach ( $map as $class => $svg ) {
			if ( ! is_string( $svg ) || '' === $svg || ! preg_match( '/^dashicons-[a-z0-9-]+$/', $class ) ) { continue; }
			$css .= 'body.adminkit .dashicons.' . $class . '::before,body.adminkit .dashicons-before.' . $class . '::before{content:"";display:inline-block;width:20px;height:20px;font-size:0;' . AdminKit_Icons::mask( $svg ) . '}';
		}
		$special = array(
			'#collapse-button .collapse-button-icon::after' => 'panel-left-close',
			'.column-comments .comment-grey-bubble::before' => 'message-square',
			'.sorting-indicator.asc::before' => 'chevron-up',
			'.sorting-indicator.desc::before' => 'chevron-down',
			'.view-switch .view-list::before' => 'list',
			'.view-switch .view-grid::before' => 'grid-2x2',
		);
		$css .= 'body.adminkit #collapse-button .collapse-button-icon > svg{display:none}';
		foreach ( $special as $selector => $name ) {
			$css .= 'body.adminkit ' . $selector . '{content:"";display:inline-block;width:18px;height:18px;' . AdminKit_Icons::mask( AdminKit_Icons::svg( $name ) ) . '}';
		}
		return $css;
	}

	/**
	 * Admin-bar icons, keyed by node id. Filter `adminkit/toolbar_icons`.
	 *
	 * Covers both wp-admin AND the front-end admin bar (logged-in users):
	 *   - comments / new-content / updates render an `.ab-icon` child span.
	 *   - edit (pencil) / customize (Customizer) paint their glyph on the link's
	 *     own `> .ab-item::before` instead — toolbar_css() detects which form a
	 *     node uses (see $ab_item_nodes there) and emits the matching selector.
	 * Integrations register their own plugin's node via this filter (Bricks, QM).
	 *
	 * @return array<string,string> node-id => SVG markup ('' = skip)
	 */
	private static function toolbar_icon_map() {
		$map = array(
			'wp-admin-bar-comments'    => AdminKit_Icons::svg( 'chat' ),
			'wp-admin-bar-new-content' => AdminKit_Icons::svg( 'plus' ),
			'wp-admin-bar-updates'     => AdminKit_Icons::svg( 'update' ),
			// WP's command-palette (⌘K) node — a search/magnifier (`.ab-icon` with a
			// dashicons `\f179` glyph), in the default group, shown on the mobile bar
			// too. Map it onto the same `search` glyph so it matches the rest.
			'wp-admin-bar-command-palette' => AdminKit_Icons::svg( 'search' ),
			// Front-end / edit-screen core nodes. These paint via `> .ab-item::before`.
			// A plain pen marks the edit action; custom toolbar overrides still win.
			'wp-admin-bar-edit'        => AdminKit_Icons::svg( 'pen' ),
			'wp-admin-bar-customize'   => AdminKit_Icons::svg( 'sliders' ),
			'wp-admin-bar-site-editor' => AdminKit_Icons::svg( 'app' ),
			// `archive` → WP's "View Posts"/"View Pages" node on a post-type LIST screen
			// (edit.php): a plain-text link out to the post-type archive on the front
			// end. An eye reads as "view/look at the live listing" — distinct from the
			// menu's Articles (newspaper) / Pages (document) and from `edit`'s pencil.
			'wp-admin-bar-archive'     => AdminKit_Icons::svg( 'eye' ),
		);
		return (array) apply_filters( 'adminkit/toolbar_icons', $map );
	}

	/**
	 * Node ids whose icon is painted on the link's own `> .ab-item::before` rather
	 * than on a child `.ab-icon` span. Two cases:
	 *   - WP core nodes that ALREADY paint a dashicon FONT glyph there (edit,
	 *     customize) — we out-specify and replace it with our mask.
	 *   - nodes with a PLAIN-TEXT title and NO icon element at all (e.g. Bricks's
	 *     "Edit with Bricks" / "Rendered with Bricks") — here the same `::before`
	 *     rule CREATES the icon, prepending the masked glyph before the label.
	 * A node NOT listed here is assumed to carry an `.ab-icon` child span.
	 *
	 * Filterable so integrations can declare their own text-only node uses this
	 * form (return the node id => true). Mirrors `adminkit/toolbar_icons`.
	 *
	 * @return array<string,bool> node-id => true
	 */
	private static function ab_item_nodes() {
		$nodes = array(
			'wp-admin-bar-edit'        => true,
			'wp-admin-bar-customize'   => true,
			'wp-admin-bar-site-editor' => true,
			// "View Posts"/"View Pages" on a list screen — a plain-text link with no
			// `.ab-icon` span, so its glyph is created on `> .ab-item::before`.
			'wp-admin-bar-archive'     => true,
		);
		return (array) apply_filters( 'adminkit/toolbar_icon_ab_item_nodes', $nodes );
	}

	/**
	 * Build the admin-menu CSS: drop the dashicon glyph and mask our SVG into the
	 * exact icon box WordPress uses (36×34, glyph inset 7px), so it sits where the
	 * dashicon did and inherits its colour.
	 *
	 * @return string
	 */
	private static function menu_css() {
		$css = '';
		$map = self::menu_icon_map();
		foreach ( $map as $class => $svg ) {
			if ( '' === $svg || ! is_string( $svg ) ) {
				continue;
			}
			// Set the icon box EXPLICITLY (don't depend on inherited WP rules that
			// can vary), then centre an inline-block masked ::before in it — reliably
			// on both axes: text-align:center handles horizontal (the mechanism WP's
			// own glyph uses), line-height + vertical-align:middle the vertical.
			// (margin:auto centring jammed icons left when the box wasn't a definite
			// width; this no longer relies on that.)
			$sel  = '#adminmenu .wp-menu-image.' . $class;
			$css .= $sel . '{box-sizing:border-box;width:36px;height:34px;line-height:34px;text-align:center}';
			// `vertical-align:middle` centres against the font's x-height, which sits a
			// hair low next to the menu label; a 2px relative lift optically aligns the
			// icon with the text (purely visual — `top` doesn't shift layout).
			$css .= $sel . '::before{content:"";display:inline-block;width:20px;height:20px;margin:0;padding:0;'
				. 'vertical-align:middle;position:relative;top:-2px;' . AdminKit_Icons::mask( $svg ) . '}';
		}

		// WordPress 7.2+ replaces mapped dashicons in menu-header.php with inline
		// `<svg>` inside `.wp-menu-image.dashicons-before.svg-icon` and omits the
		// `dashicons-*` class from the DOM, while keeping the dashicon string in
		// `$GLOBALS['menu'][$pos][6]`. Target those items by menu ID, hide the WP
		// inline SVG, and paint our masked `::before` in its place.
		foreach ( (array) ( $GLOBALS['menu'] ?? array() ) as $item ) {
			if ( empty( $item[5] ) || empty( $item[6] ) || ! is_string( $item[6] ) ) {
				continue;
			}
			$svg = $map[ $item[6] ] ?? '';
			if ( '' === $svg || ! is_string( $svg ) ) {
				continue;
			}
			$menu_id = preg_replace( '/[^a-zA-Z0-9_:.]/', '-', (string) $item[5] );
			$menu_id = str_replace( array( ':', '.' ), array( '\:', '\.' ), $menu_id );
			$sel     = '#adminmenu #' . $menu_id . ' .wp-menu-image.svg-icon';
			$css    .= $sel . '{display:block;box-sizing:border-box;width:36px;height:34px;line-height:34px;text-align:center}';
			$css    .= $sel . ' > svg{display:none}';
			$css    .= $sel . '::before{content:"";display:inline-block;width:20px;height:20px;margin:0;padding:0;'
				. 'vertical-align:middle;position:relative;top:-2px;' . AdminKit_Icons::mask( $svg ) . '}';
		}

		// No generic fallback: a top-level item whose stock dashicon ISN'T in the map
		// keeps its native dashicon. Only the entries above (core menus + the common
		// plugin dashicons + whatever integrations register via `adminkit/menu_icons`)
		// are ever replaced — so unsupported plugins look like themselves, and an
		// Admin-Menu-Editor / custom-image icon (no `.dashicons-before`) stays untouched.
		return $css;
	}

	/**
	 * Top-level menu icons keyed by the menu SLUG (the `toplevel_page_<slug>` id),
	 * for plugins that ship a base64 / custom-image icon WordPress paints as a
	 * `background-image` — those carry no dashicon class, so menu_icon_map() (keyed
	 * by dashicon) can't reach them. Themed plugins set their own icon from their
	 * adapter (print_menu_icon); this map is for plugins AdminKit doesn't theme but
	 * still wants on-brand in the menu. Filter `adminkit/menu_slug_icons`.
	 *
	 * @return array<string,string> menu-slug => SVG markup ('' = skip)
	 */
	private static function slug_icon_map() {
		return apply_filters( 'adminkit/menu_slug_icons', array(
			// FluentSnippets (easy-code-manager) — ships a base64 data-URI icon.
			'fluent-snippets' => AdminKit_Icons::svg( 'bolt' ),
			// Bricks Builder & FluentHub — ship custom SVG/image icons.
			'bricks'          => AdminKit_Icons::svg( 'brick-wall' ),
			'fluent-toolkit'  => AdminKit_Icons::svg( 'laptop-2' ),
		) );
	}

	/**
	 * Build the slug-keyed menu CSS: drop the plugin's background-image icon and
	 * mask our SVG into the same 36×34 box (same technique the adapters' own
	 * print_menu_icon uses), so it tracks the menu foreground colour.
	 *
	 * @return string
	 */
	private static function slug_css() {
		$css = '';
		foreach ( self::slug_icon_map() as $slug => $svg ) {
			$slug = (string) $slug;
			if ( '' === $svg || ! is_string( $svg ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/', $slug ) ) {
				continue;
			}
			$box  = '#adminmenu #toplevel_page_' . $slug . ' .wp-menu-image';
			$css .= $box . '{display:block;background-image:none !important;box-sizing:border-box;width:36px;height:34px;line-height:34px;text-align:center}';
			$css .= $box . ' > svg{display:none}';
			$css .= $box . '::before{content:"";display:inline-block;width:20px;height:20px;margin:0;padding:0;'
				. 'vertical-align:middle;position:relative;top:-2px;' . AdminKit_Icons::mask( $svg ) . '}';
		}
		return $css;
	}

	/**
	 * Build the admin-bar CSS: same idea on `.ab-icon::before` (WP forces
	 * background-image:none on `.ab-icon` itself, but the ::before is exempt).
	 *
	 * @return string
	 */
	private static function toolbar_css() {
		$desktop = '';
		$mobile  = '';
		$ab_item = self::ab_item_nodes();
		foreach ( self::toolbar_icon_map() as $id => $svg ) {
			if ( '' === $svg || ! is_string( $svg ) ) {
				continue;
			}
			if ( isset( $ab_item[ $id ] ) ) {
				$desktop .= self::toolbar_ab_item_css( $id, $svg );
				$mobile  .= self::toolbar_ab_item_mobile_css( $id, $svg );
			} else {
				$desktop .= self::toolbar_ab_icon_css( $id, $svg );
				$mobile  .= self::toolbar_ab_icon_mobile_css( $id, $svg );
			}
		}
		$css = '';
		// Desktop: compact 16px optical glyphs inside the unchanged 32px bar.
		if ( '' !== $desktop ) {
			$desktop = str_replace( array( '20px', 'padding:6px 0' ), array( '16px', 'padding:8px 0' ), $desktop );
			$css .= '@media screen and (min-width:783px){' . $desktop . '}';
		}
		// Mobile (≤782px): WP's 46px touch bar — without this the mapped nodes fall
		// back to stock dashicons at WP's 40px mobile glyph size, jarring next to
		// AdminKit's own 22px SVG nodes (theme-toggle / view-site / notifications).
		// The mobile variants centre a 22px mask in WP's native 52×46 cell so the
		// whole bar reads as one cohesive set.
		if ( '' !== $mobile ) {
			$css .= '@media screen and (max-width:782px){' . $mobile . '}';
		}
		return $css;
	}

	/**
	 * Icon CSS for a node that renders a child `.ab-icon` span (comments,
	 * new-content, updates, and most plugin nodes).
	 *
	 * WP core paints `.ab-icon` with `padding:4px 0; float:left` through a
	 * THREE-id selector (`#wpadminbar>#wp-toolbar>#wp-admin-bar-root-default
	 * .ab-icon`, specificity 3,1,0) and nudges the glyph with
	 * `position:relative; top:Npx`. A 2-id selector loses that tie, so the
	 * padding/top survived and shoved our icon ~4px low, overflowing the bar.
	 * Out-specify it: mirror the #wp-toolbar id chain AND double the class
	 * (`.ab-icon.ab-icon` → 3,2,0) so we win no matter the load order. Then
	 * model the box as exactly the 32px bar and centre a 20px mask in it
	 * (padding 6px → 6+20+6 = 32). Reset core's relative `top` on ::before.
	 *
	 * @param string $id
	 * @param string $svg
	 * @return string
	 */
	private static function toolbar_ab_icon_css( $id, $svg ) {
		$sel  = '#wpadminbar #wp-toolbar #' . $id . ' .ab-icon.ab-icon';
		$css  = $sel . '{box-sizing:border-box;height:32px;width:20px;padding:6px 0;margin-right:6px}';
		$css .= $sel . '::before{content:"";display:block;width:20px;height:20px;margin:0;'
			. 'position:static;top:auto;' . AdminKit_Icons::mask( $svg )
			. '}';
		return $css;
	}

	/**
	 * Icon CSS for a node whose glyph WP paints on the link's own
	 * `> .ab-item::before` as a dashicon FONT glyph (edit, customize, …) — there's
	 * no `.ab-icon` span here. WP's rule
	 * `#wpadminbar #wp-admin-bar-<id> > .ab-item:before { content:"\fXXX"; top:2px }`
	 * is (2,1,1); float/padding come from the (1,1,1) base rule. Out-specify both
	 * by mirroring the #wp-toolbar id chain and doubling the class
	 * (`> .ab-item.ab-item::before` → 3,2,1): drop the font glyph (`content:""`),
	 * model the same 32px box (the floated ::before IS the box here) and mask a
	 * 20px glyph in it, resetting core's relative `top`.
	 *
	 * @param string $id
	 * @param string $svg
	 * @return string
	 */
	private static function toolbar_ab_item_css( $id, $svg ) {
		$sel = '#wpadminbar #wp-toolbar #' . $id . ' > .ab-item.ab-item::before';
		return $sel . '{content:"";box-sizing:border-box;float:left;height:32px;width:20px;'
			. 'padding:6px 0;margin-right:6px;position:static;top:auto;' . AdminKit_Icons::mask( $svg )
			. '}';
	}

	/**
	 * Mobile (≤782px) icon CSS for an `.ab-icon`-span node. WP's touch bar renders
	 * these as 52×46 cells with a 40px dashicon glyph; here we normalise the cell to
	 * that size, drop the glyph (`content:""`) and centre a 22px mask in it — the
	 * same 22px AdminKit uses for its own mobile toolbar SVGs, so the set stays
	 * cohesive. `mask()` bakes 20px (the desktop size); we override the mask-size to
	 * 22px while reusing its data-URI. Out-specifies WP's mobile per-node rules
	 * (e.g. comments / new-content `.ab-icon:before`) via the #wp-toolbar id chain +
	 * doubled class; the lone `height:46px !important` WP forces on new-content lands
	 * on our 46px cell anyway, so it's harmless.
	 *
	 * @param string $id
	 * @param string $svg
	 * @return string
	 */
	private static function toolbar_ab_icon_mobile_css( $id, $svg ) {
		$sel  = '#wpadminbar #wp-toolbar #' . $id . ' .ab-icon.ab-icon';
		$css  = $sel . '{box-sizing:border-box;width:52px;height:46px;margin:0;padding:0}';
		$css .= $sel . '::before{content:"";display:block;width:52px;height:46px;margin:0;'
			. 'position:static;top:auto;' . AdminKit_Icons::mask( $svg )
			. '-webkit-mask-size:22px 22px;mask-size:22px 22px}';
		return $css;
	}

	/**
	 * Mobile (≤782px) icon CSS for a node that paints on its link's own
	 * `> .ab-item::before` (edit, customize, …). The `> .ab-item` keeps WP's mobile
	 * treatment (52px wide, text indented away, overflow hidden) so the label stays
	 * hidden; we only fill that cell with the masked `::before` and reset the
	 * inherited text-indent / desktop float. 22px mask, centred — matching the
	 * `.ab-icon` variant above.
	 *
	 * @param string $id
	 * @param string $svg
	 * @return string
	 */
	private static function toolbar_ab_item_mobile_css( $id, $svg ) {
		$sel = '#wpadminbar #wp-toolbar #' . $id . ' > .ab-item.ab-item::before';
		return $sel . '{content:"";box-sizing:border-box;display:block;float:none;'
			. 'width:52px;height:46px;margin:0;text-indent:0;position:static;top:auto;'
			. AdminKit_Icons::mask( $svg )
			. '-webkit-mask-size:22px 22px;mask-size:22px 22px}';
	}

}
