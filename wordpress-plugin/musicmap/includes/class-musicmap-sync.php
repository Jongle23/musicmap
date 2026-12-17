<?php
/**
 * Linked devices: keeps a visitor's packs, saves and settings the same on their phone, computer and tablet.
 *
 * End-to-end encrypted. Each group of linked devices shares a random secret that never leaves those devices.
 * From it the app derives an AES-GCM key (encrypts everything before upload) and an access token (sent here,
 * stored only as an HMAC). This server only ever holds ciphertext it can't read.
 *
 * Linking a new device uses a one-time pairing code that the app makes up and shows to the person. The app
 * uploads the group's id and secret encrypted with a key stretched from that code (PBKDF2), under a lookup id
 * also stretched from it, so the code itself is never sent. It works once, for 10 minutes.
 *
 *   POST /wp-json/musicmap/v1/sync/create  {id, token, data}          → {ok, rev}
 *   POST /wp-json/musicmap/v1/sync/pull    {id, token, rev?}          → {ok, rev, data?}   (data left out when rev is current)
 *   POST /wp-json/musicmap/v1/sync/push    {id, token, base, data}    → {ok, rev} | 409 {ok:false, rev, data}
 *   POST /wp-json/musicmap/v1/sync/delete  {id, token}                → {ok}
 *   POST /wp-json/musicmap/v1/sync/pair    {lookup, blob}             → {ok}
 *   POST /wp-json/musicmap/v1/sync/claim   {lookup}                   → {ok, blob}         (and it's gone)
 *
 * A wrong id and a wrong token get the same 404, every call is rate-limited per (hashed) IP, and groups no
 * device has opened for 400 days are removed.
 */

defined( 'ABSPATH' ) || exit;

class MusicMap_Sync {

	const MAX_DATA  = 4194304; // 4 MB of base64 ciphertext
	const PAIR_TTL  = 600;
	const IDLE_DAYS = 400;
	const MAX_TOTAL = 2147483648; // 2 GB for everyone together: new groups wait when it's full, so it can't fill the disk

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function table() {
		return MusicMap_Store::table( 'sync' );
	}

	private static function token_hash( $token ) {
		return hash_hmac( 'sha256', 'sync|' . $token, wp_salt( 'auth' ) );
	}

	private static function err( $status, $msg, $extra = array() ) {
		return array( $status, array_merge( array( 'ok' => false, 'error' => $msg ), $extra ) );
	}

	private static function limited( $action, $max, $window ) {
		return ! MusicMap_Store::rate_hit( MusicMap_Api::ip_hash(), $action, $max, $window );
	}

	/** Parse the body; null when it isn't a JSON object of reasonable size. */
	private static function body( $raw ) {
		$raw = (string) $raw;
		if ( strlen( $raw ) > self::MAX_DATA + 4096 ) {
			return null;
		}
		$in = json_decode( $raw, true );
		return is_array( $in ) ? $in : null;
	}

	/** A text field from the body; '' when it's missing or anything else. */
	private static function text( $in, $key ) {
		return is_array( $in ) && is_string( $in[ $key ] ?? null ) ? $in[ $key ] : '';
	}

	private static function valid_data( $data ) {
		return is_string( $data ) && '' !== $data && strlen( $data ) <= self::MAX_DATA && preg_match( '/^[A-Za-z0-9+\/]+={0,2}$/', $data );
	}

	/** The group row when id and token match, else null (one answer for both, so ids can't be probed). */
	private static function auth( $in ) {
		global $wpdb;
		$id    = isset( $in['id'] ) && is_string( $in['id'] ) ? $in['id'] : '';
		$token = isset( $in['token'] ) && is_string( $in['token'] ) ? $in['token'] : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) || ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return null;
		}
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, token_hash, rev, data, seen_gmt FROM $t WHERE id = %s", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row || ! hash_equals( (string) $row['token_hash'], self::token_hash( $token ) ) ) {
			return null;
		}
		return $row;
	}

	// ── Actions: return array( http_status, data ) ─────────────────────

	public static function do_create( $raw ) {
		global $wpdb;
		if ( self::limited( 'sync_create', 10, DAY_IN_SECONDS ) ) {
			return self::err( 429, 'Too many tries. Try again tomorrow.' );
		}
		$in = self::body( $raw );
		if ( ! $in || ! preg_match( '/^[a-f0-9]{32}$/D', self::text( $in, 'id' ) ) || ! preg_match( '/^[a-f0-9]{64}$/D', self::text( $in, 'token' ) ) ) {
			return self::err( 400, 'Bad request' );
		}
		if ( ! self::valid_data( $in['data'] ?? null ) ) {
			return self::err( 413, 'Too much to sync. Remove some custom packs and try again.' );
		}
		self::purge_idle();
		if ( (int) $wpdb->get_var( 'SELECT COALESCE(SUM(size_bytes),0) FROM ' . self::table() ) > self::MAX_TOTAL ) { // phpcs:ignore WordPress.DB.PreparedSQL
			return self::err( 503, 'Linking is full right now. Try again another day.' );
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$ok  = $wpdb->insert(
			self::table(),
			array(
				'id'          => $in['id'],
				'token_hash'  => self::token_hash( $in['token'] ),
				'rev'         => 1,
				'data'        => $in['data'],
				'size_bytes'  => strlen( $in['data'] ),
				'created_gmt' => $now,
				'updated_gmt' => $now,
				'seen_gmt'    => $now,
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return self::err( 409, 'Couldn’t start linking. Try again.' );
		}
		return array( 200, array( 'ok' => true, 'rev' => 1 ) );
	}

	public static function do_pull( $raw ) {
		global $wpdb;
		if ( self::limited( 'sync_pull', 900, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Syncing too often. Try again later.' );
		}
		$in  = self::body( $raw );
		$row = $in ? self::auth( $in ) : null;
		if ( ! $row ) {
			return self::err( 404, 'These devices are no longer linked.' );
		}
		if ( strtotime( $row['seen_gmt'] . ' UTC' ) < time() - DAY_IN_SECONDS ) {
			$wpdb->update( self::table(), array( 'seen_gmt' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $row['id'] ), array( '%s' ), array( '%s' ) );
		}
		$out = array( 'ok' => true, 'rev' => (int) $row['rev'] );
		if ( (int) ( $in['rev'] ?? -1 ) !== (int) $row['rev'] ) {
			$out['data'] = $row['data'];
		}
		return array( 200, $out );
	}

	public static function do_push( $raw ) {
		global $wpdb;
		if ( self::limited( 'sync_push', 300, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Syncing too often. Try again later.' );
		}
		$in  = self::body( $raw );
		$row = $in ? self::auth( $in ) : null;
		if ( ! $row ) {
			return self::err( 404, 'These devices are no longer linked.' );
		}
		if ( ! self::valid_data( $in['data'] ?? null ) ) {
			return self::err( 413, 'Too much to sync. Remove some custom packs and try again.' );
		}
		$base = (int) ( $in['base'] ?? -1 );
		$now  = gmdate( 'Y-m-d H:i:s' );
		$t    = self::table();
		// only replaces what the device last saw; anything newer comes back to be merged first
		$n = $wpdb->query( $wpdb->prepare( "UPDATE $t SET data = %s, size_bytes = %d, rev = rev + 1, updated_gmt = %s, seen_gmt = %s WHERE id = %s AND rev = %d", $in['data'], strlen( $in['data'] ), $now, $now, $row['id'], $base ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $n ) {
			$cur = $wpdb->get_row( $wpdb->prepare( "SELECT rev, data FROM $t WHERE id = %s", $row['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $cur ? self::err( 409, 'Changed on another device', array( 'rev' => (int) $cur['rev'], 'data' => $cur['data'] ) ) : self::err( 404, 'These devices are no longer linked.' );
		}
		return array( 200, array( 'ok' => true, 'rev' => $base + 1 ) );
	}

	public static function do_delete( $raw ) {
		global $wpdb;
		if ( self::limited( 'sync_delete', 10, DAY_IN_SECONDS ) ) {
			return self::err( 429, 'Too many tries. Try again tomorrow.' );
		}
		$in  = self::body( $raw );
		$row = $in ? self::auth( $in ) : null;
		if ( $row ) {
			$wpdb->delete( self::table(), array( 'id' => $row['id'] ), array( '%s' ) );
		}
		return array( 200, array( 'ok' => true ) );
	}

	public static function do_pair( $raw ) {
		if ( self::limited( 'sync_pair', 20, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Too many codes. Try again in an hour.' );
		}
		$in     = self::body( $raw );
		$lookup = self::text( $in, 'lookup' );
		$blob   = $in['blob'] ?? null;
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $lookup ) || ! is_string( $blob ) || strlen( $blob ) > 1024 || ! self::valid_data( $blob ) ) {
			return self::err( 400, 'Bad request' );
		}
		MusicMap_Store::cache_set( 'syncpair_' . $lookup, 'sync_pair', $blob, self::PAIR_TTL );
		return array( 200, array( 'ok' => true ) );
	}

	public static function do_claim( $raw ) {
		global $wpdb;
		// a code is ~40 bits and each guess costs the app PBKDF2; this keeps guessing hopeless
		if ( self::limited( 'sync_claim', 30, HOUR_IN_SECONDS ) ) {
			return self::err( 429, 'Too many tries. Try again in an hour.' );
		}
		$in     = self::body( $raw );
		$lookup = self::text( $in, 'lookup' );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $lookup ) ) {
			return self::err( 400, 'Bad request' );
		}
		$key  = 'syncpair_' . $lookup;
		$blob = MusicMap_Store::cache_get( $key );
		$mine = $wpdb->delete( MusicMap_Store::table( 'cache' ), array( 'cache_key' => $key ), array( '%s' ) ); // one use only: of several at once, whoever deletes it gets it
		if ( ! is_string( $blob ) || 1 !== (int) $mine ) {
			return self::err( 404, 'That code didn’t work. Codes last 10 minutes and work once.' );
		}
		return array( 200, array( 'ok' => true, 'blob' => $blob ) );
	}

	public static function purge_idle() {
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE seen_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - self::IDLE_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// ── REST routes ─────────────────────────────────────────────────────

	public static function routes() {
		$acts = array(
			'create' => 'do_create',
			'pull'   => 'do_pull',
			'push'   => 'do_push',
			'delete' => 'do_delete',
			'pair'   => 'do_pair',
			'claim'  => 'do_claim',
		);
		foreach ( $acts as $path => $fn ) {
			register_rest_route(
				'musicmap/v1',
				'/sync/' . $path,
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => function ( WP_REST_Request $req ) use ( $fn ) {
						$res = call_user_func( array( __CLASS__, $fn ), $req->get_body() );
						$r   = new WP_REST_Response( $res[1], $res[0] );
						$r->header( 'Cache-Control', 'no-store' );
						return $r;
					},
				)
			);
		}
	}
}
