<?php
/**
 * Popular on MusicMap: which songs, artists and stations people save and share, counted anonymously.
 *
 *   POST /wp-json/musicmap/v1/popular/add  {kind: song|artist|station, id}  → {ok}
 *   GET  /wp-json/musicmap/v1/popular                                       → {ok, songs, artists, stations}
 *
 * What is kept: one counter per item per week. No visitor, device, place, time of day, or whether it was a save
 * or a share. So the same person isn't counted twice in a day, the rate table holds a one-way hash of their
 * connection and the item together; it can't be read back, and it is deleted within about two days.
 *
 * Names shown to others are never taken from the request: a song must be on a chart this site has cached, an
 * artist in a Homegrown list it has cached, and stations are stored as a Radio Browser id only (the app looks
 * the name up there). Nobody can put their own words in the list.
 */

defined( 'ABSPATH' ) || exit;

class MusicMap_Popular {

	const WEEKS    = 12;    // counters older than this are dropped
	const MIN      = 2;     // an item shows once it has been counted this many times
	const MAX_ROWS = 20000; // the table stops growing here until old weeks are dropped
	const CACHE    = 'popular1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'musicmap/v1',
			'/popular/add',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'add' ),
			)
		);
		register_rest_route(
			'musicmap/v1',
			'/popular',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'lists' ),
			)
		);
	}

	private static function reply( $data, $status = 200, $max_age = 0 ) {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', $max_age ? 'public, max-age=' . (int) $max_age : 'no-store' );
		return $r;
	}

	public static function add( WP_REST_Request $req ) {
		if ( ! MusicMap_Store::rate_hit( MusicMap_Api::ip_hash(), 'popular_add', 60, HOUR_IN_SECONDS ) ) {
			return self::reply( array( 'ok' => false, 'error' => 'Too many requests' ), 429 );
		}
		$raw  = (string) $req->get_body();
		$in   = strlen( $raw ) <= 200 ? json_decode( $raw, true ) : null;
		$kind = is_array( $in ) && is_string( $in['kind'] ?? null ) ? $in['kind'] : '';
		$id   = is_array( $in ) && is_string( $in['id'] ?? null ) ? $in['id'] : '';
		$ok   = array(
			'song'    => '/^\d{1,15}$/D',
			'artist'  => '/^Q[1-9]\d{0,11}$/D',
			'station' => '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',
		);
		if ( ! isset( $ok[ $kind ] ) || ! preg_match( $ok[ $kind ], $id ) ) {
			return self::reply( array( 'ok' => false, 'error' => 'Bad request' ), 400 );
		}
		// once a day per connection and item. The item is inside the hash, not in the readable "action" column.
		if ( MusicMap_Store::rate_hit( MusicMap_Api::ip_hash() . '|' . $kind . $id, 'popular_item', 1, DAY_IN_SECONDS ) ) {
			$label = self::label( $kind, $id );
			if ( null !== $label ) {
				self::count( $kind, $id, $label );
			}
		}
		return self::reply( array( 'ok' => true ) ); // the same answer either way
	}

	private static function count( $kind, $id, array $label ) {
		global $wpdb;
		$t    = MusicMap_Store::table( 'popular' );
		$week = gmdate( 'Y-m-d', strtotime( 'monday this week', time() ) );
		$json = wp_json_encode( $label );
		$had  = $wpdb->query( $wpdb->prepare( "UPDATE $t SET hits = hits + 1, label = %s WHERE kind = %s AND item = %s AND week = %s", $json, $kind, $id, $week ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $had && MusicMap_Store::count( 'popular' ) < self::MAX_ROWS ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO $t (kind,item,week,hits,label) VALUES (%s,%s,%s,1,%s) ON DUPLICATE KEY UPDATE hits = hits + 1", $kind, $id, $week, $json ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/** What this site itself knows about the item, or null when it has never listed it. */
	private static function label( $kind, $id ) {
		if ( 'station' === $kind ) {
			return array();
		}
		global $wpdb;
		$c     = MusicMap_Store::table( 'cache' );
		$song  = 'song' === $kind;
		$field = $song ? 'am' : 'wikidata';
		$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT value FROM $c WHERE type = %s AND value LIKE %s LIMIT 20", $song ? 'chart' : 'made', '%' . $wpdb->esc_like( '"' . $field . '":"' . $id . '"' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$best  = null;
		foreach ( (array) $rows as $value ) {
			$d = json_decode( $value, true );
			foreach ( (array) ( $d[ $song ? 'songs' : 'artists' ] ?? array() ) as $x ) {
				if ( ! is_array( $x ) || ( $x[ $field ] ?? '' ) !== $id ) {
					continue;
				}
				if ( ! $song ) {
					return array_intersect_key( $x, array_flip( array( 'name', 'place', 'genre', 'youtube', 'spotify', 'wikidata', 'image' ) ) );
				}
				if ( null === $best || (int) $x['rank'] < $best['rank'] ) { // the country where it charts highest
					$best         = array_intersect_key( $x, array_flip( array( 'rank', 'title', 'artist', 'genre', 'art', 'am' ) ) );
					$best['rank'] = (int) $x['rank'];
					$best['cc']   = preg_match( '/^[a-z]{2}$/D', (string) ( $d['country'] ?? '' ) ) ? $d['country'] : '';
				}
			}
		}
		$roots = $song ? null : MusicMap_Channels::roots_artist( $id );
		if ( $roots ) {
			return array_intersect_key( $roots, array_flip( array( 'name', 'place', 'genre', 'youtube', 'spotify', 'wikidata', 'image' ) ) );
		}
		if ( null !== $best ) {
			unset( $best['rank'] );
			return $best;
		}
		// off the charts by now, but counted before: keep the name it had
		$t   = MusicMap_Store::table( 'popular' );
		$old = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT label FROM $t WHERE kind = %s AND item = %s ORDER BY week DESC LIMIT 1", $kind, $id ) ), true ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $old ) && $old ? $old : null;
	}

	/** Most counted first. @return array[] rows of item, hits, label */
	public static function top( $kind, $limit, $min ) {
		global $wpdb;
		$t    = MusicMap_Store::table( 'popular' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT item, SUM(hits) AS hits, MAX(label) AS label FROM $t WHERE kind = %s AND week >= %s GROUP BY item HAVING SUM(hits) >= %d ORDER BY hits DESC, MAX(week) DESC, item LIMIT %d", $kind, self::oldest(), $min, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $rows;
	}

	private static function oldest() {
		return gmdate( 'Y-m-d', time() - self::WEEKS * WEEK_IN_SECONDS );
	}

	public static function lists() {
		$out = MusicMap_Store::cache_get( self::CACHE );
		if ( ! is_array( $out ) ) {
			$out = array( 'ok' => true );
			foreach ( array( 'song' => 'songs', 'artist' => 'artists' ) as $kind => $name ) {
				$out[ $name ] = array();
				foreach ( self::top( $kind, 'song' === $kind ? 40 : 20, self::MIN ) as $r ) {
					$l = json_decode( $r['label'], true );
					if ( is_array( $l ) && $l ) {
						$out[ $name ][] = $l;
					}
				}
			}
			$out['stations'] = array_column( self::top( 'station', 8, self::MIN ), 'item' );
			MusicMap_Store::cache_set( self::CACHE, 'popular', $out, 10 * MINUTE_IN_SECONDS );
		}
		$out['songs']   = MusicMap_Channels::with_known_videos( $out['songs'] );
		$out['artists'] = MusicMap_Channels::with_known_videos( $out['artists'], true );
		return self::reply( $out, 200, 600 );
	}

	public static function purge_old() {
		global $wpdb;
		$t = MusicMap_Store::table( 'popular' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE week < %s", self::oldest() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Admin: start over, or drop one item. */
	public static function forget( $kind = '', $item = '' ) {
		global $wpdb;
		$t = MusicMap_Store::table( 'popular' );
		if ( '' === $kind ) {
			$wpdb->query( "DELETE FROM $t" ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$wpdb->delete( $t, array( 'kind' => $kind, 'item' => $item ), array( '%s', '%s' ) );
		}
		MusicMap_Store::cache_delete_type( 'popular' );
	}
}
