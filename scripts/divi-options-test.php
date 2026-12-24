<?php
/**
 * Local test of the Divi settings routes (plugin 2.6.0), no WordPress needed:
 * inc/divi-options.php (Theme Options + Customizer in `et_divi`, Theme Builder template switches) and
 * inc/divi-options-keys.php (the generated allowlist).
 *
 *   php scripts/divi-options-test.php [<Divi theme folder>]
 *
 * With a Divi folder it also loads Divi's REAL sanitizers (includes/functions/sanitization.php), so a colour, a header
 * style or a number is refused or kept exactly as Divi would, and checks that the committed key list is what
 * scripts/gen-divi-options.js makes from that Divi. Without one, simple stand-ins are used and those checks are skipped.
 * Every refusal is checked to have written NOTHING. Exits non-zero on failure.
 */
$divi = isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) : '';
if ( '' !== $divi && ! file_exists( "$divi/includes/functions/sanitization.php" ) ) { fwrite( STDERR, "STOP: no Divi theme under $divi\n" ); exit( 2 ); }

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['O']    = array();   // options
$GLOBALS['M']    = array();   // post meta: id => key => list of values
$GLOBALS['P']    = array();   // posts
$GLOBALS['caps'] = array( 'edit_theme_options' => true, 'edit_post' => true );
$GLOBALS['frozen'] = false;
$GLOBALS['cleared'] = 0;

class WP_Error { public $c; public $m; public $d; function __construct( $c = '', $m = '', $d = null ) { $this->c = $c; $this->m = $m; $this->d = $d; } function get_error_code() { return $this->c; } function get_error_message() { return $this->m; } function get_error_data() { return $this->d; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function current_user_can( $cap, ...$a ) { return ! empty( $GLOBALS['caps'][ $cap ] ); }
function get_current_user_id() { return 7; }
function get_option( $n, $d = false ) { return array_key_exists( $n, $GLOBALS['O'] ) ? $GLOBALS['O'][ $n ] : $d; }
function update_option( $n, $v, $autoload = null ) { if ( true === $GLOBALS['frozen'] && 'et_divi' === $n ) { return false; } if ( 'mangle' === $GLOBALS['frozen'] && 'et_divi' === $n && is_array( $v ) && isset( $v['accent_color'] ) && '#000000' === $v['accent_color'] ) { $v['accent_color'] = 'mangled'; } $GLOBALS['O'][ $n ] = $v; return true; }
function wp_cache_delete() { return true; }
function et_get_option() { return ''; }
function et_options_stored_in_one_row() { return true; }
function sanitize_text_field( $s ) { return is_scalar( $s ) ? trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ) : ''; }
function sanitize_hex_color( $c ) { return preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', $c ) ? $c : null; }
function sanitize_email( $s ) { return filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : ''; }
function sanitize_option( $o, $v ) { return sanitize_text_field( $v ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_filter_nohtml_kses( $s ) { return strip_tags( (string) $s ); }
function wp_kses_post( $s ) { return preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $s ); }
function esc_url_raw( $u ) { return preg_match( '#^https?://[^\s"<>]+$#', (string) $u ) ? (string) $u : ''; }
function absint( $n ) { return abs( (int) $n ); }
function wp_validate_boolean( $v ) { return is_bool( $v ) ? $v : ( is_string( $v ) && 'false' === strtolower( $v ) ? false : (bool) $v ); }
function gmdate_stub() {}
function wp_slash( $v ) { return is_string( $v ) ? addslashes( $v ) : $v; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function get_post( $id ) { return $GLOBALS['P'][ (int) $id ] ?? null; }
function get_post_meta( $id, $k, $single = false ) { $l = $GLOBALS['M'][ (int) $id ][ $k ] ?? array(); return $single ? ( $l ? $l[0] : '' ) : $l; }
function update_post_meta( $id, $k, $v ) { if ( true === $GLOBALS['frozen'] && 0 === strpos( $k, '_et_' ) ) { return false; } if ( 'mangle' === $GLOBALS['frozen'] && '_et_footer_layout_enabled' === $k && '0' === $v ) { $v = 'x'; } $GLOBALS['M'][ (int) $id ][ $k ] = array( is_string( $v ) ? wp_unslash( $v ) : $v ); return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['M'][ (int) $id ][ $k ] ); return true; }
function metadata_exists( $t, $id, $k ) { return isset( $GLOBALS['M'][ (int) $id ][ $k ] ); }
class ET_Core_PageResource { static function remove_static_resources() { $GLOBALS['cleared']++; } }
// 2.7.0: page-building.php (not loaded here) owns d5b_purge_page_cache; this stand-in records what Theme Options asks of it.
function d5b_purge_page_cache( $post_id = 0 ) { $GLOBALS['purged'][] = $post_id; return true; }

if ( '' !== $divi ) {
	// What Divi's sanitizers call for their lists of choices.
	function et_divi_header_style_choices() { return array( 'left' => 1, 'centered' => 1, 'split' => 1, 'slide' => 1, 'fullscreen' => 1, 'left-right' => 1 ); }
	function et_divi_color_scheme_choices() { return array( 'none' => 1, 'green' => 1 ); }
	function et_divi_dropdown_animation_choices() { return array( 'fade' => 1, 'expand' => 1 ); }
	function et_divi_font_style_choices() { return array( 'bold' => 1, 'italic' => 1, 'uppercase' => 1, 'underline' => 1 ); }
	function et_builder_get_fonts() { return array( 'Open Sans' => array(), 'Lato' => array() ); }
	function et_builder_get_custom_fonts() { return array(); }
	function et_divi_footer_column_choices() { return array( '4' => 1 ); }
	function et_divi_yes_no_choices() { return array( 'yes' => 1, 'no' => 1 ); }
	function et_divi_left_right_choices() { return array( 'left' => 1, 'right' => 1 ); }
	function et_divi_font_weight_choices() { return array( '400' => 1, '700' => 1 ); }
	function et_divi_image_animation_choices() { return array(); }
	function et_divi_divider_style_choices() { return array(); }
	function et_divi_divider_position_choices() { return array(); }
	function et_divi_background_repeat_choices() { return array(); }
	function et_divi_background_attachment_choices() { return array(); }
	require "$divi/includes/functions/sanitization.php";
} else {
	function et_sanitize_alpha_color( $c ) { $c = str_replace( ' ', '', $c ); return preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', $c ) || preg_match( '/^rgba?\([\d.,]+\)$/', $c ) ? $c : ''; }
	function et_sanitize_header_style( $c ) { return in_array( $c, array( 'left', 'centered', 'split', 'slide', 'fullscreen', 'left-right' ), true ) ? $c : false; }
	function et_sanitize_font_style( $s ) { return implode( '|', array_intersect( array( 'bold', 'italic', 'uppercase', 'underline' ), explode( '|', $s ) ) ); }
	function et_sanitize_font_choices( $c ) { return in_array( $c, array( 'Open Sans', 'Lato' ), true ) ? $c : false; }
}

$dir = __DIR__ . '/../plugin/divi5-builder';
require $dir . '/inc/divi-options-keys.php';
require getenv( 'D5B_DOPT_FILE' ) ?: $dir . '/inc/divi-options.php'; // the env override is for mutation runs

$fails = 0; $n = 0;
function check( $what, $ok, $info = '' ) { global $fails, $n; $n++; if ( ! $ok ) { $fails++; echo "FAIL $what" . ( '' !== $info ? " -- $info" : '' ) . "\n"; } }
function code( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : 'ok'; }
function status( $r ) { return is_wp_error( $r ) ? ( $r->get_error_data()['status'] ?? 0 ) : 200; }

// ---------------------------------------------------------------------------------------------- the key list
$keys = d5b_divi_options_keys();
foreach ( array( 'divi_logo', 'divi_fixed_nav', 'primary_nav_bg', 'menu_height', 'minimized_menu_height', 'fixed_primary_nav_bg', 'header_style', 'show_search_icon', 'heading_font', 'body_font', 'accent_color', 'link_color' ) as $k ) {
	check( "key list has $k", isset( $keys[ $k ] ) );
}
foreach ( array( 'divi_custom_css', 'divi_integration_head', 'divi_integration_body', 'divi_468_adsense', 'et_google_api_settings_api_key', 'et_automatic_updates_options_api_key', 'et_automatic_updates_options_username' ) as $k ) {
	check( "key list leaves out $k", ! isset( $keys[ $k ] ) );
}
foreach ( $keys as $k => $info ) {
	if ( preg_match( '/api_key|apikey|password|integration/', $k ) ) { check( "no secret-looking key in the list ($k)", false ); }
	if ( ! in_array( $info['src'] ?? '', array( 'theme_options', 'customizer' ), true ) ) { check( "$k has a source", false ); }
}
if ( '' !== $divi ) {
	$regen = shell_exec( 'node ' . escapeshellarg( __DIR__ . '/gen-divi-options.js' ) . ' ' . escapeshellarg( $divi ) . ' --stdout' );
	$committed = str_replace( "\r\n", "\n", file_get_contents( $dir . '/inc/divi-options-keys.php' ) );
	check( 'regenerating inc/divi-options-keys.php from this Divi gives the committed file byte for byte', is_string( $regen ) && $regen === $committed, strlen( (string) $regen ) . ' vs ' . strlen( $committed ) );
}

// ---------------------------------------------------------------------------------------------- read
function fresh_store() {
	$GLOBALS['O'] = array( 'et_divi' => array(
		'divi_logo' => 'https://example.test/logo.png', 'divi_fixed_nav' => 'on', 'accent_color' => '#2ea3f2', 'menu_height' => 66,
		'show_search_icon' => true, 'header_style' => 'left',
		'divi_integration_head' => '<script>secret()</script>', 'some_plugin_api_key' => 'SECRET123', 'static_css_custom_css_safety_check_done' => true,
	) );
}
fresh_store();
$g = d5b_dopt_get();
check( 'GET answers ok', is_array( $g ) && $g['ok'] );
check( 'GET returns a 32-char hash', 32 === strlen( $g['hash'] ?? '' ) );
check( 'GET lists every key of the list', count( $g['values'] ) === count( $keys ) );
check( 'GET reports a set value', 'on' === ( $g['values']['divi_fixed_nav']['value'] ?? null ) && true === $g['values']['divi_fixed_nav']['set'] );
check( 'GET reports an unset value with its default', false === $g['values']['primary_nav_bg']['set'] && '#ffffff' === ( $g['values']['primary_nav_bg']['default'] ?? null ) );
$dump = json_encode( $g );
check( 'GET never shows the integration code', false === strpos( $dump, 'secret()' ) );
check( 'GET never shows a value outside the list', false === strpos( $dump, 'SECRET123' ) && false === strpos( $dump, 'some_plugin_api_key' ) );
check( 'GET counts what is outside the list', 3 === $g['not_in_list'] );
$g2 = d5b_dopt_get( array( 'accent_color', 'divi_integration_head', 'nav_bg' ) );
check( 'GET with keys returns only the listed known keys', array( 'accent_color' ) === array_keys( $g2['values'] ) );
check( 'GET with keys reports unknown names', array( 'divi_integration_head', 'nav_bg' ) === $g2['unknown'] );
check( 'GET suggests keys for an unknown name', in_array( 'primary_nav_bg', $g2['hint']['nav_bg'] ?? array(), true ) );
check( 'the hash does not depend on which keys were asked for', $g2['hash'] === $g['hash'] );
check( 'GET schema=1 adds each key\'s info', isset( d5b_dopt_get( array( 'header_style' ), true )['values']['header_style']['info']['src'] ) );
$GLOBALS['O']['et_divi']['some_plugin_api_key'] = 'CHANGED';
check( 'a change outside the list does not change the hash', d5b_dopt_get()['hash'] === $g['hash'] );
$h = $g['hash'];

// ---------------------------------------------------------------------------------------------- refusals write nothing
function snap() { return json_encode( $GLOBALS['O'] ); }
$before = snap();
$refusals = array(
	'no expect_hash'       => array( array( 'accent_color' => '#000000' ), '', 'expect_hash_required', 400 ),
	'stale hash'           => array( array( 'accent_color' => '#000000' ), str_repeat( 'a', 32 ), 'stale', 409 ),
	'unknown key'          => array( array( 'accent_color' => '#000000', 'nav_bg' => '#fff' ), $h, 'unknown_key', 400 ),
	'integration code'     => array( array( 'divi_integration_head' => '<script>x</script>' ), $h, 'unknown_key', 400 ),
	'custom css'           => array( array( 'divi_custom_css' => 'body{}' ), $h, 'unknown_key', 400 ),
	'api key'              => array( array( 'et_google_api_settings_api_key' => 'x' ), $h, 'unknown_key', 400 ),
	'bad colour + good'    => array( array( 'menu_height' => 80, 'accent_color' => 'reddish' ), $h, 'invalid_value', 400 ),
	'number with a unit'   => array( array( 'menu_height' => '66px' ), $h, 'invalid_value', 400 ),
	'negative absint'      => array( array( 'menu_height' => -3 ), $h, 'invalid_value', 400 ),
	'unknown header style' => array( array( 'header_style' => 'sideways' ), $h, 'invalid_value', 400 ),
	'unknown font'         => array( array( 'heading_font' => 'Comic Neue Unknown' ), $h, 'invalid_value', 400 ),
	'switch not on/off'    => array( array( 'divi_fixed_nav' => 'maybe' ), $h, 'invalid_value', 400 ),
	'logo not a URL'       => array( array( 'divi_logo' => 'javascript:alert(1)' ), $h, 'invalid_value', 400 ),
	'select not a choice'  => array( array( 'divi_sort_pages' => 'random' ), $h, 'invalid_value', 400 ),
	'font style Divi trims' => array( array( 'all_buttons_font_style' => 'bold|blink' ), $h, 'invalid_value', 400 ),
	'list for a colour'    => array( array( 'accent_color' => array( '#000' ) ), $h, 'invalid_value', 400 ),
	'empty set'            => array( array(), $h, 'no_set', 400 ),
	'list not object'      => array( array( '#000' ), $h, 'no_set', 400 ),
);
foreach ( $refusals as $what => list( $set, $hash, $want, $st ) ) {
	$r = d5b_dopt_set( $set, $hash );
	check( "refused: $what ($want)", $want === code( $r ) && $st === status( $r ), code( $r ) . ' ' . status( $r ) );
	check( "refused: $what wrote nothing", snap() === $before );
}
$many = array(); foreach ( array_slice( array_keys( $keys ), 0, 26 ) as $k ) { $many[ $k ] = ''; }
check( 'refused: 26 keys in one call', 'too_many' === code( d5b_dopt_set( $many, $h ) ) && snap() === $before );
$GLOBALS['caps'] = array();
// (the capability is the route's permission_callback; the functions themselves are only reached through it)
$GLOBALS['caps'] = array( 'edit_theme_options' => true, 'edit_post' => true );
$e = d5b_dopt_set( array( 'nav_bg' => 1 ), $h );
check( 'an unknown key comes with suggestions', isset( $e->get_error_data()['hint']['nav_bg'] ) );

// ---------------------------------------------------------------------------------------------- dry run
$d = d5b_dopt_set( array( 'divi_fixed_nav' => false, 'accent_color' => '#2ea3f2' ), $h, true );
check( 'dry run answers what would change', isset( $d['changed']['divi_fixed_nav'] ) && 'false' === $d['changed']['divi_fixed_nav']['to'] && ! empty( $d['dry_run'] ) );
check( 'dry run lists an unchanged key', array( 'accent_color' ) === $d['unchanged'] );
check( 'dry run writes nothing (no option, no backup)', snap() === $before && ! isset( $GLOBALS['O']['d5b_dopt_backups'] ) );

// ---------------------------------------------------------------------------------------------- write
$GLOBALS['cleared'] = 0; $GLOBALS['purged'] = array();
$w = d5b_dopt_set( array(
	'divi_fixed_nav'        => 'off',
	'show_search_icon'      => 'off',
	'primary_nav_bg'        => '#fdf6e3',
	'fixed_primary_nav_bg'  => 'rgba(0, 0, 0, 0.5)',
	'minimized_menu_height' => '50',
	'header_style'          => 'centered',
	'accent_color'          => '#2ea3f2',
	'all_buttons_font_style' => 'bold|uppercase',
), $h );
check( 'write answers ok', is_array( $w ) && $w['ok'], code( $w ) . ( is_wp_error( $w ) ? ' ' . $w->get_error_message() : '' ) );
$s = $GLOBALS['O']['et_divi'];
check( 'an ePanel switch is stored as Divi stores it ("false")', 'false' === $s['divi_fixed_nav'] );
check( 'a Customizer switch is stored as a real boolean', false === $s['show_search_icon'] );
check( 'a colour is stored', '#fdf6e3' === $s['primary_nav_bg'] );
check( 'an rgba colour is stored the way Divi keeps it (spaces removed)', 'rgba(0,0,0,0.5)' === $s['fixed_primary_nav_bg'] );
check( 'a number is stored as a number', 50 === $s['minimized_menu_height'] );
check( 'a choice is stored', 'centered' === $s['header_style'] );
check( 'a font style Divi accepts is stored', 'bold|uppercase' === $s['all_buttons_font_style'] );
check( 'a key that did not change is not reported as changed', ! isset( $w['changed']['accent_color'] ) && in_array( 'accent_color', $w['unchanged'], true ) );
check( 'keys outside the write are untouched', '<script>secret()</script>' === $s['divi_integration_head'] && 'https://example.test/logo.png' === $s['divi_logo'] );
check( 'the write reports the new hash', $w['new_hash'] === d5b_dopt_get()['hash'] && $w['new_hash'] !== $h );
check( 'the write clears Divi\'s static CSS', 1 === $GLOBALS['cleared'] && true === $w['static_css_cache_cleared'] );
check( '2.7.0: the write also clears every cached page (one purge, all pages)', array( 0 ) === ( $GLOBALS['purged'] ?? null ) );
$bk = d5b_dopt_backups()['backups'];
check( 'one backup, with the changed keys only', 1 === count( $bk ) && 7 === count( $bk[0]['keys'] ) );
$h2 = $w['new_hash'];
check( 'the old hash is now stale', 'stale' === code( d5b_dopt_set( array( 'menu_height' => 70 ), $h ) ) );
$nc = d5b_dopt_set( array( 'header_style' => 'centered' ), $h2 );
check( 'a write that changes nothing writes no backup', 'nothing to change' === ( $nc['note'] ?? '' ) && 1 === count( d5b_dopt_backups()['backups'] ) );

// ---------------------------------------------------------------------------------------------- restore
$r = d5b_dopt_restore( 0, false, true );
check( 'restore dry run writes nothing', ! empty( $r['dry_run'] ) && 'false' === $GLOBALS['O']['et_divi']['divi_fixed_nav'] );
$r = d5b_dopt_restore( 0 );
$s = $GLOBALS['O']['et_divi'];
check( 'restore answers ok', is_array( $r ) && $r['ok'], code( $r ) );
check( 'restore puts a value back', 'on' === $s['divi_fixed_nav'] && true === $s['show_search_icon'] && 'left' === $s['header_style'] );
check( 'restore REMOVES a key that was not set before', ! array_key_exists( 'primary_nav_bg', $s ) && ! array_key_exists( 'minimized_menu_height', $s ) );
check( 'after restore the hash is the original one', d5b_dopt_get()['hash'] === $h );
check( 'restore keeps what it replaced as backup 0', 2 === count( d5b_dopt_backups()['backups'] ) );
$r2 = d5b_dopt_restore( 0 );
check( 'restoring backup 0 again redoes the write', is_array( $r2 ) && 'false' === $GLOBALS['O']['et_divi']['divi_fixed_nav'] && '#fdf6e3' === $GLOBALS['O']['et_divi']['primary_nav_bg'] );
d5b_dopt_restore( 0 ); // back to the original
check( 'and again: back to the original', d5b_dopt_get()['hash'] === $h );
// A key changed by someone else since the write: restore refuses, force does it.
$h3 = d5b_dopt_get()['hash'];
$w3 = d5b_dopt_set( array( 'accent_color' => '#112233' ), $h3 );
$GLOBALS['O']['et_divi']['accent_color'] = '#445566'; // saved in Theme Options meanwhile
$snap = snap();
$rr = d5b_dopt_restore( 0 );
check( 'restore refuses when the key changed again since (changed_since, 409)', 'changed_since' === code( $rr ) && 409 === status( $rr ) && snap() === $snap );
$rf = d5b_dopt_restore( 0, true );
check( 'restore with force puts it back anyway', is_array( $rf ) && $rf['forced'] && '#2ea3f2' === $GLOBALS['O']['et_divi']['accent_color'] );
check( 'restore of a backup that does not exist: 404', 404 === status( d5b_dopt_restore( 99 ) ) );

// ---------------------------------------------------------------------------------------------- a write that does not stick
fresh_store();
$hf = d5b_dopt_get()['hash'];
$GLOBALS['frozen'] = true;
$snap = snap();
$nf = d5b_dopt_set( array( 'accent_color' => '#000000' ), $hf );
check( 'a write WordPress did not keep answers not_saved (500)', 'not_saved' === code( $nf ) && 500 === status( $nf ) );
check( 'and leaves the settings as they were, with no backup', snap() === $snap );
$GLOBALS['frozen'] = 'mangle';
$snap = snap();
$nm = d5b_dopt_set( array( 'accent_color' => '#000000', 'menu_height' => 90 ), $hf );
check( 'a write WordPress changed on the way answers not_saved', 'not_saved' === code( $nm ) && array( 'accent_color' ) === ( $nm->get_error_data()['keys'] ?? null ) );
check( 'and puts the whole option back (menu_height too)', snap() === $snap, snap() );
$GLOBALS['frozen'] = false;
unset( $GLOBALS['O']['et_divi'] );
check( 'no et_divi yet: GET still answers (all unset)', is_array( d5b_dopt_get() ) && false === d5b_dopt_get()['values']['divi_logo']['set'] );

// ---------------------------------------------------------------------------------------------- backups: the list is capped
$GLOBALS['O'] = array( 'et_divi' => array( 'menu_height' => 1 ) );
for ( $i = 2; $i < 20; $i++ ) { d5b_dopt_set( array( 'menu_height' => $i ), d5b_dopt_get()['hash'] ); }
$bk = d5b_dopt_backups()['backups'];
check( 'backups are capped (10 newest + first of the day)', 11 === count( $bk ), (string) count( $bk ) );
check( 'the first write of the day is kept', ! empty( end( $bk )['firstOfDay'] ) );

// ---------------------------------------------------------------------------------------------- Theme Builder templates
function tb_reset() {
	$GLOBALS['P'] = array(
		10 => (object) array( 'ID' => 10, 'post_type' => 'et_template', 'post_status' => 'publish', 'post_title' => 'Default Website Template' ),
		11 => (object) array( 'ID' => 11, 'post_type' => 'et_template', 'post_status' => 'draft', 'post_title' => 'Old' ),
		20 => (object) array( 'ID' => 20, 'post_type' => 'et_header_layout', 'post_status' => 'publish', 'post_title' => 'Header' ),
		21 => (object) array( 'ID' => 21, 'post_type' => 'et_header_layout', 'post_status' => 'draft', 'post_title' => 'Draft header' ),
		22 => (object) array( 'ID' => 22, 'post_type' => 'et_footer_layout', 'post_status' => 'publish', 'post_title' => 'Footer' ),
		30 => (object) array( 'ID' => 30, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'A page' ),
	);
	$GLOBALS['M'] = array( 10 => array(
		'_et_default' => array( '1' ), '_et_enabled' => array( '1' ),
		'_et_header_layout_id' => array( '20' ), '_et_header_layout_enabled' => array( '1' ),
		'_et_body_layout_id' => array( '0' ), '_et_body_layout_enabled' => array( '1' ),
		'_et_footer_layout_id' => array( '22' ), '_et_footer_layout_enabled' => array( '1' ),
		'_et_use_on' => array( 'singular:post_type:page:all' ),
	) );
}
function msnap() { return json_encode( $GLOBALS['M'] ); }
tb_reset();
$t = d5b_tbt_get( 10 );
check( 'tb-template GET answers', is_array( $t ) && 20 === $t['areas']['header']['layout_id'] && true === $t['areas']['header']['enabled'] );
check( 'tb-template GET says what each area shows', 'the custom layout' === $t['areas']['header']['shows'] && 'the page content' === $t['areas']['body']['shows'] );
check( 'tb-template GET of a page: 404', 404 === status( d5b_tbt_get( 30 ) ) );
$th = $t['hash'];
$ms = msnap();
$tref = array(
	'no hash'             => array( 10, array( 'header' => array( 'layout_id' => 0 ) ), 'expect_hash_required' ),
	'stale'               => array( 10, array( 'expect_hash' => str_repeat( 'b', 32 ), 'header' => array( 'layout_id' => 0 ) ), 'stale' ),
	'footer as header'    => array( 10, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 22 ) ), 'bad_layout' ),
	'draft layout'        => array( 10, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 21 ) ), 'bad_layout' ),
	'a page as layout'    => array( 10, array( 'expect_hash' => $th, 'body' => array( 'layout_id' => 30 ) ), 'bad_layout' ),
	'enabled maybe'       => array( 10, array( 'expect_hash' => $th, 'footer' => array( 'enabled' => 'maybe' ) ), 'bad_value' ),
	'area not an object'  => array( 10, array( 'expect_hash' => $th, 'header' => 0 ), 'bad_value' ),
	'nothing to set'      => array( 10, array( 'expect_hash' => $th ), 'nothing_to_set' ),
	'draft template'      => array( 11, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 0 ) ), 'not_published' ),
	'not a template'      => array( 30, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 0 ) ), 'not_a_template' ),
	'bad layout + good'   => array( 10, array( 'expect_hash' => $th, 'footer' => array( 'enabled' => false ), 'header' => array( 'layout_id' => 22 ) ), 'bad_layout' ),
);
foreach ( $tref as $what => list( $id, $in, $want ) ) {
	$r = d5b_tbt_set( $id, $in );
	check( "tb-template refused: $what ($want)", $want === code( $r ), code( $r ) );
	check( "tb-template refused: $what wrote nothing", msnap() === $ms );
}
$GLOBALS['caps']['edit_post'] = false;
check( 'tb-template refused without edit_post on the template', 'forbidden' === code( d5b_tbt_set( 10, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 0 ) ) ) ) && msnap() === $ms );
$GLOBALS['caps']['edit_post'] = true;
$dr = d5b_tbt_set( 10, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 0 ) ), true );
check( 'tb-template dry run reports and writes nothing', ! empty( $dr['dry_run'] ) && '20' === $dr['changed']['_et_header_layout_id']['from'] && msnap() === $ms );
// The case that started this: the default template back to Divi's own header (no custom layout, still shown), footer hidden.
$ts = d5b_tbt_set( 10, array( 'expect_hash' => $th, 'header' => array( 'layout_id' => 0, 'enabled' => true ), 'footer' => array( 'enabled' => 'off' ) ) );
check( 'tb-template write answers ok', is_array( $ts ) && $ts['ok'], code( $ts ) );
check( 'header layout 0 = Divi\'s own header', '0' === get_post_meta( 10, '_et_header_layout_id', true ) && '1' === get_post_meta( 10, '_et_header_layout_enabled', true ) );
check( 'footer hidden = enabled "0", layout kept', '0' === get_post_meta( 10, '_et_footer_layout_enabled', true ) && '22' === get_post_meta( 10, '_et_footer_layout_id', true ) );
check( 'only the changed meta is reported', array( '_et_header_layout_id', '_et_footer_layout_enabled' ) === array_keys( $ts['changed'] ) );
check( 'conditions untouched', array( 'singular:post_type:page:all' ) === get_post_meta( 10, '_et_use_on' ) );
$t2 = d5b_tbt_get( 10 );
check( 'GET after: header shows Divi\'s own header, footer nothing', 0 === strpos( $t2['areas']['header']['shows'], 'Divi' ) && 'nothing (hidden)' === $t2['areas']['footer']['shows'] && $t2['has_backup'] );
check( 'new hash returned and matches GET', $ts['new_hash'] === $t2['hash'] && $ts['new_hash'] !== $th );
$ms2 = msnap();
check( 'restore dry run writes nothing', ! empty( d5b_tbt_restore( 10, false, true )['dry_run'] ) && msnap() === $ms2 );
$tr = d5b_tbt_restore( 10 );
check( 'tb-template restore puts the template back', is_array( $tr ) && d5b_tbt_get( 10 )['hash'] === $th && '20' === get_post_meta( 10, '_et_header_layout_id', true ) );
d5b_tbt_restore( 10 );
check( 'restore again = the write again (undoable)', '0' === get_post_meta( 10, '_et_header_layout_id', true ) );
d5b_tbt_restore( 10 );
check( 'and back', d5b_tbt_get( 10 )['hash'] === $th );
$ts = d5b_tbt_set( 10, array( 'expect_hash' => $th, 'body' => array( 'enabled' => false ) ) );
update_post_meta( 10, '_et_body_layout_enabled', '1' ); // the Theme Builder saved meanwhile
$ms3 = msnap();
check( 'tb restore refuses after another change (changed_since)', 'changed_since' === code( d5b_tbt_restore( 10 ) ) && msnap() === $ms3 );
$tf = d5b_tbt_restore( 10, true );
check( 'tb restore with force works', is_array( $tf ) && $tf['forced'] );
tb_reset();
check( 'tb restore with no backup: 404', 404 === status( d5b_tbt_restore( 10 ) ) );
$GLOBALS['frozen'] = true;
$ms4 = msnap();
$nf = d5b_tbt_set( 10, array( 'expect_hash' => d5b_tbt_get( 10 )['hash'], 'header' => array( 'enabled' => false ) ) );
check( 'tb write that does not stick: not_saved, template unchanged', 'not_saved' === code( $nf ) && msnap() === $ms4 );
$GLOBALS['frozen'] = 'mangle';
$nm = d5b_tbt_set( 10, array( 'expect_hash' => d5b_tbt_get( 10 )['hash'], 'header' => array( 'layout_id' => 0 ), 'footer' => array( 'enabled' => false ) ) );
check( 'tb write changed on the way: not_saved', 'not_saved' === code( $nm ) );
check( 'and the header layout is put back too', msnap() === $ms4 && '20' === get_post_meta( 10, '_et_header_layout_id', true ) );
$GLOBALS['frozen'] = false;

echo ( $fails ? "FAILED $fails of $n" : "PASS $n checks" ) . ( '' === $divi ? ' (stand-in sanitizers; pass a Divi folder for the real ones)' : ' (Divi\'s real sanitizers)' ) . "\n";
exit( $fails ? 1 : 0 );
