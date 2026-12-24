<?php
/**
 * 2.6.0: Divi's site-wide settings over REST, for an Application Password.
 *
 * 1. Divi Theme Options and Divi Customizer values. Both live in ONE option, `et_divi` (one row; Divi's
 *    et_get_option() reads it). Divi's own save routes want a cookie nonce (wp-admin's ePanel AJAX, the Customizer,
 *    Divi 5's /divi/v1/outside-vb/theme-options/update with an allowlist of 17 keys), so an Application Password could
 *    not set the logo, the fixed navigation or a header colour. These functions read the option, and write a FEW keys
 *    per call:
 *      - only keys Divi itself defines (inc/divi-options-keys.php, generated from the theme by
 *        scripts/gen-divi-options.js); secrets, Custom CSS and the Integration code fields are not in that list;
 *      - every value cleaned the way Divi cleans it (the Customizer's sanitize_callback, the ePanel's validation_type),
 *        and REFUSED when Divi would store something else than was meant (a colour Divi rejects, "66px" for a number,
 *        a font or a header style Divi does not know). Nothing is written when one value is refused;
 *      - expect_hash = the hash GET returned (over every readable key), 409 stale when the settings changed since;
 *      - the previous values of the keys written are kept (newest 10, plus the first write of each of the last 5 days)
 *        and put back by restore, which refuses when a key changed again since that write (force to override);
 *      - read back after the write: a value that did not stick puts the old option back and answers 500.
 * 2. Theme Builder templates (et_template): which layout a template's header, body and footer use, and whether each is
 *    shown (the eye icon). The same post meta Divi's own Theme Builder save writes (et_theme_builder_store_template):
 *      _et_<area>_layout_id       0 = no custom layout: Divi's own header/footer from Theme Options, or the post content
 *      _et_<area>_layout_enabled  '1' shown, '0' hidden (no header at all, not even Divi's own)
 *    and the template's own _et_enabled. Same guards: expect_hash, previous state kept in post meta, restore.
 *
 * This file only defines functions; the routes are registered in parts/page-building.php.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'd5b_dopt_store' ) ) {

	/** Key-sorted copy (the hash must not depend on the order Divi wrote the keys in). */
	function d5b_dopt_ksort( $v ) {
		if ( ! is_array( $v ) ) { return $v; }
		foreach ( $v as $k => $vv ) { $v[ $k ] = d5b_dopt_ksort( $vv ); }
		ksort( $v );
		return $v;
	}

	function d5b_dopt_err( $code, $message, $status = 400, $extra = array() ) {
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $extra ) );
	}

	/** The whole `et_divi` option, or a WP_Error when this is not a Divi site. */
	function d5b_dopt_store() {
		if ( ! function_exists( 'et_get_option' ) || ( function_exists( 'et_options_stored_in_one_row' ) && ! et_options_stored_in_one_row() ) ) {
			return d5b_dopt_err( 'no_divi', 'Divi (its theme options) is not active on this site', 501 );
		}
		$v = get_option( 'et_divi', array() );
		return is_array( $v ) ? $v : array();
	}

	/** Allowlisted key => value, for the keys the option holds. */
	function d5b_dopt_view( array $store ): array {
		$out = array();
		foreach ( d5b_divi_options_keys() as $k => $info ) {
			if ( array_key_exists( $k, $store ) ) { $out[ $k ] = $store[ $k ]; }
		}
		ksort( $out );
		return $out;
	}

	/** The stale guard: md5 over every readable key (a change to any of them, made anywhere, changes it). */
	function d5b_dopt_hash( array $store ): string {
		return md5( (string) wp_json_encode( d5b_dopt_ksort( d5b_dopt_view( $store ) ) ) );
	}

	/**
	 * GET: keys = null (all) or a list. Unknown names are reported, never read.
	 * @return array|WP_Error
	 */
	function d5b_dopt_get( $keys = null, bool $schema = false ) {
		$store = d5b_dopt_store();
		if ( is_wp_error( $store ) ) { return $store; }
		$all     = d5b_divi_options_keys();
		$want    = ( null === $keys || array() === $keys ) ? array_keys( $all ) : array_values( array_unique( array_map( 'strval', (array) $keys ) ) );
		$unknown = array_values( array_diff( $want, array_keys( $all ) ) );
		$values  = array();
		foreach ( array_intersect( $want, array_keys( $all ) ) as $k ) {
			$info = $all[ $k ];
			$row  = array( 'set' => array_key_exists( $k, $store ), 'value' => array_key_exists( $k, $store ) ? $store[ $k ] : null );
			if ( array_key_exists( 'default', $info ) ) { $row['default'] = $info['default']; }
			if ( $schema ) { $row['info'] = $info; }
			$values[ $k ] = $row;
		}
		ksort( $values );
		$out = array(
			'ok'           => true,
			'hash'         => d5b_dopt_hash( $store ),
			'count'        => count( $values ),
			'keys_from'    => 'Divi ' . d5b_divi_options_keys_version(),
			'values'       => $values,
		);
		if ( $unknown ) {
			$out['unknown'] = $unknown;
			$out['hint']    = d5b_dopt_suggest( $unknown );
		}
		// Names (never values) of what et_divi holds beyond the list: theme data, secrets, keys of another Divi version.
		$out['not_in_list'] = count( array_diff( array_keys( $store ), array_keys( $all ) ) );
		return $out;
	}

	/** For each unknown name, up to 5 listed keys that contain it or share a word with it. */
	function d5b_dopt_suggest( array $unknown ): array {
		$all = array_keys( d5b_divi_options_keys() );
		$out = array();
		foreach ( $unknown as $u ) {
			$words = array_filter( explode( '_', preg_replace( '/^divi_/', '', strtolower( $u ) ) ), function ( $w ) { return strlen( $w ) > 2; } );
			$hits  = array();
			foreach ( $all as $k ) {
				if ( false !== strpos( $k, $u ) ) { $hits[ $k ] = 9; continue; }
				$n = 0;
				foreach ( $words as $w ) { if ( false !== strpos( $k, $w ) ) { $n++; } }
				if ( $n ) { $hits[ $k ] = $n; }
			}
			arsort( $hits );
			$out[ $u ] = array_slice( array_keys( $hits ), 0, 5 );
		}
		return $out;
	}

	/** true / false from what a caller may send for a switch, or null when it is not a switch value. */
	function d5b_dopt_bool( $v ) {
		if ( is_bool( $v ) ) { return $v; }
		if ( is_int( $v ) && ( 0 === $v || 1 === $v ) ) { return 1 === $v; }
		$s = strtolower( trim( (string) $v ) );
		if ( in_array( $s, array( 'on', 'true', '1', 'yes' ), true ) ) { return true; }
		if ( in_array( $s, array( 'off', 'false', '0', 'no' ), true ) ) { return false; }
		return null;
	}

	/**
	 * The value Divi would store for $key, or a WP_Error naming why it is refused. What Divi does with the value:
	 * the Customizer's sanitize_callback (Divi's own functions), or the ePanel save's cleaning for its control type.
	 * A value Divi would turn into something else (empty, false, a fallback) is refused, never stored.
	 */
	function d5b_dopt_clean( string $key, $value, array $info ) {
		$refuse = function ( $why ) use ( $key ) { return d5b_dopt_err( 'invalid_value', $key . ': ' . $why ); };
		if ( is_array( $value ) && ! in_array( $info['type'] ?? '', array( 'checkboxes', 'different_checkboxes' ), true ) ) {
			return $refuse( 'a list is not a value for this setting' );
		}
		if ( is_object( $value ) || null === $value ) { return $refuse( 'no value' ); }
		$src  = $info['src'] ?? '';
		$type = $info['type'] ?? '';

		if ( 'customizer' === $src ) {
			$cb = $info['sanitize'] ?? '';
			if ( 'wp_validate_boolean' === $cb || 'checkbox' === $type ) {
				$b = d5b_dopt_bool( $value );
				// The Customizer stores a real boolean; Divi compares with true === et_get_option( ... ).
				return null === $b ? $refuse( 'expects on/off (true/false)' ) : $b;
			}
			if ( in_array( $cb, array( 'absint', 'et_sanitize_int_number', 'et_sanitize_float_number' ), true ) ) {
				if ( ! is_numeric( $value ) ) { return $refuse( 'expects a plain number (no unit): ' . wp_json_encode( $value ) ); }
				if ( 'absint' === $cb && (float) $value < 0 ) { return $refuse( 'expects a number of 0 or more' ); }
				return 'et_sanitize_float_number' === $cb ? (float) $value : (int) $value;
			}
			$value = (string) $value;
			// Only cleaners that exist and are known to take one value are called. A callback this plugin does not know
			// (a newer Divi) falls back to plain text.
			$known = array( 'et_sanitize_alpha_color', 'sanitize_hex_color', 'et_sanitize_font_choices', 'et_sanitize_font_style',
				'et_sanitize_yes_no', 'et_sanitize_left_right', 'et_sanitize_font_icon', 'et_sanitize_global_font_weight',
				'et_divi_global_font_style', 'et_sanitize_color_scheme', 'et_sanitize_html_input_text', 'et_sanitize_footer_column',
				'sanitize_email', 'et_sanitize_header_style', 'et_sanitize_dropdown_animation', 'sanitize_text_field' );
			if ( ! in_array( $cb, $known, true ) || ! function_exists( $cb ) ) {
				if ( in_array( $cb, $known, true ) && 0 === strpos( $cb, 'et_' ) ) {
					return d5b_dopt_err( 'divi_missing', 'Divi\'s ' . $cb . '() is not loaded, so ' . $key . ' cannot be checked the way Divi checks it', 501 );
				}
				$cb = 'sanitize_text_field';
			}
			if ( '' === $value ) {
				// Empty = "no value": Divi falls back to its default. Colours and text may be cleared, a choice may not.
				return in_array( $cb, array( 'et_sanitize_alpha_color', 'sanitize_hex_color', 'et_sanitize_html_input_text', 'sanitize_text_field', 'sanitize_email', 'et_sanitize_font_style' ), true ) ? '' : $refuse( 'cannot be empty' );
			}
			$clean = call_user_func( $cb, $value );
			if ( false === $clean || null === $clean || '' === $clean ) {
				return $refuse( 'Divi does not accept ' . wp_json_encode( $value ) . ( isset( $info['choices'] ) ? ' (choices: ' . implode( ', ', $info['choices'] ) . ')' : '' ) );
			}
			// A colour Divi only reformats (spaces removed) is accepted as Divi stores it; any other change is a refusal.
			if ( (string) $clean !== $value && str_replace( ' ', '', $value ) !== (string) $clean ) {
				return $refuse( 'Divi would store ' . wp_json_encode( $clean ) . ' instead of ' . wp_json_encode( $value ) );
			}
			return $clean;
		}

		// ---- Theme Options (ePanel), as epanel/core_functions.php saves each control type
		if ( 'checkbox' === $type || 'checkbox2' === $type ) {
			$b = d5b_dopt_bool( $value );
			if ( null === $b ) { return $refuse( 'expects on/off' ); }
			return $b ? 'on' : ( empty( $info['builder_field'] ) ? 'false' : 'off' );
		}
		if ( 'checkboxes' === $type ) {
			if ( ! is_array( $value ) ) { return $refuse( 'expects a list' ); }
			return ( 'sanitize_text_field' === ( $info['value_sanitize'] ?? '' ) ) ? array_map( 'sanitize_text_field', array_map( 'strval', $value ) ) : array_map( 'intval', $value );
		}
		if ( 'different_checkboxes' === $type ) {
			if ( ! is_array( $value ) ) { return $refuse( 'expects a list' ); }
			return array_values( array_map( 'sanitize_text_field', array_map( 'wp_strip_all_tags', array_map( 'strval', $value ) ) ) );
		}
		$value = (string) $value;
		if ( 'upload' === $type ) {
			if ( '' === $value ) { return ''; }
			$u = esc_url_raw( $value );
			return ( '' === $u || $u !== $value ) ? $refuse( 'expects a full URL (http or https), got ' . wp_json_encode( $value ) ) : $u;
		}
		if ( 'select' === $type ) {
			if ( in_array( $info['array_for'] ?? '', array( 'pages', 'categories' ), true ) ) {
				return is_numeric( $value ) ? (int) $value : $refuse( 'expects an id' );
			}
			if ( isset( $info['choices'] ) && ! in_array( $value, $info['choices'], true ) ) {
				return $refuse( 'expects one of: ' . implode( ', ', $info['choices'] ) );
			}
			$c = sanitize_text_field( $value );
			return $c === $value ? $c : $refuse( 'contains markup or line breaks' );
		}
		$vt = $info['validation'] ?? '';
		if ( 'number' === $vt ) {
			return ( is_numeric( $value ) && (string) (int) $value === trim( $value ) ) ? (int) $value : $refuse( 'expects a whole number' );
		}
		if ( 'url' === $vt ) {
			if ( '' === $value ) { return ''; }
			$u = esc_url_raw( $value );
			return ( '' === $u || $u !== $value ) ? $refuse( 'expects a full URL, got ' . wp_json_encode( $value ) ) : $u;
		}
		if ( 'date_format' === $vt ) { return sanitize_option( 'date_format', $value ); }
		if ( 'nohtml' === $vt ) {
			$c = ( 'textarea' === $type ) ? wp_strip_all_tags( $value ) : stripslashes( wp_filter_nohtml_kses( $value ) );
			return $c === $value ? $c : $refuse( 'no HTML allowed here' );
		}
		// ePanel text without a validation type: Divi keeps what wp_kses_post keeps.
		$c = wp_kses_post( $value );
		return $c === $value ? $c : $refuse( 'Divi would strip part of this HTML' );
	}

	function d5b_dopt_backup_push( array $entry ): void {
		$list = get_option( 'd5b_dopt_backups', array() );
		$list = is_array( $list ) ? $list : array();
		$day  = gmdate( 'Y-m-d' );
		$pinned = false;
		foreach ( $list as $b ) { if ( ! empty( $b['pinned'] ) && 0 === strpos( (string) ( $b['time'] ?? '' ), $day ) ) { $pinned = true; } }
		if ( ! $pinned ) { $entry['pinned'] = true; }
		array_unshift( $list, $entry );
		$kept = array(); $roll = 0; $pins = 0;
		foreach ( $list as $b ) {
			if ( ! empty( $b['pinned'] ) ) { if ( $pins < 5 ) { $kept[] = $b; $pins++; } continue; }
			if ( $roll < 10 ) { $kept[] = $b; $roll++; }
		}
		update_option( 'd5b_dopt_backups', $kept, false );
	}

	/**
	 * Write $changes (key => value or the marker array( '__unset' => true )) into et_divi in ONE update, read back,
	 * put the old option back when anything did not stick. Clears Divi's static CSS files (the Customizer CSS is one).
	 * @return true|WP_Error
	 */
	function d5b_dopt_apply( array $store, array $changes ) {
		$new = $store;
		foreach ( $changes as $k => $v ) {
			if ( is_array( $v ) && ! empty( $v['__unset'] ) ) { unset( $new[ $k ] ); } else { $new[ $k ] = $v; }
		}
		update_option( 'et_divi', $new );
		wp_cache_delete( 'et_divi', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$back = get_option( 'et_divi', array() );
		$bad  = array();
		foreach ( $changes as $k => $v ) {
			$unset = is_array( $v ) && ! empty( $v['__unset'] );
			if ( $unset ? array_key_exists( $k, (array) $back ) : ( ! is_array( $back ) || ! array_key_exists( $k, $back ) || $back[ $k ] !== $v ) ) { $bad[] = $k; }
		}
		if ( $bad ) {
			update_option( 'et_divi', $store );
			return d5b_dopt_err( 'not_saved', 'WordPress did not keep ' . implode( ', ', $bad ) . '; the previous settings were put back', 500, array( 'keys' => $bad ) );
		}
		// Divi caches the option in a global for the rest of the request.
		if ( isset( $GLOBALS['et_theme_options'] ) ) { $GLOBALS['et_theme_options'] = $back; }
		return true;
	}

	function d5b_dopt_clear_caches(): bool {
		$cleared = false;
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			ET_Core_PageResource::remove_static_resources( 'all', 'all' );
			$cleared = true;
		}
		// 2.7.0: Theme Options and templates shape every page: clear the cached pages too (Divi's own 'all' clear does not).
		if ( function_exists( 'd5b_purge_page_cache' ) ) { d5b_purge_page_cache( 0 ); }
		return $cleared;
	}

	/**
	 * POST: { set: { key: value, ... } (1 to 25 keys), expect_hash, dry_run? }
	 * @return array|WP_Error
	 */
	function d5b_dopt_set( $set, ?string $expect, bool $dry = false ) {
		if ( ! is_array( $set ) || ! $set || array_values( $set ) === $set ) { return d5b_dopt_err( 'no_set', 'set must be an object of key => value' ); }
		if ( count( $set ) > 25 ) { return d5b_dopt_err( 'too_many', 'at most 25 keys per call (sent ' . count( $set ) . ')' ); }
		$store = d5b_dopt_store();
		if ( is_wp_error( $store ) ) { return $store; }
		$all     = d5b_divi_options_keys();
		$unknown = array_values( array_diff( array_map( 'strval', array_keys( $set ) ), array_keys( $all ) ) );
		if ( $unknown ) {
			return d5b_dopt_err( 'unknown_key', 'not a Divi setting this plugin may write: ' . implode( ', ', $unknown ), 400, array( 'hint' => d5b_dopt_suggest( $unknown ) ) );
		}
		$current = d5b_dopt_hash( $store );
		$expect  = strtolower( (string) $expect );
		if ( '' === $expect ) { return d5b_dopt_err( 'expect_hash_required', 'send expect_hash = the hash divi-options GET returned' ); }
		if ( ! hash_equals( $current, $expect ) ) {
			return d5b_dopt_err( 'stale', 'Divi\'s settings changed since they were read (saved in Theme Options or the Customizer?). Read them again.', 409, array( 'current_hash' => $current ) );
		}
		$clean = array(); $errors = array();
		foreach ( $set as $k => $v ) {
			$c = d5b_dopt_clean( (string) $k, $v, $all[ $k ] );
			if ( is_wp_error( $c ) ) {
				if ( 'divi_missing' === $c->get_error_code() ) { return $c; }
				$errors[ $k ] = $c->get_error_message();
				continue;
			}
			$clean[ $k ] = $c;
		}
		if ( $errors ) { return d5b_dopt_err( 'invalid_value', 'nothing was written: ' . implode( '; ', $errors ), 400, array( 'keys' => $errors ) ); }
		$changes = array(); $unchanged = array(); $report = array();
		foreach ( $clean as $k => $v ) {
			$was_set = array_key_exists( $k, $store );
			if ( $was_set && $store[ $k ] === $v ) { $unchanged[] = $k; continue; }
			$changes[ $k ] = $v;
			$report[ $k ]  = array( 'from' => $was_set ? $store[ $k ] : null, 'was_set' => $was_set, 'to' => $v );
		}
		$out = array( 'ok' => true, 'changed' => $report, 'unchanged' => $unchanged, 'current_hash' => $current );
		if ( $dry ) { $out['dry_run'] = true; return $out; }
		if ( ! $changes ) { $out['new_hash'] = $current; $out['note'] = 'nothing to change'; return $out; }
		$before = array();
		foreach ( $changes as $k => $v ) { $before[ $k ] = array( 'set' => array_key_exists( $k, $store ), 'value' => $store[ $k ] ?? null ); }
		$w = d5b_dopt_apply( $store, $changes );
		if ( is_wp_error( $w ) ) { return $w; }
		d5b_dopt_backup_push( array( 'time' => gmdate( 'c' ), 'user' => get_current_user_id(), 'before' => $before, 'after' => $changes ) );
		$out['new_hash']                 = d5b_dopt_hash( get_option( 'et_divi', array() ) );
		$out['backup']                   = 'divi-options-restore --index 0 puts these keys back';
		$out['static_css_cache_cleared'] = d5b_dopt_clear_caches();
		return $out;
	}

	/** GET backups: what each kept write changed (keys only) and when. */
	function d5b_dopt_backups(): array {
		$out = array();
		foreach ( (array) get_option( 'd5b_dopt_backups', array() ) as $i => $b ) {
			$out[] = array( 'index' => $i, 'time' => $b['time'] ?? '', 'user' => $b['user'] ?? 0, 'keys' => array_keys( (array) ( $b['after'] ?? array() ) ), 'firstOfDay' => ! empty( $b['pinned'] ) );
		}
		return array( 'ok' => true, 'backups' => $out );
	}

	/**
	 * POST restore { index, force? }: put the keys of that write back as they were before it. Refused (409) when one of
	 * them changed again since (someone saved Theme Options), unless force. The values replaced are kept as backup 0, so
	 * a restore is undone by restoring index 0.
	 * @return array|WP_Error
	 */
	function d5b_dopt_restore( int $index, bool $force = false, bool $dry = false ) {
		$list = get_option( 'd5b_dopt_backups', array() );
		if ( ! is_array( $list ) || ! isset( $list[ $index ] ) || ! is_array( $list[ $index ]['before'] ?? null ) ) { return d5b_dopt_err( 'no_backup', "no divi-options backup $index", 404 ); }
		$b     = $list[ $index ];
		$store = d5b_dopt_store();
		if ( is_wp_error( $store ) ) { return $store; }
		$moved = array();
		foreach ( (array) $b['after'] as $k => $v ) {
			$unset = is_array( $v ) && ! empty( $v['__unset'] );
			$now   = array_key_exists( $k, $store );
			if ( $unset ? $now : ( ! $now || $store[ $k ] !== $v ) ) { $moved[] = $k; }
		}
		if ( $moved && ! $force ) {
			return d5b_dopt_err( 'changed_since', 'changed again since that write: ' . implode( ', ', $moved ) . '. Restoring would undo that too; send force to do it anyway.', 409, array( 'keys' => $moved ) );
		}
		$changes = array(); $before = array();
		foreach ( $b['before'] as $k => $was ) {
			$changes[ $k ] = empty( $was['set'] ) ? array( '__unset' => true ) : $was['value'];
			$before[ $k ]  = array( 'set' => array_key_exists( $k, $store ), 'value' => $store[ $k ] ?? null );
		}
		$out = array( 'ok' => true, 'restoredFrom' => $b['time'] ?? '', 'keys' => array_keys( $changes ), 'forced' => (bool) ( $moved && $force ) );
		if ( $dry ) { $out['dry_run'] = true; $out['would_set'] = $changes; return $out; }
		$w = d5b_dopt_apply( $store, $changes );
		if ( is_wp_error( $w ) ) { return $w; }
		d5b_dopt_backup_push( array( 'time' => gmdate( 'c' ), 'user' => get_current_user_id(), 'before' => $before, 'after' => $changes, 'restore_of' => $b['time'] ?? '' ) );
		$out['new_hash']                 = d5b_dopt_hash( get_option( 'et_divi', array() ) );
		$out['note']                     = 'the values just replaced are now backup 0 (restore index 0 to undo)';
		$out['static_css_cache_cleared'] = d5b_dopt_clear_caches();
		return $out;
	}
}

/* ---------------------------------------------------------------------------------------------------------------
 * Theme Builder templates: header / body / footer of one et_template.
 * ------------------------------------------------------------------------------------------------------------- */
if ( ! function_exists( 'd5b_tbt_state' ) ) {

	function d5b_tbt_areas(): array {
		return array( 'header' => 'et_header_layout', 'body' => 'et_body_layout', 'footer' => 'et_footer_layout' );
	}

	/** The meta this route writes, as stored ('' when missing). The hash is over this plus the template's conditions. */
	function d5b_tbt_state( int $id ): array {
		$s = array( '_et_enabled' => (string) get_post_meta( $id, '_et_enabled', true ) );
		foreach ( d5b_tbt_areas() as $area => $type ) {
			$s[ "_{$type}_id" ]      = (string) get_post_meta( $id, "_{$type}_id", true );
			$s[ "_{$type}_enabled" ] = (string) get_post_meta( $id, "_{$type}_enabled", true );
		}
		return $s;
	}

	function d5b_tbt_hash( int $id ): string {
		$h = d5b_tbt_state( $id );
		$h['_et_use_on']       = array_values( (array) get_post_meta( $id, '_et_use_on', false ) );
		$h['_et_exclude_from'] = array_values( (array) get_post_meta( $id, '_et_exclude_from', false ) );
		$h['_et_default']      = (string) get_post_meta( $id, '_et_default', true );
		return md5( (string) wp_json_encode( d5b_dopt_ksort( $h ) ) );
	}

	function d5b_tbt_post( int $id ) {
		$p = get_post( $id );
		if ( ! $p || 'et_template' !== $p->post_type ) {
			return d5b_dopt_err( 'not_a_template', 'id is not a Theme Builder template (et_template); tb-list shows them', 404 );
		}
		return $p;
	}

	/** Theme Builder post state: is this template in the LIVE Theme Builder, and is there an unsaved Theme Builder draft? */
	function d5b_tbt_live_info( int $id ): array {
		$out = array();
		if ( function_exists( 'et_theme_builder_get_theme_builder_template_ids' ) ) {
			$out['in_live_theme_builder'] = in_array( $id, et_theme_builder_get_theme_builder_template_ids( true ), true );
		}
		if ( function_exists( 'et_theme_builder_get_theme_builder_post_id' ) ) {
			$draft = (int) et_theme_builder_get_theme_builder_post_id( false, false );
			$out['theme_builder_has_unsaved_draft'] = $draft > 0;
		}
		return $out;
	}

	/** GET /tb-template?id= */
	function d5b_tbt_get( int $id ) {
		$p = d5b_tbt_post( $id );
		if ( is_wp_error( $p ) ) { return $p; }
		$areas = array();
		foreach ( d5b_tbt_areas() as $area => $type ) {
			$lid     = (int) get_post_meta( $id, "_{$type}_id", true );
			$enabled = '1' === (string) get_post_meta( $id, "_{$type}_enabled", true );
			$row     = array( 'layout_id' => $lid, 'enabled' => $enabled );
			if ( $lid ) {
				$l = get_post( $lid );
				$row['layout_title']  = $l ? $l->post_title : null;
				$row['layout_status'] = $l ? $l->post_status : 'missing';
			}
			$row['shows'] = ! $enabled ? 'nothing (hidden)' : ( $lid ? 'the custom layout' : ( 'body' === $area ? 'the page content' : 'Divi\'s own ' . $area . ' (Theme Options and Customizer)' ) );
			$areas[ $area ] = $row;
		}
		return array_merge( array(
			'ok'           => true,
			'id'           => $id,
			'title'        => $p->post_title,
			'status'       => $p->post_status,
			'default'      => '1' === (string) get_post_meta( $id, '_et_default', true ),
			'enabled'      => '1' === (string) get_post_meta( $id, '_et_enabled', true ),
			'use_on'       => array_values( (array) get_post_meta( $id, '_et_use_on', false ) ),
			'exclude_from' => array_values( (array) get_post_meta( $id, '_et_exclude_from', false ) ),
			'areas'        => $areas,
			'hash'         => d5b_tbt_hash( $id ),
			'has_backup'   => metadata_exists( 'post', $id, '_d5b_prev_template' ),
		), d5b_tbt_live_info( $id ) );
	}

	function d5b_tbt_clear_caches(): bool {
		$cleared = d5b_dopt_clear_caches();
		if ( function_exists( 'et_theme_builder_clear_wp_cache' ) ) { et_theme_builder_clear_wp_cache( 'all' ); }
		return $cleared;
	}

	/** Write $target (meta => string) and keep what it replaced. */
	function d5b_tbt_put( int $id, array $target, array $before ) {
		foreach ( $target as $k => $v ) {
			if ( '' === $v ) { delete_post_meta( $id, $k ); } else { update_post_meta( $id, $k, $v ); }
		}
		$after = d5b_tbt_state( $id );
		$bad   = array();
		foreach ( $target as $k => $v ) { if ( $after[ $k ] !== $v ) { $bad[] = $k; } }
		if ( $bad ) {
			foreach ( $before as $k => $v ) { if ( '' === $v ) { delete_post_meta( $id, $k ); } else { update_post_meta( $id, $k, $v ); } }
			return d5b_dopt_err( 'not_saved', 'WordPress did not keep ' . implode( ', ', $bad ) . '; the template was put back', 500 );
		}
		update_post_meta( $id, '_d5b_prev_template', wp_slash( wp_json_encode( $before ) ) );
		update_post_meta( $id, '_d5b_prev_template_after', wp_slash( wp_json_encode( $after ) ) );
		update_post_meta( $id, '_d5b_prev_template_saved_at', gmdate( 'c' ) );
		return $after;
	}

	/**
	 * POST /tb-template { id, expect_hash, header?: { layout_id?, enabled? }, body?, footer?, enabled?, dry_run? }
	 * layout_id 0 = no custom layout (Divi's own header/footer); enabled false = hidden. Only what is sent changes.
	 * @return array|WP_Error
	 */
	function d5b_tbt_set( int $id, array $in, bool $dry = false ) {
		$p = d5b_tbt_post( $id );
		if ( is_wp_error( $p ) ) { return $p; }
		if ( ! current_user_can( 'edit_post', $id ) ) { return d5b_dopt_err( 'forbidden', 'cannot edit this template', 403 ); }
		if ( 'publish' !== $p->post_status ) { return d5b_dopt_err( 'not_published', 'template is ' . $p->post_status . ', not in use; Divi only reads published templates', 409 ); }
		$expect = strtolower( (string) ( $in['expect_hash'] ?? '' ) );
		if ( '' === $expect ) { return d5b_dopt_err( 'expect_hash_required', 'send expect_hash = the hash tb-template GET returned' ); }
		$current = d5b_tbt_hash( $id );
		if ( ! hash_equals( $current, $expect ) ) {
			return d5b_dopt_err( 'stale', 'template changed since it was read (saved in the Theme Builder?). Read it again.', 409, array( 'current_hash' => $current ) );
		}
		$before = d5b_tbt_state( $id );
		$target = array();
		if ( array_key_exists( 'enabled', $in ) ) {
			$b = d5b_dopt_bool( $in['enabled'] );
			if ( null === $b ) { return d5b_dopt_err( 'bad_value', 'enabled expects true/false' ); }
			$target['_et_enabled'] = $b ? '1' : '0';
		}
		$any = false;
		foreach ( d5b_tbt_areas() as $area => $type ) {
			if ( ! array_key_exists( $area, $in ) ) { continue; }
			$any = true;
			$a   = $in[ $area ];
			if ( ! is_array( $a ) || ( ! array_key_exists( 'layout_id', $a ) && ! array_key_exists( 'enabled', $a ) ) ) {
				return d5b_dopt_err( 'bad_value', $area . ' expects { layout_id?, enabled? }' );
			}
			if ( array_key_exists( 'layout_id', $a ) ) {
				if ( ! is_numeric( $a['layout_id'] ) || (int) $a['layout_id'] < 0 ) { return d5b_dopt_err( 'bad_value', $area . '.layout_id expects 0 or a layout id' ); }
				$lid = (int) $a['layout_id'];
				if ( $lid ) {
					// As Divi's own save: a layout of the wrong type, or not published, is not used.
					$l = get_post( $lid );
					if ( ! $l || $type !== $l->post_type || 'publish' !== $l->post_status ) {
						return d5b_dopt_err( 'bad_layout', $area . '.layout_id ' . $lid . ' is not a published ' . $type . ' (tb-list shows the layouts)' );
					}
				}
				$target[ "_{$type}_id" ] = (string) $lid;
			}
			if ( array_key_exists( 'enabled', $a ) ) {
				$b = d5b_dopt_bool( $a['enabled'] );
				if ( null === $b ) { return d5b_dopt_err( 'bad_value', $area . '.enabled expects true/false' ); }
				$target[ "_{$type}_enabled" ] = $b ? '1' : '0';
			}
		}
		if ( ! $any && ! array_key_exists( 'enabled', $in ) ) { return d5b_dopt_err( 'nothing_to_set', 'send header, body, footer and/or enabled' ); }
		$changes = array();
		foreach ( $target as $k => $v ) { if ( $before[ $k ] !== $v ) { $changes[ $k ] = array( 'from' => $before[ $k ], 'to' => $v ); } }
		$out = array_merge( array( 'ok' => true, 'id' => $id, 'changed' => $changes, 'current_hash' => $current ), d5b_tbt_live_info( $id ) );
		if ( $dry ) { $out['dry_run'] = true; return $out; }
		if ( ! $changes ) { $out['new_hash'] = $current; $out['note'] = 'nothing to change'; return $out; }
		$r = d5b_tbt_put( $id, array_intersect_key( $target, $changes ), array_intersect_key( $before, $changes ) );
		if ( is_wp_error( $r ) ) { return $r; }
		$out['new_hash']                 = d5b_tbt_hash( $id );
		$out['static_css_cache_cleared'] = d5b_tbt_clear_caches();
		$out['backup']                   = 'tb-template-restore ' . $id . ' puts these back';
		return $out;
	}

	/**
	 * POST /tb-template-restore { id, force?, dry_run? }: put back what the last tb-template write replaced. Refused (409)
	 * when the template changed again since that write, unless force. Undoable: the values replaced become the backup.
	 */
	function d5b_tbt_restore( int $id, bool $force = false, bool $dry = false ) {
		$p = d5b_tbt_post( $id );
		if ( is_wp_error( $p ) ) { return $p; }
		if ( ! current_user_can( 'edit_post', $id ) ) { return d5b_dopt_err( 'forbidden', 'cannot edit this template', 403 ); }
		$prev  = json_decode( (string) get_post_meta( $id, '_d5b_prev_template', true ), true );
		$after = json_decode( (string) get_post_meta( $id, '_d5b_prev_template_after', true ), true );
		if ( ! is_array( $prev ) || ! $prev ) { return d5b_dopt_err( 'no_backup', 'no previous state stored for this template', 404 ); }
		$now   = d5b_tbt_state( $id );
		$moved = array();
		foreach ( (array) $after as $k => $v ) { if ( array_key_exists( $k, $prev ) && ( $now[ $k ] ?? '' ) !== $v ) { $moved[] = $k; } }
		if ( $moved && ! $force ) {
			return d5b_dopt_err( 'changed_since', 'template changed again since that write: ' . implode( ', ', $moved ) . '; send force to restore anyway', 409, array( 'keys' => $moved ) );
		}
		$target = array(); $before = array();
		foreach ( $prev as $k => $v ) {
			if ( ! array_key_exists( $k, $now ) ) { continue; }
			$target[ $k ] = (string) $v;
			$before[ $k ] = $now[ $k ];
		}
		$out = array( 'ok' => true, 'id' => $id, 'restoring' => $target, 'forced' => (bool) ( $moved && $force ), 'saved_at' => get_post_meta( $id, '_d5b_prev_template_saved_at', true ) );
		if ( $dry ) { $out['dry_run'] = true; return $out; }
		$r = d5b_tbt_put( $id, $target, $before );
		if ( is_wp_error( $r ) ) { return $r; }
		$out['new_hash']                 = d5b_tbt_hash( $id );
		$out['static_css_cache_cleared'] = d5b_tbt_clear_caches();
		$out['note']                     = 'the state just replaced is now the backup (run restore again to undo)';
		return $out;
	}
}
