<?php
/**
 * 2.7.0 read side, learnt from Divi's own MCP server (5.21): look at a Divi document the way the builder sees it without
 * downloading and parsing the whole page on the client. Four reads, each bounded and each with the content hash that a
 * write must name (md5 of the raw content):
 *
 *  - d5b_dr_tree():         every block with its address (the addresses of blocks.js and the divi-* write abilities), its
 *                           admin label, CSS id and classes, presets, links, hidden breakpoints and interaction ids.
 *  - d5b_dr_block():        one block's decoded settings, by address.
 *  - d5b_dr_interactions(): which element opens or hides which, resolved to where each target lives: this document, one
 *                           of its own canvases or a global canvas; targets that exist nowhere; canvases nothing targets
 *                           (Divi leaves those out of the page).
 *  - d5b_dr_find():         blocks whose type and/or any setting value matches, in one document or across every Divi
 *                           document the caller may edit (pages, posts, custom items, Theme Builder layouts, canvases,
 *                           Library items), a page of documents at a time.
 *
 * Who may read: the same rule as an edit. Theme Builder header, body and footer layouts need edit_theme_options, every
 * other document edit_post on that item; one the caller may not edit answers not_found (it does not reveal it exists).
 * Always on (rule 13: access to Divi itself), as REST routes under divi5-builder/v1/divi-read/; the abilities
 * divi-tree, divi-block-get, divi-interactions and divi-find (read-divi.php) call the same functions.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'd5b_dr_tree' ) ) {

	/** Limits, the same order of size as Divi's own MCP reads (5000 nodes, 256 KiB). */
	function d5b_dr_limits(): array {
		return array( 'nodes' => 5000, 'value_chars' => 160, 'find_docs' => 50, 'find_matches_per_doc' => 20, 'find_matches' => 200, 'block_bytes' => 262144, 'doc_bytes' => 4194304 );
	}

	function d5b_dr_tb_types(): array {
		return function_exists( 'd5b_tb_layout_types' ) ? d5b_tb_layout_types() : array( 'et_header_layout', 'et_body_layout', 'et_footer_layout' );
	}

	/** Post types a Divi document can be: Divi's own (layouts, canvases, Library) plus public types other than media. */
	function d5b_dr_doc_types(): array {
		$out = array_merge( array( 'page', 'post', 'et_pb_canvas', 'et_pb_layout' ), d5b_dr_tb_types() );
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $t ) {
			if ( 'attachment' !== $t && ! in_array( $t, $out, true ) ) { $out[] = (string) $t; }
		}
		return $out;
	}

	/** May the current user read this document as Divi content? (the same rule as an edit) */
	function d5b_dr_can_read( $p ): bool {
		if ( ! is_object( $p ) || ! isset( $p->post_type ) ) { return false; }
		if ( in_array( (string) $p->post_type, d5b_dr_tb_types(), true ) ) { return current_user_can( 'edit_theme_options' ); }
		return current_user_can( 'edit_post', (int) $p->ID );
	}

	/** @return WP_Post|WP_Error the document, or not_found (missing, the wrong kind, in the trash, or not the caller's to edit). */
	function d5b_dr_doc( $id ) {
		$id = (int) $id;
		$p  = $id > 0 ? get_post( $id ) : null;
		if ( ! is_object( $p ) || ! in_array( (string) $p->post_type, d5b_dr_doc_types(), true )
			|| in_array( (string) $p->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) || ! d5b_dr_can_read( $p ) ) {
			return new WP_Error( 'not_found', 'No Divi document with that id that you may edit.', array( 'status' => 404 ) );
		}
		if ( strlen( (string) $p->post_content ) > d5b_dr_limits()['doc_bytes'] ) {
			return new WP_Error( 'too_large', 'This document is larger than 4 MB; read it with the content reads instead.', array( 'status' => 413 ) );
		}
		return $p;
	}

	function d5b_dr_head( $p ): array {
		return array( 'post_id' => (int) $p->ID, 'type' => (string) $p->post_type, 'status' => (string) $p->post_status,
			'title' => (string) $p->post_title, 'hash' => md5( (string) $p->post_content ) );
	}

	/** $a[k1][k2]... or null. */
	function d5b_dr_dig( $a, array $path ) {
		foreach ( $path as $k ) {
			if ( ! is_array( $a ) || ! array_key_exists( $k, $a ) ) { return null; }
			$a = $a[ $k ];
		}
		return $a;
	}

	/** Every string value under a key named $key, anywhere in $a (link URLs: button.innerContent..., buttonOne/buttonTwo...). */
	function d5b_dr_values_of( $a, string $key, array &$out, int $max = 4 ): void {
		if ( ! is_array( $a ) || count( $out ) >= $max ) { return; }
		foreach ( $a as $k => $v ) {
			if ( $key === $k && is_string( $v ) && '' !== $v && ! in_array( $v, $out, true ) ) { $out[] = $v; if ( count( $out ) >= $max ) { return; } }
			elseif ( is_array( $v ) ) { d5b_dr_values_of( $v, $key, $out, $max ); }
		}
	}

	/** The interactions saved on a block, flattened. */
	function d5b_dr_block_interactions( array $attrs ): array {
		$list = d5b_dr_dig( $attrs, array( 'module', 'decoration', 'interactions', 'desktop', 'value', 'interactions' ) );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $ix ) {
			if ( ! is_array( $ix ) ) { continue; }
			$cls = (string) d5b_dr_dig( $ix, array( 'target', 'targetClass' ) );
			$out[] = array(
				'id'      => (string) ( $ix['id'] ?? '' ),
				'trigger' => (string) ( $ix['trigger'] ?? '' ),
				'effect'  => (string) ( $ix['effect'] ?? '' ),
				'target'  => 0 === strpos( $cls, 'et-interaction-target-' ) ? substr( $cls, 22 ) : $cls,
				'enabled' => 'off' !== ( $ix['enableInteraction'] ?? 'on' ),
				'label'   => (string) ( $ix['adminLabel'] ?? '' ),
			);
		}
		return $out;
	}

	/** One tree entry: what the builder shows about a block, without its settings. */
	function d5b_dr_node( array $b, int $chars ): array {
		$a = is_array( $b['attrs'] ) ? $b['attrs'] : array();
		$e = array( 'address' => $b['addr'], 'block' => $b['name'] );
		$l = (string) d5b_blocks_label( $b ); if ( '' !== $l ) { $e['label'] = $l; }
		$h = d5b_dr_dig( $a, array( 'module', 'advanced', 'htmlAttributes', 'desktop', 'value' ) );
		if ( is_array( $h ) && isset( $h['id'] ) && is_string( $h['id'] ) && '' !== $h['id'] ) { $e['cssId'] = $h['id']; }
		if ( is_array( $h ) && isset( $h['class'] ) && is_string( $h['class'] ) && '' !== $h['class'] ) { $e['cssClass'] = $h['class']; }
		if ( isset( $a['modulePreset'] ) ) { $e['presets'] = array_values( array_map( 'strval', (array) $a['modulePreset'] ) ); }
		if ( isset( $a['globalModule'] ) && '' !== (string) $a['globalModule'] ) { $e['component'] = (string) $a['globalModule']; }
		$links = array(); d5b_dr_values_of( $a, 'linkUrl', $links );
		$u = d5b_dr_dig( $a, array( 'module', 'advanced', 'link', 'desktop', 'value', 'url' ) );
		if ( is_string( $u ) && '' !== $u && ! in_array( $u, $links, true ) ) { $links[] = $u; }
		if ( $links ) { $e['links'] = $links; }
		$off = d5b_dr_dig( $a, array( 'module', 'decoration', 'disabledOn' ) ); $hid = array();
		foreach ( is_array( $off ) ? $off : array() as $bp => $v ) { if ( is_array( $v ) && 'on' === ( $v['value'] ?? '' ) ) { $hid[] = (string) $bp; } }
		if ( $hid ) { $e['hiddenOn'] = $hid; }
		$t = d5b_dr_dig( $a, array( 'module', 'decoration', 'interactionTarget' ) ); if ( is_string( $t ) && '' !== $t ) { $e['interactionTarget'] = $t; }
		$g = d5b_dr_dig( $a, array( 'module', 'decoration', 'interactionTrigger' ) ); if ( is_string( $g ) && '' !== $g ) { $e['interactionTrigger'] = $g; }
		$n = count( d5b_dr_block_interactions( $a ) ); if ( $n ) { $e['interactions'] = $n; }
		$e['chars'] = $chars;
		return $e;
	}

	/** The flat nodes of a document that parses (WP_Error when it does not), with each block's length in UTF-16 units. */
	function d5b_dr_flat( string $src ) {
		list( $nodes, $errors ) = d5b_blocks_parse_flat( $src );
		if ( $errors ) { return new WP_Error( 'unparseable', 'The content does not parse as Divi blocks: ' . $errors[0], array( 'status' => 422, 'errors' => array_slice( $errors, 0, 5 ) ) ); }
		$sizes = array();
		foreach ( d5b_blocks_tree( $src ) as $t ) { $sizes[ $t['address'] ] = (int) $t['chars']; }
		$out = array();
		foreach ( $nodes as $b ) { if ( null !== $b['addr'] ) { $b['chars'] = $sizes[ $b['addr'] ] ?? -1; $out[] = $b; } }
		return $out;
	}

	/** @return array|WP_Error head + nodes (+ truncated when there were more than the node limit). */
	function d5b_dr_tree( $id ) {
		$p = d5b_dr_doc( $id ); if ( is_wp_error( $p ) ) { return $p; }
		$flat = d5b_dr_flat( (string) $p->post_content ); if ( is_wp_error( $flat ) ) { return $flat; }
		$max = d5b_dr_limits()['nodes']; $nodes = array();
		foreach ( $flat as $i => $b ) { if ( $i >= $max ) { break; } $nodes[] = d5b_dr_node( $b, (int) $b['chars'] ); }
		$out = d5b_dr_head( $p ) + array( 'count' => count( $flat ), 'nodes' => $nodes );
		if ( count( $flat ) > $max ) { $out['truncated'] = true; $out['limit'] = $max; }
		return $out;
	}

	/** @return array|WP_Error head + the block at $at: address, block, its decoded settings, and its child blocks' addresses. */
	function d5b_dr_block( $id, $at ) {
		$p = d5b_dr_doc( $id ); if ( is_wp_error( $p ) ) { return $p; }
		$root = d5b_blocks_parse( (string) $p->post_content );
		if ( is_wp_error( $root ) ) { return new WP_Error( 'unparseable', $root->get_error_message(), array( 'status' => 422 ) ); }
		$b = d5b_blocks_resolve( $root, (string) $at );
		if ( is_wp_error( $b ) ) {
			$d = (array) $b->get_error_data(); $d['status'] = 'not_found' === $b->get_error_code() ? 404 : 400;
			return new WP_Error( $b->get_error_code(), $b->get_error_message(), $d );
		}
		$attrs = is_array( $b['attrs'] ) ? $b['attrs'] : array();
		if ( strlen( (string) json_encode( $attrs ) ) > d5b_dr_limits()['block_bytes'] ) {
			return new WP_Error( 'too_large', 'This block\'s settings are larger than 256 KB; read the document instead.', array( 'status' => 413 ) );
		}
		$kids = array(); d5b_blocks_divi_children( $b, $kids );
		return d5b_dr_head( $p ) + array( 'address' => $b['addr'], 'block' => $b['name'], 'label' => (string) d5b_blocks_label( $b ),
			'attrs' => $attrs, 'interactions' => d5b_dr_block_interactions( $attrs ),
			'children' => array_values( array_map( function ( $k ) { return array( 'address' => $k['addr'], 'block' => $k['name'] ); }, $kids ) ) );
	}

	/** The canvases a document owns (meta _divi_canvas_parent_post_id) and every global one (no parent), newest first. */
	function d5b_dr_canvases_for( int $owner ): array {
		$q = get_posts( array( 'post_type' => 'et_pb_canvas', 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 200,
			'orderby' => 'ID', 'order' => 'DESC', 'suppress_filters' => true ) );
		$out = array();
		foreach ( is_array( $q ) ? $q : array() as $c ) {
			$parent = (int) get_post_meta( (int) $c->ID, '_divi_canvas_parent_post_id', true );
			if ( $parent === $owner || 0 === $parent ) { $out[] = array( 'post' => $c, 'global' => 0 === $parent ); }
		}
		return $out;
	}

	/**
	 * Which element opens or hides which. Targets are looked up in this document, its own canvases and the global ones.
	 * @return array|WP_Error head + triggers, targets, canvases, missing (targets found nowhere), untargeted (canvases
	 *         nothing here points into: Divi does not put them in the page).
	 */
	function d5b_dr_interactions( $id ) {
		$p = d5b_dr_doc( $id ); if ( is_wp_error( $p ) ) { return $p; }
		$flat = d5b_dr_flat( (string) $p->post_content ); if ( is_wp_error( $flat ) ) { return $flat; }
		$where = array(); $triggers = array(); $targets = array();
		$scan = function ( array $nodes, string $in ) use ( &$where, &$triggers, &$targets ) {
			foreach ( $nodes as $b ) {
				$a = is_array( $b['attrs'] ) ? $b['attrs'] : array();
				$t = d5b_dr_dig( $a, array( 'module', 'decoration', 'interactionTarget' ) );
				if ( is_string( $t ) && '' !== $t ) {
					$where[ $t ][] = array( 'in' => $in, 'address' => $b['addr'], 'block' => $b['name'], 'label' => (string) d5b_blocks_label( $b ) );
					if ( 'document' === $in ) { $targets[] = array( 'target' => $t, 'address' => $b['addr'], 'block' => $b['name'], 'label' => (string) d5b_blocks_label( $b ) ); }
				}
				$ix = d5b_dr_block_interactions( $a );
				if ( $ix ) { $triggers[] = array( 'in' => $in, 'address' => $b['addr'], 'block' => $b['name'], 'label' => (string) d5b_blocks_label( $b ), 'interactions' => $ix ); }
			}
		};
		$scan( $flat, 'document' );
		$canvases = array();
		foreach ( d5b_dr_canvases_for( (int) $p->ID ) as $c ) {
			$cp = $c['post'];
			if ( ! d5b_dr_can_read( $cp ) ) { continue; }
			$cf = strlen( (string) $cp->post_content ) <= d5b_dr_limits()['doc_bytes'] ? d5b_dr_flat( (string) $cp->post_content ) : new WP_Error( 'too_large', '' );
			$in = 'canvas:' . (int) $cp->ID;
			$own = array();
			if ( ! is_wp_error( $cf ) ) {
				$scan( $cf, $in );
				foreach ( $cf as $b ) { $t = d5b_dr_dig( is_array( $b['attrs'] ) ? $b['attrs'] : array(), array( 'module', 'decoration', 'interactionTarget' ) ); if ( is_string( $t ) && '' !== $t ) { $own[] = $t; } }
			}
			$canvases[] = array( 'canvas_post_id' => (int) $cp->ID, 'title' => (string) $cp->post_title, 'status' => (string) $cp->post_status,
				'global' => $c['global'], 'canvas_id' => (string) get_post_meta( (int) $cp->ID, '_divi_canvas_id', true ),
				'hash' => md5( (string) $cp->post_content ), 'targets' => array_values( array_unique( $own ) ),
				'parses' => ! is_wp_error( $cf ) );
		}
		// resolve every interaction target; a canvas is "used" when a trigger in this document points into it
		$missing = array(); $used = array();
		foreach ( $triggers as &$tr ) {
			foreach ( $tr['interactions'] as &$ix ) {
				$hits = $where[ $ix['target'] ] ?? array();
				$ix['found_in'] = array_values( array_unique( array_map( function ( $h ) { return $h['in']; }, $hits ) ) );
				if ( ! $hits && '' !== $ix['target'] ) { $missing[ $ix['target'] ] = true; }
				if ( 'document' === $tr['in'] ) { foreach ( $hits as $h ) { if ( 0 === strpos( $h['in'], 'canvas:' ) ) { $used[ $h['in'] ] = true; } } }
			}
			unset( $ix );
		}
		unset( $tr );
		$untargeted = array();
		foreach ( $canvases as $c ) {
			if ( ! $c['global'] && ! isset( $used[ 'canvas:' . $c['canvas_post_id'] ] ) ) { $untargeted[] = $c['canvas_post_id']; }
		}
		return d5b_dr_head( $p ) + array( 'triggers' => $triggers, 'targets' => $targets, 'canvases' => $canvases,
			'missing' => array_keys( $missing ), 'untargeted_canvases' => $untargeted,
			'note' => 'Only this document and its canvases are read: a page also shows its Theme Builder header, body and footer; read those layouts by id. Global canvases are listed whether or not this document uses them.' );
	}

	/** Every string in $a with its JSON pointer path. */
	function d5b_dr_strings( $a, string $path, array &$out, int $max ): void {
		if ( count( $out ) >= $max ) { return; }
		if ( is_array( $a ) ) {
			foreach ( $a as $k => $v ) { d5b_dr_strings( $v, $path . '/' . str_replace( array( '~', '/' ), array( '~0', '~1' ), (string) $k ), $out, $max ); if ( count( $out ) >= $max ) { return; } }
		} elseif ( is_string( $a ) || is_int( $a ) || is_float( $a ) ) {
			$out[] = array( $path, (string) $a );
		}
	}

	/** The matches in one parsed document: block type and/or a setting value containing $q (ASCII case-insensitive). */
	function d5b_dr_find_in( array $flat, string $q, array $blocks, int $max ): array {
		$hits = array(); $lim = d5b_dr_limits()['value_chars'];
		foreach ( $flat as $b ) {
			if ( $blocks && ! in_array( (string) $b['name'], $blocks, true ) ) { continue; }
			$e = array( 'address' => $b['addr'], 'block' => $b['name'] );
			$l = (string) d5b_blocks_label( $b ); if ( '' !== $l ) { $e['label'] = $l; }
			if ( '' === $q ) { $hits[] = $e; }
			else {
				$strs = array(); d5b_dr_strings( is_array( $b['attrs'] ) ? $b['attrs'] : array(), '', $strs, 2000 );
				$m = array();
				foreach ( $strs as $s ) {
					if ( false === stripos( $s[1], $q ) ) { continue; }
					$v = $s[1];
					if ( strlen( $v ) > $lim ) { $pos = stripos( $v, $q ); $st = max( 0, $pos - 40 ); $v = ( $st ? '...' : '' ) . substr( $v, $st, $lim ) . ( $st + $lim < strlen( $s[1] ) ? '...' : '' ); }
					$m[] = array( 'path' => $s[0], 'value' => $v );
					if ( count( $m ) >= 5 ) { break; }
				}
				if ( ! $m ) { continue; }
				$e['matches'] = $m; $hits[] = $e;
			}
			if ( count( $hits ) >= $max ) { break; }
		}
		return $hits;
	}

	/**
	 * Find blocks. In: q (text, 1-200 chars, matched against every setting value), block (one or more block names such as
	 * divi/button), id (one document) or types (post types to scan site-wide; default every Divi document type), page.
	 * At least q or block. Site-wide it reads up to 50 documents per page, oldest first; ask for page + 1 while has_more.
	 * @return array|WP_Error
	 */
	function d5b_dr_find( array $in ) {
		$q = isset( $in['q'] ) ? trim( (string) $in['q'] ) : '';
		$blocks = array();
		foreach ( (array) ( $in['block'] ?? array() ) as $bn ) { $bn = trim( (string) $bn ); if ( '' !== $bn ) { $blocks[] = $bn; } }
		if ( '' === $q && ! $blocks ) { return new WP_Error( 'invalid_input', 'Give q (text to find in settings) or block (a block name such as divi/button), or both.', array( 'status' => 400 ) ); }
		if ( strlen( $q ) > 200 ) { return new WP_Error( 'invalid_input', 'q is at most 200 characters.', array( 'status' => 400 ) ); }
		foreach ( $blocks as $bn ) { if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $bn ) ) { return new WP_Error( 'invalid_input', 'block names look like divi/button.', array( 'status' => 400 ) ); } }
		$L = d5b_dr_limits();
		if ( ! empty( $in['id'] ) ) {
			$p = d5b_dr_doc( $in['id'] ); if ( is_wp_error( $p ) ) { return $p; }
			$flat = d5b_dr_flat( (string) $p->post_content ); if ( is_wp_error( $flat ) ) { return $flat; }
			$hits = d5b_dr_find_in( $flat, $q, $blocks, $L['find_matches'] );
			return array( 'q' => $q, 'block' => $blocks, 'documents' => array( d5b_dr_head( $p ) + array( 'hits' => $hits ) ), 'has_more' => false );
		}
		$types = array();
		$allowed = d5b_dr_doc_types();
		foreach ( (array) ( $in['types'] ?? $allowed ) as $t ) { $t = (string) $t; if ( in_array( $t, $allowed, true ) ) { $types[] = $t; } }
		if ( ! $types ) { return new WP_Error( 'invalid_input', 'types: none of these is a Divi document type here (' . implode( ', ', $allowed ) . ').', array( 'status' => 400 ) ); }
		$page = max( 1, (int) ( $in['page'] ?? 1 ) );
		global $wpdb;
		$ph  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($ph) AND post_status NOT IN ('trash','auto-draft','inherit') AND post_content LIKE %s ORDER BY ID ASC LIMIT %d OFFSET %d",
			array_merge( $types, array( '%' . $wpdb->esc_like( 'wp:divi/' ) . '%', $L['find_docs'] + 1, ( $page - 1 ) * $L['find_docs'] ) ) );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $sql ) );
		$more = count( $ids ) > $L['find_docs']; $ids = array_slice( $ids, 0, $L['find_docs'] );
		// a plain query (letters, digits, a few marks) appears in the raw content as typed, so it can skip documents
		// cheaply; anything else may be JSON-escaped in storage (\u003c, \u0022 ...), so those documents are parsed.
		$plain = '' !== $q && (bool) preg_match( '#^[A-Za-z0-9 _./:\#@-]+$#', $q );
		$docs = array(); $total = 0; $skipped = 0; $capped = false;
		foreach ( $ids as $pid ) {
			$p = get_post( $pid );
			if ( ! is_object( $p ) || ! d5b_dr_can_read( $p ) ) { $skipped++; continue; }
			if ( $plain && false === stripos( (string) $p->post_content, $q ) ) { continue; }
			if ( strlen( (string) $p->post_content ) > $L['doc_bytes'] ) { $skipped++; continue; }
			$flat = d5b_dr_flat( (string) $p->post_content ); if ( is_wp_error( $flat ) ) { $skipped++; continue; }
			$hits = d5b_dr_find_in( $flat, $q, $blocks, min( $L['find_matches_per_doc'], $L['find_matches'] - $total ) );
			if ( ! $hits ) { continue; }
			$docs[] = d5b_dr_head( $p ) + array( 'hits' => $hits );
			$total += count( $hits );
			if ( $total >= $L['find_matches'] ) { $capped = true; break; }
		}
		$out = array( 'q' => $q, 'block' => $blocks, 'types' => $types, 'page' => $page, 'documents' => $docs, 'has_more' => $more, 'skipped' => $skipped );
		if ( $capped ) { $out['capped'] = true; $out['note'] = 'Stopped at ' . $L['find_matches'] . ' matches on this page: narrow q, block or types.'; }
		return $out;
	}

	/** REST: GET divi5-builder/v1/divi-read/{tree|block|interactions|find}. Always on; edit rights checked per document. */
	function d5b_dr_routes(): void {
		$perm = function () { return current_user_can( 'edit_posts' ) || current_user_can( 'edit_theme_options' ); };
		$wrap = function ( $r ) { return $r; }; // an array or a WP_Error with its status, as the other routes answer
		register_rest_route( 'divi5-builder/v1', '/divi-read/tree', array( 'methods' => 'GET', 'permission_callback' => $perm,
			'callback' => function ( $req ) use ( $wrap ) { return $wrap( d5b_dr_tree( (int) $req->get_param( 'id' ) ) ); } ) );
		register_rest_route( 'divi5-builder/v1', '/divi-read/block', array( 'methods' => 'GET', 'permission_callback' => $perm,
			'callback' => function ( $req ) use ( $wrap ) { return $wrap( d5b_dr_block( (int) $req->get_param( 'id' ), (string) $req->get_param( 'at' ) ) ); } ) );
		register_rest_route( 'divi5-builder/v1', '/divi-read/interactions', array( 'methods' => 'GET', 'permission_callback' => $perm,
			'callback' => function ( $req ) use ( $wrap ) { return $wrap( d5b_dr_interactions( (int) $req->get_param( 'id' ) ) ); } ) );
		register_rest_route( 'divi5-builder/v1', '/divi-read/find', array( 'methods' => 'GET', 'permission_callback' => $perm,
			'callback' => function ( $req ) use ( $wrap ) {
				$in = array( 'q' => $req->get_param( 'q' ), 'page' => $req->get_param( 'page' ), 'id' => $req->get_param( 'id' ) );
				$b = $req->get_param( 'block' ); if ( null !== $b && '' !== $b ) { $in['block'] = is_array( $b ) ? $b : explode( ',', (string) $b ); }
				$t = $req->get_param( 'types' ); if ( null !== $t && '' !== $t ) { $in['types'] = is_array( $t ) ? $t : explode( ',', (string) $t ); }
				return $wrap( d5b_dr_find( $in ) );
			} ) );
	}
}
