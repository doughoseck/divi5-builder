<?php
/**
 * 2.7.0 Divi read side (inc/divi-read.php): tree, block, interactions and find, as REST routes and as abilities.
 *
 *   php scripts/plugin-divi-read-test.php
 *
 * WordPress stand-ins from plugin-test-stubs.php. Set D5B_PLUGIN_DIR to test another copy (mutation runs).
 * The promises: addresses are those of blocks.js and the write abilities; the hash is md5 of the raw content; a document
 * the caller may not edit, a Theme Builder layout without edit_theme_options, a trashed one and the wrong kind all answer
 * not_found; interactions resolve each target to this document, an own canvas or a global canvas, and report missing
 * targets and untargeted own canvases; find matches setting values (also ones stored JSON-escaped), filters by block,
 * pages through documents site-wide and skips what the caller may not edit; the abilities follow the category switches.
 */
$dir = getenv( 'D5B_PLUGIN_DIR' ) ?: __DIR__ . '/../plugin/divi5-builder';
define( 'D5B_VERSION', '2.7.0' );
require __DIR__ . '/plugin-test-stubs.php';
// As core's get_posts for what divi-read asks: post_type, post_status, numberposts, newest first, and meta_query clauses
// key = value, key EXISTS / NOT EXISTS (relation AND).
function get_posts( $a ) {
	$types = (array) $a['post_type']; $st = (array) $a['post_status']; $rows = array();
	$GLOBALS['T_get_posts'][] = $a;
	foreach ( $GLOBALS['T_posts'] as $p ) {
		if ( ! in_array( $p->post_type, $types, true ) || ! in_array( $p->post_status, $st, true ) ) { continue; }
		$ok = true;
		foreach ( (array) ( $a['meta_query'] ?? array() ) as $k => $cl ) {
			if ( 'relation' === $k || ! is_array( $cl ) ) { continue; }
			$vals = $GLOBALS['T_meta'][ (int) $p->ID ][ $cl['key'] ] ?? array();
			$cmp = $cl['compare'] ?? ( array_key_exists( 'value', $cl ) ? '=' : 'EXISTS' );
			if ( 'NOT EXISTS' === $cmp ) { $ok = $ok && ! $vals; }
			elseif ( 'EXISTS' === $cmp ) { $ok = $ok && (bool) $vals; }
			else { $ok = $ok && in_array( (string) $cl['value'], array_map( 'strval', $vals ), true ); }
		}
		if ( $ok ) { $rows[] = $p; }
	}
	usort( $rows, function ( $x, $y ) { return $y->ID <=> $x->ID; } );
	return array_slice( $rows, 0, (int) ( $a['numberposts'] ?? 5 ) );
}
function metadata_exists( $t, $id, $k ) { return isset( $GLOBALS['T_meta'][ (int) $id ][ $k ] ); }
function maybe_unserialize( $v ) { return $v; }
foreach ( array( 'inc/parts', 'inc/switches', 'inc/blocks-text-fields', 'inc/blocks', 'inc/divi-read', 'inc/abilities/categories', 'inc/abilities/register', 'inc/abilities/secrets', 'inc/abilities/audit', 'inc/abilities/scrub', 'inc/abilities/history', 'inc/abilities/read-content', 'inc/abilities/read-divi', 'parts/page-building' ) as $f ) { require $dir . '/' . $f . '.php'; }

$failed = 0; $n = 0;
function check( $name, $ok, $detail = '' ) { global $failed, $n; $n++; echo ( $ok ? '  PASS  ' : '  FAIL  ' ) . $name . ( ! $ok && '' !== $detail ? "\n          " . substr( is_string( $detail ) ? $detail : json_encode( $detail ), 0, 600 ) : '' ) . "\n"; if ( ! $ok ) { $failed++; } }
function code( $r ) { return is_wp_error( $r ) ? $r->code : ( 'FORBIDDEN' === $r ? 'FORBIDDEN' : null ); }
function status( $r ) { $d = is_wp_error( $r ) ? (array) $r->get_error_data() : array(); return $d['status'] ?? null; }

const EDITOR = array( 'read', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'read_private_posts', 'edit_pages', 'unfiltered_html' );
const ADMIN  = array( 'read', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'read_private_posts', 'manage_options', 'edit_theme_options', 'edit_pages', 'unfiltered_html' );

function site( array $caps ) {
	t_reset(); d5b_audit_install_state( 'reset' ); t_set_caps( $caps ); t_set_multisite( false ); $GLOBALS['T_user_id'] = 3; $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
	foreach ( array( 'et_pb_canvas', 'et_pb_layout', 'et_header_layout', 'et_body_layout', 'et_footer_layout' ) as $t ) { t_add_type( $t, false, false ); }
	t_add_type( 'project', true, true );
	d5b_abilities_set_master( true, 'tester' ); d5b_audit_maybe_install();
	d5b_dr_routes();
}
function route( $key, array $params = array() ) {
	$r = $GLOBALS['T_routes'][ $key ] ?? null;
	if ( null === $r ) { return 'NO ROUTE'; }
	if ( ! call_user_func( $r['permission_callback'], new T_Request( $params ) ) ) { return 'DENIED'; }
	return call_user_func( $r['callback'], new T_Request( $params ) );
}
function call( $name, $in = array() ) {
	$p = d5b_ability_permit( 'divi5-builder/' . $name, $in );
	return true === $p ? d5b_ability_run( 'divi5-builder/' . $name, $in ) : 'FORBIDDEN';
}
function blk( $name, array $attrs, string $inner = null ) {
	$j = json_encode( $attrs ? $attrs : new stdClass(), JSON_UNESCAPED_SLASHES );
	return null === $inner ? "<!-- wp:$name $j /-->" : "<!-- wp:$name $j -->$inner<!-- /wp:$name -->";
}
function page_doc( array $sections ) { return '<!-- wp:divi/placeholder -->' . implode( '', $sections ) . '<!-- /wp:divi/placeholder -->'; }
function ix( $id, $trigger, $effect, $target, $label = '' ) { return array( 'id' => $id, 'enableInteraction' => 'on', 'trigger' => $trigger, 'effect' => $effect, 'target' => array( 'targetClass' => 'et-interaction-target-' . $target, 'label' => '', 'moduleId' => '', 'targetType' => 'module' ), 'triggerClass' => 'et-interaction-trigger-x', 'adminLabel' => $label ); }
function button( $label, $url, array $extra = array() ) {
	return array_replace_recursive( array( 'module' => array( 'meta' => array( 'adminLabel' => array( 'desktop' => array( 'value' => $label ) ) ) ),
		'button' => array( 'innerContent' => array( 'desktop' => array( 'value' => array( 'text' => 'Go', 'linkUrl' => $url ) ) ) ) ), $extra );
}

// A page: section 1 (row > column > text with a "<b>" stored JSON-escaped, a quote button that opens "popA", a button
// linking to a missing target "ghost"), section 2 (hidden, an interaction target of its own "inpage").
$quote = button( 'Quote', '#get-quote', array( 'modulePreset' => array( 'btnpre' ), 'module' => array(
	'advanced' => array( 'htmlAttributes' => array( 'desktop' => array( 'value' => array( 'id' => 'qbtn', 'class' => 'big wide' ) ) ) ),
	'decoration' => array( 'interactionTrigger' => 'trq', 'interactions' => array( 'desktop' => array( 'value' => array( 'interactions' => array( ix( 'i1', 'click', 'addVisibility', 'popA', 'opens' ) ) ) ) ) ) ) ) );
$ghost = button( 'Ghost', '#', array( 'module' => array( 'decoration' => array( 'interactionTrigger' => 'trg', 'interactions' => array( 'desktop' => array( 'value' => array( 'interactions' => array( ix( 'i2', 'click', 'toggleVisibility', 'ghost' ) ) ) ) ) ) ) ) );
$text = array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => 'Say <b>hello</b> to Divi' ) ) ) );
$s1 = blk( 'divi/section', array( 'module' => array( 'meta' => array( 'adminLabel' => array( 'desktop' => array( 'value' => 'Hero' ) ) ) ) ),
	blk( 'divi/row', array(), blk( 'divi/column', array(), blk( 'divi/text', $text ) . blk( 'divi/button', $quote ) . blk( 'divi/button', $ghost ) ) ) );
$s2 = blk( 'divi/section', array( 'module' => array( 'decoration' => array( 'interactionTarget' => 'inpage', 'disabledOn' => array( 'desktop' => array( 'value' => 'on' ), 'phone' => array( 'value' => 'on' ) ) ) ) ), blk( 'divi/row', array(), blk( 'divi/column', array() ) ) );
$PAGE = page_doc( array( $s1, $s2 ) );
// json_encode escapes "<" only with JSON_HEX_TAG; Divi stores it as \u003c: make the text block look like Divi's
$PAGE = str_replace( 'Say <b>hello<\/b> to Divi', 'Say \u003cb\u003ehello\u003c/b\u003e to Divi', $PAGE );
$PAGE = str_replace( 'Say <b>hello</b> to Divi', 'Say \u003cb\u003ehello\u003c/b\u003e to Divi', $PAGE );

// =====================================================================================================
echo "tree\n";
site( ADMIN );
$pg = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
$t = d5b_dr_tree( $pg );
$by = array(); foreach ( $t['nodes'] ?? array() as $nd ) { $by[ $nd['address'] ] = $nd; }
check( 'the hash is md5 of the raw content and the head names the document', is_array( $t ) && md5( $PAGE ) === $t['hash'] && $pg === $t['post_id'] && 'page' === $t['type'] );
check( 'every block has the address blocks.js gives it (the same parser as the write abilities)', array_column( d5b_blocks_tree( $PAGE ), 'address' ) === array_column( $t['nodes'], 'address' ) && 9 === $t['count'] );
check( 'the quote button: label, CSS id and classes, preset, link, trigger id and interaction count', isset( $by['1.1.1.2'] ) && 'Quote' === $by['1.1.1.2']['label'] && 'qbtn' === $by['1.1.1.2']['cssId'] && 'big wide' === $by['1.1.1.2']['cssClass']
	&& array( 'btnpre' ) === $by['1.1.1.2']['presets'] && array( '#get-quote' ) === $by['1.1.1.2']['links'] && 'trq' === $by['1.1.1.2']['interactionTrigger'] && 1 === $by['1.1.1.2']['interactions'], $by['1.1.1.2'] ?? null );
check( 'the second section: its interaction target and the breakpoints it is hidden on', isset( $by['2'] ) && 'inpage' === $by['2']['interactionTarget'] && array( 'desktop', 'phone' ) === $by['2']['hiddenOn'], $by['2'] ?? null );
check( 'a block with nothing to say carries only address, block and chars', isset( $by['1.1'] ) && array( 'address', 'block', 'chars' ) === array_keys( $by['1.1'] ) );
check( 'the route answers exactly what the function does', route( 'GET divi5-builder/v1/divi-read/tree', array( 'id' => $pg ) ) === $t );
site( EDITOR );
$pg = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
$tb = t_add_post( array( 'post_type' => 'et_body_layout', 'post_content' => $PAGE ) );
$tr = t_add_post( array( 'post_type' => 'page', 'post_status' => 'trash', 'post_content' => $PAGE ) );
$at = t_add_post( array( 'post_type' => 'attachment', 'post_content' => $PAGE ) );
$bad = t_add_post( array( 'post_type' => 'page', 'post_content' => '<!-- wp:divi/placeholder --><!-- wp:divi/section {"a":1} -->' ) );
check( 'an editor reads a page', is_array( d5b_dr_tree( $pg ) ) );
check( 'a Theme Builder layout without edit_theme_options, a trashed page, an attachment and a missing id: not_found (404)', 'not_found' === code( d5b_dr_tree( $tb ) ) && 'not_found' === code( d5b_dr_tree( $tr ) ) && 'not_found' === code( d5b_dr_tree( $at ) ) && 'not_found' === code( d5b_dr_tree( 99999 ) ) && 404 === status( d5b_dr_tree( $tb ) ) );
check( 'content that does not parse: unparseable (422)', 'unparseable' === code( d5b_dr_tree( $bad ) ) && 422 === status( d5b_dr_tree( $bad ) ) );
t_set_caps( array( 'read' ) );
check( 'a reader cannot reach the routes at all', 'DENIED' === route( 'GET divi5-builder/v1/divi-read/tree', array( 'id' => $pg ) ) && 'DENIED' === route( 'GET divi5-builder/v1/divi-read/find', array( 'q' => 'x' ) ) );
$big = 5001; $many = ''; for ( $i = 0; $i < $big; $i++ ) { $many .= '<!-- wp:divi/section {} --><!-- /wp:divi/section -->'; }
t_set_caps( ADMIN );
$bp = t_add_post( array( 'post_type' => 'page', 'post_content' => page_doc( array( $many ) ) ) );
$bt = d5b_dr_tree( $bp );
check( 'over 5000 blocks: the first 5000, count is the real number, truncated and the limit are said', is_array( $bt ) && 5000 === count( $bt['nodes'] ) && $big === $bt['count'] && true === ( $bt['truncated'] ?? null ) && 5000 === $bt['limit'] );

// =====================================================================================================
echo "block\n";
site( ADMIN );
$pg = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
$b = d5b_dr_block( $pg, '1.1.1.2' );
check( 'by address: the block, its decoded settings, its interactions and the document hash', is_array( $b ) && 'divi/button' === $b['block'] && '#get-quote' === $b['attrs']['button']['innerContent']['desktop']['value']['linkUrl']
	&& 'popA' === $b['interactions'][0]['target'] && 'addVisibility' === $b['interactions'][0]['effect'] && md5( $PAGE ) === $b['hash'], $b );
check( 'escaped text is returned decoded', '<b>' === substr( d5b_dr_block( $pg, '1.1.1.1' )['attrs']['content']['innerContent']['desktop']['value'], 4, 3 ) );
check( 'by label and by CSS id the same block', d5b_dr_block( $pg, 'label:Quote' )['address'] === '1.1.1.2' && d5b_dr_block( $pg, '#qbtn' )['address'] === '1.1.1.2' );
$c = d5b_dr_block( $pg, '1' );
check( 'a container lists its child blocks', is_array( $c ) && array( array( 'address' => '1.1', 'block' => 'divi/row' ) ) === $c['children'] );
check( 'an address that is not there: not_found (404); not an address: invalid_input (400)', 'not_found' === code( d5b_dr_block( $pg, '9.9' ) ) && 404 === status( d5b_dr_block( $pg, '9.9' ) ) && 400 === status( d5b_dr_block( $pg, 'x..y' ) ) );
check( 'the route answers what the function does', route( 'GET divi5-builder/v1/divi-read/block', array( 'id' => $pg, 'at' => '1.1.1.2' ) ) === $b );

// =====================================================================================================
echo "interactions\n";
site( ADMIN );
$pg = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
// an own canvas holding target popA with a close icon inside; an own canvas nothing targets; a global canvas
$closer = array( 'module' => array( 'decoration' => array( 'interactionTrigger' => 'trc', 'interactions' => array( 'desktop' => array( 'value' => array( 'interactions' => array( ix( 'i3', 'click', 'removeVisibility', 'popA' ) ) ) ) ) ) ) );
$cv = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_title' => 'Quote popup', 'post_content' => page_doc( array( blk( 'divi/section', array( 'module' => array( 'decoration' => array( 'interactionTarget' => 'popA' ) ) ), blk( 'divi/row', array(), blk( 'divi/column', array(), blk( 'divi/icon', $closer ) ) ) ) ) ) ) );
t_add_meta( $cv, '_divi_canvas_parent_post_id', (string) $pg ); t_add_meta( $cv, '_divi_canvas_id', 'uuid-a' );
$cu = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_title' => 'Old popup', 'post_content' => page_doc( array( blk( 'divi/section', array( 'module' => array( 'decoration' => array( 'interactionTarget' => 'oldpop' ) ) ) ) ) ) ) );
t_add_meta( $cu, '_divi_canvas_parent_post_id', (string) $pg );
$cg = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_title' => 'Global', 'post_content' => page_doc( array( blk( 'divi/section', array( 'module' => array( 'decoration' => array( 'interactionTarget' => 'gpop' ) ) ) ) ) ) ) );
$other = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
$co = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_content' => page_doc( array( blk( 'divi/section', array( 'module' => array( 'decoration' => array( 'interactionTarget' => 'popA' ) ) ) ) ) ) ) );
t_add_meta( $co, '_divi_canvas_parent_post_id', (string) $other );
$m = d5b_dr_interactions( $pg );
$trig = array(); foreach ( $m['triggers'] ?? array() as $x ) { $trig[ $x['in'] . ' ' . $x['address'] ] = $x; }
check( 'the quote button\'s target is found in its own canvas (not in another page\'s canvas with the same target id)', isset( $trig['document 1.1.1.2'] ) && array( 'canvas:' . $cv ) === $trig['document 1.1.1.2']['interactions'][0]['found_in'], $m );
check( 'the close icon inside the canvas is a trigger too, and its target is the canvas\'s own section', isset( $trig[ 'canvas:' . $cv . ' 1.1.1.1' ] ) && array( 'canvas:' . $cv ) === $trig[ 'canvas:' . $cv . ' 1.1.1.1' ]['interactions'][0]['found_in'] );
check( 'a target found nowhere is listed as missing', array( 'ghost' ) === $m['missing'] && array() === $trig['document 1.1.1.3']['interactions'][0]['found_in'] );
check( 'the targets defined in the document itself', array( array( 'target' => 'inpage', 'address' => '2', 'block' => 'divi/section', 'label' => '' ) ) === $m['targets'] );
$cvs = array(); foreach ( $m['canvases'] as $x ) { $cvs[ $x['canvas_post_id'] ] = $x; }
check( 'canvases: the two own ones and the global one, never another page\'s; each with its targets and hash', array( $cv, $cu, $cg ) === array_values( array_intersect( array( $cv, $cu, $cg ), array_keys( $cvs ) ) ) && ! isset( $cvs[ $co ] ) && 3 === count( $cvs )
	&& array( 'popA' ) === $cvs[ $cv ]['targets'] && 'uuid-a' === $cvs[ $cv ]['canvas_id'] && true === $cvs[ $cg ]['global'] && false === $cvs[ $cv ]['global'] && md5( get_post( $cv )->post_content ) === $cvs[ $cv ]['hash'], $m['canvases'] );
check( 'the own canvas nothing points into is untargeted (Divi leaves it out of the page); a global one is never listed there', array( $cu ) === $m['untargeted_canvases'] );
check( 'the route answers what the function does', route( 'GET divi5-builder/v1/divi-read/interactions', array( 'id' => $pg ) ) === $m );
// the review's canvas findings: an archive canvas is not global; 201 newer canvases elsewhere do not hide an own one
$ca = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_content' => page_doc( array( blk( 'divi/section', array( 'module' => array( 'decoration' => array( 'interactionTarget' => 'arch' ) ) ) ) ) ) ) );
t_add_meta( $ca, '_divi_canvas_parent_context', 'archive:category' );
for ( $i = 0; $i < 201; $i++ ) { $x = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_content' => page_doc( array() ) ) ); t_add_meta( $x, '_divi_canvas_parent_post_id', (string) $other ); }
$m2 = d5b_dr_interactions( $pg );
$ids2 = array_column( $m2['canvases'], 'canvas_post_id' );
check( 'an archive canvas is neither own nor global here; 201 newer canvases of another page do not push the own one out', ! in_array( $ca, $ids2, true ) && in_array( $cv, $ids2, true ) && in_array( $cg, $ids2, true ) && array( 'ghost' ) === $m2['missing'], array( $ids2, $m2['missing'] ) );
// a canvas needs what its owner needs: an editor without edit_theme_options cannot read a Theme Builder layout's canvas
$lay = t_add_post( array( 'post_type' => 'et_body_layout', 'post_content' => $PAGE ) );
$lc  = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_content' => $PAGE ) ); t_add_meta( $lc, '_divi_canvas_parent_post_id', (string) $lay );
t_set_caps( EDITOR );
check( 'an editor cannot read a Theme Builder layout\'s canvas or an archive canvas (not_found), but can read a page\'s canvas', 'not_found' === code( d5b_dr_tree( $lc ) ) && 'not_found' === code( d5b_dr_tree( $ca ) ) && is_array( d5b_dr_tree( $cv ) ) );
check( 'site-wide find does not show that canvas to the editor either', ! in_array( $lc, array_column( d5b_dr_find( array( 'q' => '#get-quote', 'types' => array( 'et_pb_canvas' ) ) )['documents'], 'post_id' ), true ) );
t_set_caps( ADMIN );
check( 'an administrator reads both', is_array( d5b_dr_tree( $lc ) ) && is_array( d5b_dr_tree( $ca ) ) );

// =====================================================================================================
echo "find\n";
site( ADMIN );
$pg = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
$f = d5b_dr_find( array( 'q' => '#get-quote', 'id' => $pg ) );
check( 'one document, q "#get-quote": the quote button with the setting path and value', is_array( $f ) && 1 === count( $f['documents'] ) && array( array( 'address' => '1.1.1.2', 'block' => 'divi/button', 'label' => 'Quote', 'matches' => array( array( 'path' => '/button/innerContent/desktop/value/linkUrl', 'value' => '#get-quote' ) ) ) ) === $f['documents'][0]['hits'], $f );
check( 'case does not matter', d5b_dr_find( array( 'q' => '#GET-Quote', 'id' => $pg ) )['documents'][0]['hits'][0]['address'] === '1.1.1.2' );
$f2 = d5b_dr_find( array( 'q' => '<b>hello', 'id' => $pg ) );
check( 'a value stored JSON-escaped (\\u003c) is found by its real text', isset( $f2['documents'][0]['hits'][0] ) && '1.1.1.1' === $f2['documents'][0]['hits'][0]['address'], $f2 );
$f3 = d5b_dr_find( array( 'block' => array( 'divi/button' ), 'id' => $pg ) );
check( 'block alone lists every block of that type', array( '1.1.1.2', '1.1.1.3' ) === array_column( $f3['documents'][0]['hits'], 'address' ) );
check( 'q and block together narrow both ways', array( '1.1.1.2' ) === array_column( d5b_dr_find( array( 'q' => 'Quote', 'block' => array( 'divi/button' ), 'id' => $pg ) )['documents'][0]['hits'], 'address' ) );
check( 'neither q nor block, a 201-character q or a bad block name: invalid_input (400)', 'invalid_input' === code( d5b_dr_find( array() ) ) && 'invalid_input' === code( d5b_dr_find( array( 'q' => str_repeat( 'a', 201 ) ) ) ) && 'invalid_input' === code( d5b_dr_find( array( 'block' => array( 'button' ) ) ) ) && 400 === status( d5b_dr_find( array() ) ) );
// site-wide: a page, a Theme Builder layout, a canvas with the link; a plain page without it; a draft and a trashed one
$tbl = t_add_post( array( 'post_type' => 'et_body_layout', 'post_content' => $PAGE ) );
$cnv = t_add_post( array( 'post_type' => 'et_pb_canvas', 'post_content' => $PAGE ) );
$no  = t_add_post( array( 'post_type' => 'page', 'post_content' => page_doc( array( blk( 'divi/section', array() ) ) ) ) );
$trs = t_add_post( array( 'post_type' => 'page', 'post_status' => 'trash', 'post_content' => $PAGE ) );
$nd  = t_add_post( array( 'post_type' => 'post', 'post_content' => 'not divi #get-quote' ) );
$sw = d5b_dr_find( array( 'q' => '#get-quote' ) );
check( 'site-wide: the page, the Theme Builder layout and the canvas; not the page without it, the trashed one or a non-Divi post', array( $pg, $tbl, $cnv ) === array_column( $sw['documents'], 'post_id' ) && false === $sw['has_more'] && 0 === $sw['skipped'], $sw );
check( 'types narrows the scan', array( $tbl ) === array_column( d5b_dr_find( array( 'q' => '#get-quote', 'types' => array( 'et_body_layout' ) ) )['documents'], 'post_id' ) );
check( 'types that are not Divi document types: invalid_input', 'invalid_input' === code( d5b_dr_find( array( 'q' => 'x', 'types' => array( 'attachment', 'nope' ) ) ) ) );
t_set_caps( EDITOR );
$se = d5b_dr_find( array( 'q' => '#get-quote' ) );
check( 'an editor without edit_theme_options: the layout is passed over, neither shown nor counted (skipped counts only documents the caller may read)', array( $pg, $cnv ) === array_column( $se['documents'], 'post_id' ) && 0 === $se['skipped'] );
t_set_caps( ADMIN );
for ( $i = 0; $i < 55; $i++ ) { t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) ); }
// a plain q is filtered by the database, so the page without it is not even read: 50 documents a call, all holding q
$p1 = d5b_dr_find( array( 'q' => '#get-quote', 'types' => array( 'page' ) ) );
$p2 = d5b_dr_find( array( 'q' => '#get-quote', 'types' => array( 'page' ), 'after' => $p1['next_after'] ) );
check( 'paging by cursor: 50 documents a call, has_more and next_after on the first, the rest after it, no overlap, all 56 found', 50 === count( $p1['documents'] ) && true === $p1['has_more'] && false === $p2['has_more'] && 6 === count( $p2['documents'] ) && array() === array_intersect( array_column( $p1['documents'], 'post_id' ), array_column( $p2['documents'], 'post_id' ) ), array( count( $p1['documents'] ), $p1['has_more'], count( $p2['documents'] ) ) );
$blocks = array( 'divi/section', 'divi/row', 'divi/column', 'divi/button', 'divi/text' );
$cap = d5b_dr_find( array( 'block' => $blocks, 'types' => array( 'page' ) ) );
$hits = array_sum( array_map( function ( $d ) { return count( $d['hits'] ); }, $cap['documents'] ) );
check( 'at most 200 matches a call, capped is said, and so is has_more (the rest of that batch is still to read)', 200 === $hits && true === ( $cap['capped'] ?? null ) && true === $cap['has_more'], array( $hits, $cap['has_more'] ) );
// follow next_after to the end: every page document is visited exactly once (the review: 60 docs, only 20 visited)
$seen = array(); $after = 0; $calls = 0;
do { $r = d5b_dr_find( array( 'block' => $blocks, 'types' => array( 'page' ), 'after' => $after ) ); foreach ( $r['documents'] as $d ) { $seen[] = $d['post_id']; } $after = $r['next_after']; $calls++; } while ( $r['has_more'] && $calls < 50 );
$pages_with = array_values( array_filter( array_keys( $GLOBALS['T_posts'] ), function ( $i ) { $p = $GLOBALS['T_posts'][ $i ]; return 'page' === $p->post_type && 'publish' === $p->post_status && false !== strpos( $p->post_content, 'wp:divi/' ); } ) );
check( 'following next_after visits every matching document exactly once, even when calls stop at the 200 cap', $pages_with === $seen, array( count( $pages_with ), count( $seen ) ) );
$t25 = t_add_post( array( 'post_type' => 'page', 'post_content' => page_doc( array( str_repeat( '<!-- wp:divi/section {} --><!-- /wp:divi/section -->', 25 ) ) ) ) );
$one = d5b_dr_find( array( 'block' => array( 'divi/section' ), 'types' => array( 'page' ), 'after' => $t25 - 1 ) );
check( 'site-wide a document with more than 20 matching blocks gives 20 and says truncated', 20 === count( $one['documents'][0]['hits'] ?? array() ) && true === ( $one['documents'][0]['truncated'] ?? null ), $one['documents'][0] ?? null );
check( 'the route takes comma lists for block and types and the cursor, and answers what the function does', route( 'GET divi5-builder/v1/divi-read/find', array( 'q' => '#get-quote', 'block' => 'divi/button,divi/text', 'types' => 'et_body_layout', 'after' => 0 ) ) === d5b_dr_find( array( 'q' => '#get-quote', 'block' => array( 'divi/button', 'divi/text' ), 'types' => array( 'et_body_layout' ), 'after' => 0 ) ) );
// "--" is stored as \u002d\u002d: such a q must not be filtered as plain text (the review: 1 hit with id, 0 site-wide)
$dd = t_add_post( array( 'post_type' => 'page', 'post_content' => page_doc( array( blk( 'divi/text', array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => 'var(--brand-red)' ) ) ) ) ) ) ) ) );
$GLOBALS['T_posts'][ $dd ]->post_content = str_replace( '--brand', '\u002d\u002dbrand', $GLOBALS['T_posts'][ $dd ]->post_content );
check( 'a q containing "--" is found site-wide although it is stored as \\u002d\\u002d', in_array( $dd, array_column( d5b_dr_find( array( 'q' => '--brand-red', 'types' => array( 'page' ), 'after' => $dd - 1 ) )['documents'], 'post_id' ), true ) );
// a long multi-byte value is cut on whole characters (valid UTF-8, json_encode works)
$mb = t_add_post( array( 'post_type' => 'page', 'post_content' => page_doc( array( blk( 'divi/text', array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => str_repeat( 'é€', 200 ) . 'xneedle' . str_repeat( 'ü😀', 200 ) ) ) ) ) ) ) ) ) );
$fm = d5b_dr_find( array( 'q' => 'needle', 'id' => $mb ) );
$v = $fm['documents'][0]['hits'][0]['matches'][0]['value'] ?? '';
check( 'an excerpt of a multi-byte value is valid UTF-8 and holds the match', '' !== $v && false !== strpos( $v, 'needle' ) && 1 === preg_match( '//u', $v ) && false !== json_encode( $fm ), strlen( $v ) );
ini_set( 'pcre.backtrack_limit', '20000000' ); // the stand-in LIKE is a regex; MySQL has no such limit
$big = t_add_post( array( 'post_type' => 'page', 'post_content' => page_doc( array( blk( 'divi/text', array( 'content' => array( 'innerContent' => array( 'desktop' => array( 'value' => 'bigneedle ' . str_repeat( 'a', 1100000 ) ) ) ) ) ) ) ) ) );
$fb = d5b_dr_find( array( 'q' => 'bigneedle', 'types' => array( 'page' ), 'after' => $big - 1 ) );
check( 'site-wide, a document over 1 MB is not parsed and is counted in skipped (read it with id instead)', array() === $fb['documents'] && 1 === $fb['skipped'] && 1 === count( d5b_dr_find( array( 'q' => 'bigneedle', 'id' => $big ) )['documents'][0]['hits'] ) );
// odd input: arrays where text is expected are refused or ignored, never a PHP warning
$warn = array(); set_error_handler( function ( $no, $str ) use ( &$warn ) { $warn[] = $str; return true; } );
$a1 = d5b_dr_find( array( 'q' => array( 'x' ) ) );
$a2 = d5b_dr_find( array( 'block' => array( array( 'divi/text' ) ), 'q' => 'x', 'types' => array( array( 'page' ) ) ) );
$a3 = d5b_dr_block( $pg, array( '1' ) );
restore_error_handler();
check( 'arrays for q, block items, types items and at: invalid_input, and not one PHP warning', 'invalid_input' === code( $a1 ) && 'invalid_input' === code( $a2 ) && 'invalid_input' === code( $a3 ) && array() === $warn, array( code( $a1 ), code( $a2 ), code( $a3 ), $warn ) );

// =====================================================================================================
echo "abilities\n";
site( ADMIN );
$pg = t_add_post( array( 'post_type' => 'page', 'post_content' => $PAGE ) );
$tbl = t_add_post( array( 'post_type' => 'et_body_layout', 'post_content' => $PAGE ) );
add_action( 'wp_abilities_api_categories_init', 'd5b_abilities_register_categories' ); add_action( 'wp_abilities_api_init', 'd5b_abilities_register' );
t_fire( 'wp_abilities_api_categories_init' ); t_fire( 'wp_abilities_api_init' );
$names = array( 'divi-tree', 'divi-block-get', 'divi-interactions', 'divi-find' );
$miss = array(); foreach ( $names as $x ) { if ( ! isset( $GLOBALS['T_abilities'][ 'divi5-builder/' . $x ] ) ) { $miss[] = $x; } }
check( 'the four are registered, read-only', array() === $miss && true === ( $GLOBALS['T_abilities']['divi5-builder/divi-tree']['meta']['annotations']['readonly'] ?? null ), $miss );
check( 'divi-tree answers what the function does (hash, addresses)', ( call( 'divi-tree', array( 'id' => $pg ) )['hash'] ?? '' ) === md5( $PAGE ) && array_column( call( 'divi-tree', array( 'id' => $pg ) )['nodes'], 'address' ) === array_column( d5b_dr_tree( $pg )['nodes'], 'address' ) );
check( 'divi-block-get and divi-interactions run', '1.1.1.2' === ( call( 'divi-block-get', array( 'id' => $pg, 'at' => '1.1.1.2' ) )['address'] ?? null ) && array( 'popA', 'ghost' ) === ( call( 'divi-interactions', array( 'id' => $pg ) )['missing'] ?? null ) );
d5b_abilities_set_category( 'pages', false, false, 'tester' );
check( 'pages category off: a page is not_allowed, a Theme Builder layout still reads (Divi\'s own types need only the divi category)', 'not_allowed' === code( call( 'divi-tree', array( 'id' => $pg ) ) ) && is_array( call( 'divi-tree', array( 'id' => $tbl ) ) ) );
$fa = call( 'divi-find', array( 'q' => '#get-quote' ) );
check( 'divi-find leaves out the types whose category is off', is_array( $fa ) && array( $tbl ) === array_column( $fa['documents'], 'post_id' ) && ! in_array( 'page', $fa['types'], true ), $fa );
check( 'divi-find with only switched-off types: not_allowed', 'not_allowed' === code( call( 'divi-find', array( 'q' => 'x', 'types' => array( 'page' ) ) ) ) );
t_set_caps( array( 'read' ) );
check( 'a reader may not run them', 'FORBIDDEN' === call( 'divi-tree', array( 'id' => $pg ) ) && 'FORBIDDEN' === call( 'divi-find', array( 'q' => 'x' ) ) );

echo "\n" . ( $failed ? "$failed of $n checks FAILED" : "all $n checks passed" ) . "\n";
exit( $failed ? 1 : 0 );
