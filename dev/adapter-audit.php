#!/usr/bin/env php
<?php
/**
 * AdminKit integration CSS-debt audit.
 *
 * Walks every `inc/integrations/{plugins|themes}/{slug}/css/*.css` file and reports the amount
 * of selector-override debt each adapter carries: the count of `!important`
 * declarations (the proxy for "fighting the host's own CSS" instead of
 * remapping its variables) plus raw hex literals.
 *
 * Tier A adapters (pure variable remap) should stay at 0 `!important`. Tier B
 * adapters override host selectors out of necessity — the host hardcodes its
 * colors (FluentBooking) or compiles Tailwind with `important: true`
 * (FlyingPress) — so their accepted ceiling is recorded in $BUDGET below.
 *
 * The script exits non-zero when any adapter climbs ABOVE its ceiling, i.e.
 * when debt GROWS: a clean adapter sprouting an override, or unbudgeted new
 * debt, fails loudly, while today's host-forced debt is left alone. It is a
 * ratchet, not a tribunal — raise a ceiling only when the new override is
 * genuinely unavoidable (and prefer remapping the host's variables instead;
 * see docs/INTEGRATIONS.md).
 *
 * Usage (run from anywhere inside the AdminKit repo):
 *   php dev/adapter-audit.php
 *
 * @package AdminKit
 */

require_once __DIR__ . '/css-scan.php';

// Accepted `!important` ceiling per adapter. Anything not listed must stay at 0
// (Tier A). Entries below carry debt FORCED by the host, not a code-quality
// fault — they are the baseline as of the last review.
$BUDGET = array(
	'rank-math'         => 4, // Two host-forced mode text colors; two reduced-motion overrides for host animations.

	'fluent-cart'       => 184, // FC compiles its palette into Tailwind utilities + stock Element Plus literals; every host literal mapped to a token needs !important to beat them (incl. status badges success/warning/danger, neutral checked-checkbox label, textarea + TinyMCE editor backgrounds past FC's dark overrides; composed dashboard SVG illustrations left native)
	'fluent-booking'    => 108, // ApexCharts chart text/grid/tooltip + Element Plus (host inline styles) + #306ae0 hardcoded across ~126 component states + Vue editor surfaces + neutral settings-sidebar hover
	'fluent-boards'     => 56,  // Host !important overrides across layout (-20px body), webhook/cancel/delete buttons, segmented/week controls, view layout switcher, table status/priority rows, Milkdown image block, and Gantt dark theme.
	'fluent-crm'        => 27,  // FluentCRM is variable-driven (Tier A remap); the !important are literals it hard-codes past its vars (funnel block types/badges/connectors, brand pills, disabled-primary contrast, neutral active-nav, subscriber-profile sidebar-card inline bg, external profile widget lifetime-value inline style) + logo white-label + dark-only toggle hide
	'fluent-community'  => 39,  // onboarding wizard (stock Element Plus + own .fcom_* literals): panel/card surfaces, brand button, near-black text/borders, error notice, logo white-label — all past the EP vars; +3 for the feature-card / template-radio `background:white` literals from the non-onboarding bundle that also loads here (native WP inputs themed without !important)
	'fluent-affiliate'  => 2,   // near-pure Tier-A (--fla-* + --el-* remap, 2 stock-EP focus literals routed without !important); the 2 !important are chrome hides (logo img + dark-only toggle)
	'flying-press'      => 45, // Host compiles Tailwind utilities; +4 !important pair --ak-on-accent foreground on solid .bg-indigo-600/700 CTAs & peer-checked segmented radio pills across Light/Dark.
	'gutenberg'         => 8,
	'fluent-smtp'       => 6,
	'happyfiles'        => 6,
	'etch'              => 5, // Etch's Gutenberg block-inspector media-picker card, divider, and empty-state hint hardcode React inline styles (#fff / #ddd / #666).
	'wp-migrate-db-pro' => 7, // Host forces !important on .nav-item-active a, .subnav-item-active a, and .wpmdb-backups hr, plus inline stroke/fill attributes on action SVGs and .btn.new-migration + icon.
	'fluentform'        => 9,   // 7.x `modern.css` & `editor-modern.css` use 0 !important; `tinymce.css` carries 2 host-forced !important beating FF7 wpEditor.js's `#1b1f2a !important`/`#e8eaf0 !important`; the remaining 7 live in legacy 6.x `admin.css` (old Element UI 2 literals: checked-checkbox label, table row-hover transparent, form-selector focus #0e121b, conversational-editor well #fafafa, .mb-4 margin-utility reset)
	'acf'               => 17, // ACF forces !important on btn labels, postbox titles, open-field handle links, field-type picker option states, options-page dropdown border + file-selector-button label (hex col = #acf-* id selectors, not colors)
	'woocommerce'       => 6, // WC pins !important on the disabled list-reorder arrows (admin.css .wc-move-disabled), an analytics table border (wc-admin.css), and the admin-bar "Coming soon" badge (toolbar.css #wp-admin-bar-woocommerce-site-visibility-badge — moved here from wp-core/adminbar.css to keep WC-specific selectors in the WC adapter) ; Marketplace also supplies its sponsored-card white gradient inline ; the inbox confirmation header pins its divider with !important — all five require !important to win; +1 for the core-profiler platform-option hover fill
	'funnel-builder'    => 46, // Shared BWF skin: host-forced title, primary/secondary/gray buttons (incl. FKC .is-secondary !important box-shadow & hover border), host-forced disabled input bg/fg/border, inline-styled .bwf-nav-indicator border/bg, sidebar, announcement links, error notices and inline notice surfaces and injected desktop-only body min-width, field offset and pinned settings label, primary hover and reduced-motion-safe button transition; loaded independently by both FunnelKit apps. Seven additional host-forced overrides cover modal borders, required/validation text, category text, table inset separators, Sublium icon surfaces and two inline upgrade-menu colors. Two lazy-bundle step-child/close backgrounds also force light colors on hover. Three inline-title shadow/border declarations replace forced white paint in rest/edit/focus states. Step cards also force a pale outline shadow; destructive menu text/hover fill add two semantic overrides. Two loading placeholders force light backgrounds important; the Stripe toolbar item forces white text. The bump renderer injects a global important relative-position rule on the mobile WordPress menu.
	'wp-marketing-automations' => 5, // Native contact status span uses inline color; tag-add background, Lite-notice link and mobile settings rail shadow are explicitly important; profile row separators also use a forced white inset shadow.
	'cart-for-woocommerce' => 10, // Host forces !important on validation error border/focus shadow (4), textarea focus shadow (1), color-picker backdrop (1), Express Stripe button bg/fg (2), template notice link ink (1), and template picker header/card shadow/import button (3 total: 10). All storefront #fkcart-modal preview vars stay untouched.
	'loco-translate'    => 1, // Tier-B-by-selector: 1 !important to beat Loco's own `.auto-comp-result.selected{…!important}` autocomplete-highlight rule; everything else wins on the `body.adminkit #loco-admin.wrap` ID scope
);

$root = ak_find_root() . '/inc/integrations';
if ( ! is_dir( $root ) ) {
	fwrite( STDERR, "integrations dir not found: $root\n" );
	exit( 2 );
}

$rows = array();
foreach ( glob( $root . '/*/*', GLOB_ONLYDIR ) as $dir ) {
	$files = glob( $dir . '/css/*.css' );
	if ( ! $files ) {
		continue;
	}
	$lines = 0;
	$bang  = 0;
	$hex   = 0;
	foreach ( $files as $file ) {
		$css      = (string) file_get_contents( $file );
		$lines   += substr_count( $css, "\n" ) + 1;
		$stripped = preg_replace( '!/\*.*?\*/!s', '', $css ); // ignore comments
		$bang    += substr_count( strtolower( $stripped ), '!important' );
		$hex     += (int) preg_match_all( '/#[0-9a-fA-F]{3,8}\b/', $stripped );
	}
	$rows[ basename( $dir ) ] = array(
		'files' => count( $files ),
		'lines' => $lines,
		'bang'  => $bang,
		'hex'   => $hex,
	);
}

// Heaviest adapters first.
uasort( $rows, static function ( $a, $b ) {
	return $b['bang'] <=> $a['bang'];
} );

$fail = array();
printf( "\n%-20s %6s %7s %12s %5s %5s\n", 'adapter', 'files', 'lines', '!important', 'hex', 'tier' );
echo str_repeat( '-', 64 ) . "\n";
foreach ( $rows as $slug => $r ) {
	$ceiling = $BUDGET[ $slug ] ?? 0;
	$tier    = $r['bang'] > 0 ? 'B' : 'A';
	$over    = $r['bang'] > $ceiling;
	if ( $over ) {
		$fail[] = $slug;
	}
	printf(
		"%-20s %6d %7d %12d %5d %5s%s\n",
		$slug,
		$r['files'],
		$r['lines'],
		$r['bang'],
		$r['hex'],
		$tier,
		$over ? '  <== OVER ' . $ceiling : ''
	);
}
echo str_repeat( '-', 64 ) . "\n";

if ( $fail ) {
	printf( "\nFAIL: override debt grew in: %s\n", implode( ', ', $fail ) );
	echo "If the new override is genuinely host-forced, raise its ceiling in \$BUDGET.\n";
	echo "Otherwise, remap the host's CSS variables instead (docs/INTEGRATIONS.md).\n\n";
	exit( 1 );
}
echo "\nOK: every adapter is within its accepted !important budget.\n\n";
exit( 0 );
