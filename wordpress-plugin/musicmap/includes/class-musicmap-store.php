<?php
/**
 * MusicMap database storage.
 *
 * Tables (prefix + ):
 *   musicmap_packs  shared packs and tours (kind), one row per share code (public = listed in the app's Public Packs or Tours)
 *   musicmap_cache  cached third-party lookups (charts, now playing, YouTube matches…)
 *   musicmap_rate   per-visitor rate-limit counters (hashed IPs only)
 *   musicmap_votes  one star rating per device per pack (hashed device ids)
 *   musicmap_installs  which devices have a pack added (hashed device ids), for the install count
 *
 * All queries go through $wpdb->prepare / insert / delete. IPs are never stored raw.
 */

defined( 'ABSPATH' ) || exit;

class MusicMap_Store {

	const DB_VERSION = '8'; // 2: problem reports; 3: public packs; 4: pack ratings and installs; 5: linked devices; 6: scrub switched-off places; 7: popular counts; 8: tours
	const CODE_RE    = '/^[A-Z0-9]{4,12}$/';
	const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	/**
	 * The packs and tours built into the app have no share code, so each gets a fixed one just for ratings (and the admin
	 * tally). Shared codes are 6 characters, so these 9–10 character ones can never clash with them.
	 */
	const BUILTIN_CODES = array(
		'MMDEFHOENN' => 'Hoenn Pack',
		'MMDEFKANTO' => 'Kanto Pack',
		'MMDEFSMB3'  => 'Super Mario Bros. 3',
		'MMDEFHALO'  => 'Halo Reach',
		'MMDEFTERRA' => 'Terraria',
		'MMDEFPACHI' => 'PachiPatch',
		'MMDEFNYEVE' => 'Happy New Year',
		'MMTOURXMAS' => 'Christmas around the world',
		'MMTOURRAVE' => 'How the world learned to rave',
		'MMTOURBLUE' => 'Blues up the river',
		'MMTOURJAZZ' => 'Jazz takes the train',
		'MMTOURRUMB' => 'Rumba, there and back',
		'MMTOURREGG' => 'Reggae goes abroad',
		'MMTOURFIDD' => 'The fiddle crosses the sea',
		'MMTOURHARB' => 'Songs of the harbor',
		'MMTOURSILK' => 'Songs of the Silk Road',
		'MMTOURWAFR' => 'West Africa plugs in',
	);

	public static function is_builtin_code( $code ) {
		return isset( self::BUILTIN_CODES[ $code ] );
	}

	/** The row a default pack's ratings hang on (made the first time someone rates it). Never importable. */
	public static function ensure_builtin_row( $code ) {
		global $wpdb;
		if ( ! self::is_builtin_code( $code ) ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table( 'packs' ) . ' (code,name,track_count,size_bytes,views,ip_hash,created_gmt,pack,public,icon,subtitle,kind) VALUES (%s,%s,0,0,0,%s,%s,%s,0,%s,%s,%s)',
				$code,
				self::BUILTIN_CODES[ $code ] . ' (default)',
				'',
				gmdate( 'Y-m-d H:i:s' ),
				'{"builtin":true}',
				'',
				'Built into MusicMap',
				0 === strpos( $code, 'MMTOUR' ) ? 'tour' : 'pack'
			)
		);
	}

	/** Average ratings for several packs at once (one decimal, null when unrated). Counts stay private. */
	public static function ratings_for( array $codes ) {
		global $wpdb;
		$codes = array_values( array_unique( array_filter( $codes, function ( $c ) { return preg_match( self::CODE_RE, (string) $c ); } ) ) );
		if ( ! $codes ) {
			return array();
		}
		$t    = self::table( 'packs' );
		$in   = implode( ',', array_fill( 0, count( $codes ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT code, rating_sum, rating_count FROM $t WHERE code IN ($in)", $codes ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['code'] ] = self::average( $r );
		}
		return $out;
	}

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'musicmap_' . $name;
	}

	// ── Install / upgrade ───────────────────────────────────────────────

	public static function activate() {
		self::create_tables();
		add_option( MusicMap_Settings::OPTION, MusicMap_Settings::defaults(), '', 'no' );
		self::migrate_legacy_files();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'musicmap_db_version' ) !== self::DB_VERSION ) {
			$from = (int) get_option( 'musicmap_db_version' );
			self::create_tables();
			if ( $from && $from < 6 ) {
				self::scrub_saved_places();
			}
		}
	}

	/**
	 * Before v1.29.3 the app took lat/lon off places the sharer switched off, but left the same coordinates in
	 * their "pins" list. Such a place (pins, no lat) keeps its name and loses the rest.
	 */
	public static function without_hidden_places( array $pack ) {
		if ( ! isset( $pack['_customLocs'] ) ) {
			return $pack;
		}
		if ( ! is_array( $pack['_customLocs'] ) ) {
			unset( $pack['_customLocs'] );
			return $pack;
		}
		foreach ( $pack['_customLocs'] as $i => $loc ) {
			if ( ! is_array( $loc ) ) {
				unset( $pack['_customLocs'][ $i ] );
			} elseif ( ! isset( $loc['lat'], $loc['lon'] ) ) {
				unset( $pack['_customLocs'][ $i ]['lat'], $pack['_customLocs'][ $i ]['lon'], $pack['_customLocs'][ $i ]['radius'], $pack['_customLocs'][ $i ]['pins'] );
			}
		}
		$pack['_customLocs'] = array_values( $pack['_customLocs'] );
		return $pack;
	}

	/** One-time: take those coordinates out of packs already stored. */
	private static function scrub_saved_places() {
		global $wpdb;
		$t     = self::table( 'packs' );
		$codes = $wpdb->get_col( $wpdb->prepare( "SELECT code FROM $t WHERE pack LIKE %s", '%' . $wpdb->esc_like( '"pins"' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $codes as $code ) { // one at a time: packs can be large
			$pack = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT pack FROM $t WHERE code = %s", $code ) ), true ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! is_array( $pack ) ) {
				continue;
			}
			$clean = self::without_hidden_places( $pack );
			$json  = $clean === $pack ? false : wp_json_encode( $clean );
			if ( $json ) {
				$wpdb->update( $t, array( 'pack' => $json, 'size_bytes' => strlen( $json ) ), array( 'code' => $code ), array( '%s', '%d' ), array( '%s' ) );
			}
		}
	}

	// ── Daily cleanup ───────────────────────────────────────────────────

	const CRON = 'musicmap_daily_cleanup';

	public static function schedule() {
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Drop what has run out, so the tables can't grow forever. */
	public static function cleanup() {
		global $wpdb;
		self::purge_expired_packs();
		$p = self::table( 'packs' );
		foreach ( array( 'votes', 'installs' ) as $name ) { // of packs that are gone
			$x = self::table( $name );
			$wpdb->query( "DELETE FROM $x WHERE code NOT IN (SELECT code FROM $p)" ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		$c = self::table( 'cache' );
		// found YouTube videos stay useful after they expire (see MusicMap_Channels::resolve)
		$wpdb->query( $wpdb->prepare( "DELETE FROM $c WHERE expires_gmt < %s AND type <> 'yt'", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$r = self::table( 'rate' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $r WHERE window_start < %d", time() - 2 * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		MusicMap_Sync::purge_idle();
		MusicMap_Popular::purge_old();
		MusicMap_Reports::prune();
	}

	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::table( 'packs' ) . " (
  code varchar(12) NOT NULL,
  name varchar(80) NOT NULL DEFAULT '',
  track_count int(10) unsigned NOT NULL DEFAULT 0,
  size_bytes int(10) unsigned NOT NULL DEFAULT 0,
  views int(10) unsigned NOT NULL DEFAULT 0,
  ip_hash char(64) NOT NULL DEFAULT '',
  created_gmt datetime NOT NULL,
  pack longtext NOT NULL,
  public tinyint(1) unsigned NOT NULL DEFAULT 0,
  icon varchar(16) NOT NULL DEFAULT '',
  subtitle varchar(80) NOT NULL DEFAULT '',
  rating_sum int(10) unsigned NOT NULL DEFAULT 0,
  rating_count int(10) unsigned NOT NULL DEFAULT 0,
  installs int(10) unsigned NOT NULL DEFAULT 0,
  kind varchar(8) NOT NULL DEFAULT 'pack',
  owner char(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (code),
  KEY created_gmt (created_gmt),
  KEY public (public)
) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'cache' ) . " (
  cache_key varchar(190) NOT NULL,
  type varchar(32) NOT NULL DEFAULT '',
  value longtext NOT NULL,
  created_gmt datetime NOT NULL,
  expires_gmt datetime NOT NULL,
  PRIMARY KEY  (cache_key),
  KEY type (type),
  KEY expires_gmt (expires_gmt)
) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'rate' ) . " (
  rate_key char(64) NOT NULL,
  action varchar(32) NOT NULL DEFAULT '',
  hits int(10) unsigned NOT NULL DEFAULT 0,
  window_start int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (rate_key),
  KEY window_start (window_start)
) $c;"
		);
		// Problem reports from the app (Settings > Report a problem). Screenshots live here, not in public files.
		dbDelta(
			'CREATE TABLE ' . self::table( 'reports' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_gmt datetime NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'new',
  message text NOT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  details longtext NOT NULL,
  screenshot longtext NOT NULL,
  ip_hash char(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_gmt (created_gmt)
) $c;"
		);
		// Ratings and installs: one row per pack per device (an HMAC of the app's random device id, never the id itself)
		dbDelta(
			'CREATE TABLE ' . self::table( 'votes' ) . " (
  code varchar(12) NOT NULL,
  voter char(64) NOT NULL,
  stars tinyint(1) unsigned NOT NULL DEFAULT 0,
  updated_gmt datetime NOT NULL,
  PRIMARY KEY  (code,voter)
) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::table( 'installs' ) . " (
  code varchar(12) NOT NULL,
  device char(64) NOT NULL,
  created_gmt datetime NOT NULL,
  PRIMARY KEY  (code,device)
) $c;"
		);
		// Linked devices (MusicMap_Sync): end-to-end encrypted, so data is ciphertext this site can't read
		dbDelta(
			'CREATE TABLE ' . self::table( 'sync' ) . " (
  id char(32) NOT NULL,
  token_hash char(64) NOT NULL,
  rev int(10) unsigned NOT NULL DEFAULT 0,
  data mediumtext NOT NULL,
  size_bytes int(10) unsigned NOT NULL DEFAULT 0,
  created_gmt datetime NOT NULL,
  updated_gmt datetime NOT NULL,
  seen_gmt datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY seen_gmt (seen_gmt)
) $c;"
		);
		// Anonymous counts of what's saved and shared (MusicMap_Popular): per item per week, nothing about visitors
		dbDelta(
			'CREATE TABLE ' . self::table( 'popular' ) . " (
  kind varchar(8) NOT NULL,
  item varchar(40) NOT NULL,
  week date NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  label text NOT NULL,
  PRIMARY KEY  (kind,item,week),
  KEY week (week)
) $c;"
		);
		update_option( 'musicmap_db_version', self::DB_VERSION, false );
	}

	/** Folder used by the old WPCode/PHP Snippets version of the share API. */
	public static function legacy_dir() {
		return trailingslashit( WP_CONTENT_DIR ) . 'uploads/musicmap_packs/';
	}

	/** Copy share codes saved by the old snippet (JSON files) into the packs table. Files are left in place. */
	public static function migrate_legacy_files() {
		global $wpdb;
		$dir = self::legacy_dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$moved = 0;
		foreach ( (array) glob( $dir . '*.json' ) as $file ) {
			$code = strtoupper( basename( $file, '.json' ) );
			if ( ! preg_match( self::CODE_RE, $code ) ) {
				continue; // rate-limit files (mmrl_…) and anything unexpected
			}
			$payload = json_decode( (string) file_get_contents( $file ), true );
			if ( ! is_array( $payload ) || ! isset( $payload['pack'] ) || ! is_array( $payload['pack'] ) ) {
				continue;
			}
			$pack = $payload['pack'];
			// files written before v1.1.1 stored "&" as "&amp;"
			if ( (int) ( $payload['fmt'] ?? 1 ) < 2 ) {
				array_walk_recursive(
					$pack,
					function ( &$v ) {
						if ( is_string( $v ) ) {
							$v = html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						}
					}
				);
			}
			$json    = wp_json_encode( $pack );
			$created = (int) ( $payload['created'] ?? time() );
			if ( self::is_expired( gmdate( 'Y-m-d H:i:s', $created ) ) ) {
				continue; // don't resurrect codes that have already expired
			}
			$ok      = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO ' . self::table( 'packs' ) . ' (code,name,track_count,size_bytes,views,ip_hash,created_gmt,pack) VALUES (%s,%s,%d,%d,%d,%s,%s,%s)',
					$code,
					self::pack_name( $pack ),
					self::track_count( $pack ),
					strlen( $json ),
					(int) ( $payload['views'] ?? 0 ),
					preg_match( '/^[0-9a-f]{64}$/', (string) ( $payload['ip'] ?? '' ) ) ? $payload['ip'] : '',
					gmdate( 'Y-m-d H:i:s', $created ),
					$json
				)
			);
			$moved += $ok ? 1 : 0;
		}
		return $moved;
	}

	/** Old snippet files still on disk (packs + rate-limit logs). */
	public static function legacy_file_count() {
		$dir = self::legacy_dir();
		return is_dir( $dir ) ? count( (array) glob( $dir . '*.json' ) ) : 0;
	}

	/** Delete the old snippet's JSON files and folder (only .json + its own index.php/.htaccess). */
	public static function delete_legacy_files() {
		$dir = self::legacy_dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$n = 0;
		foreach ( (array) glob( $dir . '*.json' ) as $f ) {
			wp_delete_file( $f );
			$n += file_exists( $f ) ? 0 : 1;
		}
		foreach ( array( 'index.php', '.htaccess' ) as $f ) {
			if ( file_exists( $dir . $f ) ) {
				wp_delete_file( $dir . $f );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- only succeeds if now empty
		return $n;
	}

	// ── Packs ───────────────────────────────────────────────────────────

	public static function pack_name( $pack ) {
		return mb_substr( is_string( $pack['name'] ?? null ) ? $pack['name'] : '', 0, 80 );
	}

	/** Songs in a pack, or stops on a tour. */
	public static function track_count( $pack ) {
		if ( is_array( $pack['stops'] ?? null ) && ! isset( $pack['tracks'] ) && ! isset( $pack['videos'] ) ) {
			return count( $pack['stops'] );
		}
		$n = is_array( $pack['tracks'] ?? null ) ? count( $pack['tracks'] ) : 0;
		if ( ! $n && is_array( $pack['videos'] ?? null ) ) {
			foreach ( $pack['videos'] as $v ) {
				$n += is_array( $v['tracks'] ?? null ) ? count( $v['tracks'] ) : 0;
			}
		}
		return $n;
	}

	private static function new_code() {
		$code = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$code .= self::CODE_CHARS[ random_int( 0, strlen( self::CODE_CHARS ) - 1 ) ];
		}
		return $code;
	}

	/**
	 * Store a (sanitised) pack and return its new code, or '' if no free code was found.
	 * A public pack is listed in Public Packs, with its icon and subtitle kept for the list.
	 */
	public static function save_pack( array $pack, $ip_hash, $public = false, $kind = 'pack', $owner = '' ) {
		global $wpdb;
		$json = wp_json_encode( $pack );
		if ( ! is_string( $json ) || '' === $json ) {
			return ''; // never hand out a code for something that can't be read back
		}
		for ( $tries = 0; $tries < 20; $tries++ ) {
			$code = self::new_code();
			// INSERT IGNORE + primary key = atomic claim; a taken code simply inserts 0 rows
			$ok = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO ' . self::table( 'packs' ) . ' (code,name,track_count,size_bytes,views,ip_hash,created_gmt,pack,public,icon,subtitle,kind,owner) VALUES (%s,%s,%d,%d,0,%s,%s,%s,%d,%s,%s,%s,%s)',
					$code,
					self::pack_name( $pack ),
					self::track_count( $pack ),
					strlen( $json ),
					$ip_hash,
					gmdate( 'Y-m-d H:i:s' ),
					$json,
					$public ? 1 : 0,
					mb_substr( is_string( $pack['icon'] ?? null ) ? $pack['icon'] : '', 0, 8 ),
					'tour' === $kind ? mb_substr( $pack['about'], 0, 80 ) : mb_substr( is_string( $pack['subtitle'] ?? null ) && '' !== $pack['subtitle'] ? $pack['subtitle'] : ( is_string( $pack['source'] ?? null ) ? $pack['source'] : '' ), 0, 80 ),
					'tour' === $kind ? 'tour' : 'pack',
					$owner
				)
			);
			if ( $ok ) {
				return $code;
			}
		}
		return '';
	}

	/** Replace a shared tour with its maker's new version (MusicMap_Tours has checked it's theirs). */
	public static function update_tour( $code, array $tour, $public ) {
		global $wpdb;
		$json = wp_json_encode( $tour );
		if ( ! is_string( $json ) || '' === $json ) {
			return false;
		}
		return false !== $wpdb->update(
			self::table( 'packs' ),
			array(
				'name'        => self::pack_name( $tour ),
				'track_count' => self::track_count( $tour ),
				'size_bytes'  => strlen( $json ),
				'pack'        => $json,
				'public'      => $public ? 1 : 0,
				'icon'        => mb_substr( $tour['icon'], 0, 8 ),
				'subtitle'    => mb_substr( $tour['about'], 0, 80 ),
			),
			array( 'code' => $code, 'kind' => 'tour' ),
			array( '%s', '%d', '%d', '%s', '%d', '%s', '%s' ),
			array( '%s', '%s' )
		);
	}

	/** Fetch a pack (or tour) by code and count the view. Returns null if missing, expired or the other kind. */
	public static function load_pack( $code, $kind = 'pack' ) {
		global $wpdb;
		if ( ! preg_match( self::CODE_RE, $code ) || self::is_builtin_code( $code ) ) {
			return null; // a default pack's rating code isn't a share code
		}
		$t   = self::table( 'packs' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE code = %s", $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name
		if ( ! $row || $kind !== $row['kind'] ) {
			return null;
		}
		if ( empty( $row['public'] ) && self::is_expired( $row['created_gmt'] ) ) { // public packs stay until an admin removes them
			self::delete_packs( array( $code ) );
			return null;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET views = views + 1 WHERE code = %s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row['views'] = (int) $row['views'] + 1;
		$row['pack']  = json_decode( $row['pack'], true );
		return $row;
	}

	public static function get_pack_row( $code ) {
		global $wpdb;
		if ( ! preg_match( self::CODE_RE, $code ) ) {
			return null;
		}
		$t = self::table( 'packs' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE code = %s", $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function is_expired( $created_gmt ) {
		$days = (int) MusicMap_Settings::get( 'pack_expiry_days' );
		return strtotime( $created_gmt . ' UTC' ) < time() - $days * DAY_IN_SECONDS;
	}

	/** Admin listing. $orderby is whitelisted. */
	public static function list_packs( $search, $orderby, $order, $per_page, $page ) {
		global $wpdb;
		$t       = self::table( 'packs' );
		$cols    = array( 'code', 'name', 'track_count', 'size_bytes', 'views', 'created_gmt', 'public', 'installs', 'rating_count', 'kind' );
		$orderby = in_array( $orderby, $cols, true ) ? $orderby : 'created_gmt';
		$order   = 'ASC' === strtoupper( (string) $order ) ? 'ASC' : 'DESC';
		$where   = '';
		$args    = array();
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = 'WHERE code LIKE %s OR name LIKE %s';
			$args  = array( $like, $like );
		}
		$total_sql = "SELECT COUNT(*) FROM $t $where";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $total_sql, $args ) ) : $wpdb->get_var( $total_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows_sql  = "SELECT code,name,track_count,size_bytes,views,created_gmt,public,installs,rating_sum,rating_count,kind FROM $t $where ORDER BY $orderby $order LIMIT %d OFFSET %d";
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array( $rows, $total );
	}

	/**
	 * Public Packs for the app: name search; most installed, top rated, newest or A–Z. Only list fields, never the pack itself.
	 *
	 * @return array{0: array, 1: int} rows and the total
	 */
	public static function list_public( $search, $sort, $per_page, $page, $kind = 'pack' ) {
		global $wpdb;
		$t     = self::table( 'packs' );
		$where = 'WHERE public = 1 AND kind = %s';
		$args  = array( $kind );
		if ( '' !== $search ) {
			$where .= ' AND name LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		$orders = array(
			'popular' => 'installs DESC, views DESC, created_gmt DESC',
			'rating'  => '(rating_count > 0) DESC, rating_sum / GREATEST(rating_count, 1) DESC, rating_count DESC, installs DESC',
			'new'     => 'created_gmt DESC',
			'title'   => 'name ASC, created_gmt DESC',
		);
		$order = $orders[ $sort ] ?? $orders['popular'];
		$whole = 'tour' === $kind ? ',pack' : ''; // a tour's length is worked out from its stops
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t $where", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT code,name,icon,subtitle,track_count,views,installs,rating_sum,rating_count,created_gmt$whole FROM $t $where ORDER BY $order LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array( is_array( $rows ) ? $rows : array(), $total );
	}

	/** A device's star rating for a pack (1–5), or 0 to take it back. Keeps the pack's totals in step. */
	public static function rate_pack( $code, $voter, $stars ) {
		global $wpdb;
		$v = self::table( 'votes' );
		if ( $stars > 0 ) {
			$wpdb->replace( $v, array( 'code' => $code, 'voter' => $voter, 'stars' => $stars, 'updated_gmt' => gmdate( 'Y-m-d H:i:s' ) ), array( '%s', '%s', '%d', '%s' ) );
		} else {
			$wpdb->delete( $v, array( 'code' => $code, 'voter' => $voter ), array( '%s', '%s' ) );
		}
		$t = self::table( 'packs' );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET rating_sum = (SELECT COALESCE(SUM(stars),0) FROM $v WHERE code = %s), rating_count = (SELECT COUNT(*) FROM $v WHERE code = %s) WHERE code = %s", $code, $code, $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::rating_of( $code );
	}

	/** The average rating (one decimal), or null when nobody has rated it. The number of ratings stays private. */
	public static function rating_of( $code ) {
		global $wpdb;
		$t   = self::table( 'packs' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT rating_sum, rating_count FROM $t WHERE code = %s", $code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::average( $row );
	}

	public static function average( $row ) {
		return ( $row && (int) $row['rating_count'] > 0 ) ? round( (int) $row['rating_sum'] / (int) $row['rating_count'], 1 ) : null;
	}

	/** Record that a device added (or removed) a pack, and keep the pack's install count in step. */
	public static function set_installed( $code, $device, $on ) {
		global $wpdb;
		$i = self::table( 'installs' );
		if ( $on ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $i (code,device,created_gmt) VALUES (%s,%s,%s)", $code, $device, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$wpdb->delete( $i, array( 'code' => $code, 'device' => $device ), array( '%s', '%s' ) );
		}
		$t = self::table( 'packs' );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET installs = (SELECT COUNT(*) FROM $i WHERE code = %s) WHERE code = %s", $code, $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Admin: list or unlist packs in Public Packs. */
	public static function set_public( array $codes, $public ) {
		global $wpdb;
		$n = 0;
		foreach ( $codes as $code ) {
			if ( preg_match( self::CODE_RE, (string) $code ) ) {
				$n += (int) $wpdb->update( self::table( 'packs' ), array( 'public' => $public ? 1 : 0 ), array( 'code' => $code ), array( '%d' ), array( '%s' ) );
			}
		}
		return $n;
	}

	public static function delete_packs( array $codes ) {
		global $wpdb;
		$n = 0;
		foreach ( $codes as $code ) {
			if ( preg_match( self::CODE_RE, (string) $code ) ) {
				$n += (int) $wpdb->delete( self::table( 'packs' ), array( 'code' => $code ), array( '%s' ) );
				$wpdb->delete( self::table( 'votes' ), array( 'code' => $code ), array( '%s' ) );
				$wpdb->delete( self::table( 'installs' ), array( 'code' => $code ), array( '%s' ) );
			}
		}
		return $n;
	}

	public static function purge_expired_packs() {
		global $wpdb;
		$days   = (int) MusicMap_Settings::get( 'pack_expiry_days' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$t      = self::table( 'packs' );
		$keep   = array_keys( self::BUILTIN_CODES ); // default packs' rating rows never expire
		$in     = implode( ',', array_fill( 0, count( $keep ), '%s' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE created_gmt < %s AND public = 0 AND code NOT IN ($in)", array_merge( array( $cutoff ), $keep ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function count( $table ) {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table( $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	// ── Cache ───────────────────────────────────────────────────────────

	/** @param bool $allow_expired also return an entry past its expiry (e.g. a known video while YouTube lookups are down) */
	public static function cache_get( $key, $allow_expired = false ) {
		global $wpdb;
		$t   = self::table( 'cache' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT value, expires_gmt FROM $t WHERE cache_key = %s", $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row || ( ! $allow_expired && strtotime( $row['expires_gmt'] . ' UTC' ) < time() ) ) {
			return null;
		}
		return json_decode( $row['value'], true );
	}

	/**
	 * Several entries in one query (expired ones included): key => value.
	 *
	 * @param string[] $keys at most 200
	 */
	public static function cache_get_many( $keys ) {
		global $wpdb;
		$keys = array_slice( array_values( array_unique( array_map( 'strval', (array) $keys ) ) ), 0, 200 );
		if ( ! $keys ) {
			return array();
		}
		$t     = self::table( 'cache' );
		$marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT cache_key, value FROM $t WHERE cache_key IN ($marks)", $keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['cache_key'] ] = json_decode( $r['value'], true );
		}
		return $out;
	}

	public static function cache_set( $key, $type, $value, $ttl ) {
		global $wpdb;
		$wpdb->replace(
			self::table( 'cache' ),
			array(
				'cache_key'   => substr( $key, 0, 190 ),
				'type'        => substr( $type, 0, 32 ),
				'value'       => wp_json_encode( $value ),
				'created_gmt' => gmdate( 'Y-m-d H:i:s' ),
				'expires_gmt' => gmdate( 'Y-m-d H:i:s', time() + (int) $ttl ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	public static function cache_summary() {
		global $wpdb;
		$t = self::table( 'cache' );
		return $wpdb->get_results( "SELECT type, COUNT(*) AS entries, SUM(LENGTH(value)) AS bytes, MIN(created_gmt) AS oldest, MAX(created_gmt) AS newest FROM $t GROUP BY type ORDER BY type", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function cache_list( $type, $limit = 200 ) {
		global $wpdb;
		$t = self::table( 'cache' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT cache_key, type, LENGTH(value) AS bytes, created_gmt, expires_gmt FROM $t WHERE type = %s ORDER BY created_gmt DESC LIMIT %d", $type, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function cache_delete_type( $type ) {
		global $wpdb;
		return '' === $type
			? (int) $wpdb->query( 'DELETE FROM ' . self::table( 'cache' ) ) // phpcs:ignore WordPress.DB.PreparedSQL
			: (int) $wpdb->delete( self::table( 'cache' ), array( 'type' => $type ), array( '%s' ) );
	}

	public static function cache_purge_expired() {
		global $wpdb;
		$t = self::table( 'cache' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE expires_gmt < %s", gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	// ── Rate limits ─────────────────────────────────────────────────────

	/** Count one hit for this hashed IP + action; false when over $max within $window seconds. */
	public static function rate_hit( $ip_hash, $action, $max, $window ) {
		global $wpdb;
		$t   = self::table( 'rate' );
		$key = hash( 'sha256', $ip_hash . '|' . $action );
		$now = time();
		$old = $now - $window;
		// count first, then look: a burst of requests at once can't all slip in under the limit
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (rate_key,action,hits,window_start) VALUES (%s,%s,0,%d)", $key, $action, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET hits = 0, window_start = %d WHERE rate_key = %s AND window_start < %d", $now, $key, $old ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET hits = hits + 1 WHERE rate_key = %s AND hits <= %d", $key, $max ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hits = $wpdb->get_var( $wpdb->prepare( "SELECT hits FROM $t WHERE rate_key = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return null !== $hits && (int) $hits <= $max;
	}

	// ── Slots: how many slow outside lookups may run at once ────────────

	/**
	 * Take one of $max places for a slow lookup; false when all are busy. Each one holds a PHP worker while it
	 * waits, so without this a flood of them could stop the whole site answering. Given back when the request
	 * ends (or after two and a half minutes, if it died).
	 */
	public static function take_slot( $pool, $max ) {
		global $wpdb;
		$t     = self::table( 'cache' );
		$token = bin2hex( random_bytes( 8 ) );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE type = 'slot' AND expires_gmt < %s", $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		for ( $i = 0; $i < $max; $i++ ) {
			$key = 'slot:' . $pool . ':' . $i;
			$ok  = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (cache_key,type,value,created_gmt,expires_gmt) VALUES (%s,'slot',%s,%s,%s)", $key, wp_json_encode( $token ), $now, gmdate( 'Y-m-d H:i:s', time() + 150 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $ok ) {
				register_shutdown_function(
					function () use ( $t, $key, $token ) {
						global $wpdb;
						$wpdb->delete( $t, array( 'cache_key' => $key, 'value' => wp_json_encode( $token ) ), array( '%s', '%s' ) );
					}
				);
				return true;
			}
		}
		return false;
	}

	public static function rate_summary() {
		global $wpdb;
		$t = self::table( 'rate' );
		return $wpdb->get_results( "SELECT action, COUNT(*) AS visitors, SUM(hits) AS hits, MAX(window_start) AS latest FROM $t GROUP BY action ORDER BY action", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function rate_clear() {
		global $wpdb;
		return (int) $wpdb->query( 'DELETE FROM ' . self::table( 'rate' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}
}
