<?php
/**
 * Tours people share: trips with a story for Local Listening.
 *
 *   POST /wp-json/musicmap/v1/tours              body {"tour":{…},"public":true|false,"key":"<32 hex>","code":"ABC123"?}  → {"ok":true,"code":"ABC123"}
 *   GET  /wp-json/musicmap/v1/tours?q=&sort=popular|rating|new|title&page=N   → Public Tours (list fields only)
 *   GET  /wp-json/musicmap/v1/tours/CODE          → {"ok":true,"tour":{…},"public":bool}
 *   POST /wp-json/musicmap/v1/tours/CODE/remove   body {"key":"<32 hex>"}  → takes the tour down
 *
 * They live in the packs table (kind = 'tour'), so codes, ratings, install counts, expiry and the admin list work
 * the same way; rating goes through packs/CODE/rate. The key is a random one the app makes per tour and keeps on
 * the maker's own devices. Only its HMAC is stored, and it's what allows changing or removing a tour later.
 *
 * A tour is rebuilt here field by field: anything that isn't part of a tour is dropped, and text is plain text.
 */

defined( 'ABSPATH' ) || exit;

class MusicMap_Tours {

	const MAX_BYTES = 200000;
	const CHANNELS  = array( 'roots', 'made', 'popular', 'radio' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function err( $status, $msg ) {
		return array( $status, array( 'ok' => false, 'error' => $msg ) );
	}

	private static function off() {
		return self::err( 403, 'Public tours are turned off on this site' );
	}

	/** Plain text on one line, no direction-changing characters, cut to length. */
	private static function say( $v, $max ) {
		if ( ! is_string( $v ) ) {
			return '';
		}
		$v = preg_replace( '/[\x{0000}-\x{001F}\x{007F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', wp_strip_all_tags( wp_check_invalid_utf8( $v, true ) ) );
		return mb_substr( trim( (string) $v ), 0, $max );
	}

	private static function whole( $v, $max ) {
		return is_int( $v ) && $v > 0 && $v <= $max ? $v : 0;
	}

	/** The same rules as cleanTour in the app. @return array|null */
	public static function clean( $x ) {
		if ( ! is_array( $x ) || ! is_array( $x['stops'] ?? null ) ) {
			return null;
		}
		$stops = array();
		foreach ( array_slice( array_values( $x['stops'] ), 0, 25 ) as $s ) {
			$city = is_array( $s ) ? self::say( $s['city'] ?? '', 60 ) : '';
			$lat  = is_array( $s ) ? ( $s['lat'] ?? null ) : null;
			$lon  = is_array( $s ) ? ( $s['lon'] ?? null ) : null;
			if ( '' === $city || ! ( is_int( $lat ) || is_float( $lat ) ) || ! ( is_int( $lon ) || is_float( $lon ) ) || ! is_finite( (float) $lat ) || ! is_finite( (float) $lon ) || abs( $lat ) > 85 || abs( $lon ) > 180 ) {
				continue;
			}
			$songs = array();
			foreach ( array_slice( is_array( $s['songs'] ?? null ) ? array_values( $s['songs'] ) : array(), 0, 10 ) as $q ) {
				$artist = is_array( $q ) ? self::say( $q[0] ?? '', 80 ) : '';
				$title  = is_array( $q ) ? self::say( $q[1] ?? '', 120 ) : '';
				$note   = is_array( $q ) ? self::say( $q[4] ?? '', 240 ) : '';
				if ( '' === $artist ) {
					$artist = $title;
					$title  = '';
				}
				if ( '' !== $artist ) {
					$songs[] = '' !== $note ? array( $artist, $title, '', '', $note ) : ( '' !== $title ? array( $artist, $title ) : array( $artist ) );
				}
			}
			$stop = array(
				'city'    => $city,
				'country' => self::say( $s['country'] ?? '', 60 ),
				'cc'      => is_string( $s['cc'] ?? null ) && preg_match( '/^[a-z]{2}$/D', $s['cc'] ) ? $s['cc'] : '',
				'lat'     => round( (float) $lat, 2 ), // about a kilometer: a shared tour never holds an exact spot
				'lon'     => round( (float) $lon, 2 ),
				'text'    => self::say( $s['text'] ?? '', 500 ),
				'songs'   => $songs,
			);
			if ( in_array( $s['ch'] ?? null, self::CHANNELS, true ) ) {
				$stop['ch'] = $s['ch'];
			}
			foreach ( array( 'mins' => 60, 'play' => 10 ) as $k => $max ) {
				if ( self::whole( $s[ $k ] ?? 0, $max ) ) {
					$stop[ $k ] = $s[ $k ];
				}
			}
			if ( true === ( $s['mix'] ?? null ) ) {
				$stop['mix'] = true;
			}
			if ( in_array( $s['move'] ?? null, array( 'shuffle', 'optional' ), true ) ) {
				$stop['move'] = $s['move'];
			}
			$stops[] = $stop;
		}
		$name = self::say( $x['name'] ?? '', 60 );
		if ( '' === $name || count( $stops ) < 2 ) {
			return null;
		}
		$tour = array(
			'name'  => $name,
			'about' => self::say( $x['about'] ?? '', 200 ),
			'by'    => self::say( $x['by'] ?? '', 40 ),
			'icon'  => self::icon( $x['icon'] ?? '' ),
			'tag'   => self::tag( $x['tag'] ?? '' ),
			'ch'    => in_array( $x['ch'] ?? null, self::CHANNELS, true ) ? $x['ch'] : 'roots',
			'stops' => $stops,
		);
		if ( is_int( $x['pick'] ?? null ) && $x['pick'] >= 0 && $x['pick'] <= 25 ) {
			$tour['pick'] = $x['pick'];
		}
		return $tour;
	}

	/** One emoji, or ''. Letters, digits and markup aren't one. */
	private static function icon( $v ) {
		$v = self::say( $v, 12 );
		return preg_match( '/[\p{L}<>&"\'\s]/u', $v ) || ! preg_match( '/[^\x00-\x7F]/', $v ) ? '' : $v;
	}

	/** The few capital letters on the stamp. */
	private static function tag( $v ) {
		return mb_substr( mb_strtoupper( (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', self::say( $v, 24 ) ) ), 0, 6 );
	}

	private static function owner( $key ) {
		return is_string( $key ) && preg_match( '/^[a-f0-9]{32}$/D', $key ) ? hash_hmac( 'sha256', 'tour|' . $key, wp_salt( 'auth' ) ) : '';
	}

	/** The row of a tour this key made, or an error. @return array{0: ?array, 1: ?array} */
	private static function own_row( $code, $owner ) {
		$row = MusicMap_Store::get_pack_row( $code );
		if ( ! $row || 'tour' !== $row['kind'] || MusicMap_Store::is_builtin_code( $code ) ) {
			return array( null, self::err( 404, 'That tour isn’t shared any more' ) );
		}
		if ( '' === $owner || '' === $row['owner'] || ! hash_equals( $row['owner'], $owner ) ) {
			return array( null, self::err( 403, 'Only the person who shared this tour can change it' ) );
		}
		return array( $row, null );
	}

	private static function code( $raw ) {
		$code = is_string( $raw ) ? strtoupper( $raw ) : '';
		return preg_match( MusicMap_Store::CODE_RE . 'D', $code ) ? $code : '';
	}

	public static function do_save( $raw ) {
		$ip = MusicMap_Api::ip_hash();
		if ( ! MusicMap_Store::rate_hit( $ip, 'save', (int) MusicMap_Settings::get( 'save_rate_per_hour' ), HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'You’ve shared a lot in the last hour. Try again later.' );
		}
		if ( strlen( $raw ) > self::MAX_BYTES ) {
			return self::err( 413, 'This tour is too big to share. Shorten a few of the stories.' );
		}
		$in    = json_decode( $raw, true, 12 );
		$tour  = is_array( $in ) ? self::clean( $in['tour'] ?? null ) : null;
		$owner = is_array( $in ) ? self::owner( $in['key'] ?? '' ) : '';
		if ( ! $tour || '' === $owner ) {
			return self::err( 400, 'A shared tour needs a name and at least two stops' );
		}
		$public = true === ( $in['public'] ?? null );
		if ( $public && ! MusicMap_Settings::get( 'public_packs' ) ) {
			return self::off();
		}
		if ( isset( $in['code'] ) ) { // a new version of one shared before: same code, and it keeps its ratings
			$code = self::code( $in['code'] );
			list( $row, $fail ) = self::own_row( $code, $owner );
			if ( $fail ) {
				return $fail;
			}
			$public = $public || ! empty( $row['public'] );
			if ( $public && empty( $row['public'] ) && ! MusicMap_Store::rate_hit( $ip, 'tour_public', 10, DAY_IN_SECONDS ) ) {
				return self::err( 429, 'You can make 10 tours public a day. Try again tomorrow.' );
			}
			if ( ! MusicMap_Store::rate_hit( $ip, 'tour_update', 40, DAY_IN_SECONDS ) ) {
				return self::err( 429, 'You’ve updated your tours many times today. Try again tomorrow.' );
			}
			return MusicMap_Store::update_tour( $code, $tour, $public ) ? array( 200, array( 'ok' => true, 'code' => $code ) ) : self::err( 500, 'Could not store the tour, please try again' );
		}
		if ( $public && ! MusicMap_Store::rate_hit( $ip, 'tour_public', 10, DAY_IN_SECONDS ) ) {
			return self::err( 429, 'You can make 10 tours public a day. Try again tomorrow.' );
		}
		$code = MusicMap_Store::save_pack( $tour, $ip, $public, 'tour', $owner );
		return '' === $code ? self::err( 500, 'Could not store the tour, please try again' ) : array( 200, array( 'ok' => true, 'code' => $code ) );
	}

	public static function do_load( $raw_code ) {
		// the same counter as packs: codes are all that protects a privately shared one, so no guessing through them
		if ( ! MusicMap_Store::rate_hit( MusicMap_Api::ip_hash(), 'load', 300, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Too many requests. Try again later.' );
		}
		$code = self::code( $raw_code );
		$row  = '' === $code ? null : MusicMap_Store::load_pack( $code, 'tour' );
		$tour = $row ? self::clean( $row['pack'] ) : null;
		if ( ! $tour ) {
			return self::err( 404, 'That tour isn’t shared any more, or its link was mistyped' );
		}
		return array( 200, array( 'ok' => true, 'tour' => $tour, 'public' => ! empty( $row['public'] ) ) );
	}

	public static function do_list( $q, $sort, $page ) {
		if ( ! MusicMap_Settings::get( 'public_packs' ) ) {
			return self::off();
		}
		if ( ! MusicMap_Store::rate_hit( MusicMap_Api::ip_hash(), 'public_list', 300, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Too many requests. Try again later.' );
		}
		$q    = mb_substr( trim( wp_strip_all_tags( $q ) ), 0, 60 );
		$page = max( 1, min( 50, (int) $page ) );
		list( $rows, $total ) = MusicMap_Store::list_public( $q, $sort, 24, $page, 'tour' );
		$tours = array();
		foreach ( $rows as $r ) {
			$tours[] = array(
				'code'   => (string) $r['code'],
				'name'   => (string) $r['name'],
				'icon'   => (string) $r['icon'],
				'about'  => (string) $r['subtitle'],
				'stops'  => (int) $r['track_count'],
				'minutes' => self::minutes( json_decode( (string) $r['pack'], true ) ),
				'rating' => MusicMap_Store::average( $r ),
			);
		}
		return array( 200, array( 'ok' => true, 'tours' => $tours, 'total' => $total, 'page' => $page, 'more' => $page * 24 < $total ) );
	}

	/** About how long a tour takes, the same way as tourMins in the app. 0 = can't tell. */
	private static function minutes( $tour ) {
		$tour = self::clean( $tour );
		if ( ! $tour ) {
			return 0;
		}
		$sum = array( 0, 0 );
		$opt = 0;
		foreach ( $tour['stops'] as $s ) {
			$songs = count( $s['songs'] );
			$is    = 'optional' === ( $s['move'] ?? '' ) ? 1 : 0;
			$opt  += $is;
			$sum[ $is ] += 'radio' === ( $s['ch'] ?? $tour['ch'] ) ? ( $s['mins'] ?? 3 ) : 4 * ( $songs ? min( $s['play'] ?? $songs, $songs ) : ( $s['play'] ?? 3 ) );
		}
		$pick = min( $opt, $tour['pick'] ?? (int) ceil( $opt / 2 ) );
		return (int) round( $sum[0] + ( $opt ? $sum[1] / $opt * $pick : 0 ) );
	}

	public static function do_remove( $raw_code, $body ) {
		if ( ! MusicMap_Store::rate_hit( MusicMap_Api::ip_hash(), 'tour_remove', 30, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Too many requests. Try again later.' );
		}
		$in   = strlen( $body ) <= 512 ? json_decode( $body, true ) : null;
		$code = self::code( $raw_code );
		list( $row, $fail ) = self::own_row( $code, self::owner( is_array( $in ) ? ( $in['key'] ?? '' ) : '' ) );
		if ( $fail ) {
			return $fail;
		}
		MusicMap_Store::delete_packs( array( $row['code'] ) );
		return array( 200, array( 'ok' => true ) );
	}

	public static function routes() {
		$route = function ( $path, $method, $do ) {
			register_rest_route(
				'musicmap/v1',
				$path,
				array(
					'methods'             => $method,
					'permission_callback' => '__return_true', // public by design: everything above is checked and rate-limited
					'callback'            => function ( WP_REST_Request $req ) use ( $do ) {
						$res = $do( $req );
						$r   = new WP_REST_Response( $res[1], $res[0] );
						$r->header( 'Cache-Control', 'no-store' );
						return $r;
					},
				)
			);
		};
		$text = function ( $v ) {
			return is_string( $v ) ? $v : '';
		};
		$route( '/tours', 'POST', function ( $req ) { return self::do_save( (string) $req->get_body() ); } );
		$route( '/tours', 'GET', function ( $req ) use ( $text ) { return self::do_list( $text( $req['q'] ), $text( $req['sort'] ), (int) $text( $req['page'] ) ); } );
		$route( '/tours/(?P<code>[A-Za-z0-9]{4,12})', 'GET', function ( $req ) { return self::do_load( $req['code'] ); } );
		$route( '/tours/(?P<code>[A-Za-z0-9]{4,12})/remove', 'POST', function ( $req ) { return self::do_remove( $req['code'], (string) $req->get_body() ); } );
	}
}
