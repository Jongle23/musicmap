<?php
/**
 * Link previews: Open Graph / Twitter tags for pages that show MusicMap.
 *
 * Chat apps and social sites build a preview from these tags without running JavaScript, so they are
 * written here, server-side. A MusicMap share link (?ml_ch=…) gets text about what was shared:
 *   ml_ch=song  + ml_t / ml_a           → "♪ Title — Artist"
 *   ml_ch=radio|popular|made|roots + ml_n/ml_p → "Listen to <name> near <place>" / "Listen around <place>"
 * A Traverse link (?traverse=biome-beats or local-listening) has its own fixed text and banner, and is a page of its
 * own for search engines. Anything else in that parameter is ignored.
 * A pack link (?mm_pack=CODE) names the pack if it's a public one, and a built-in tour's link (?mm_tour=id) its tour.
 * Christmas packs and the Christmas tour get a banner each, in their mode's style.
 * The New Year's Eve tour's link is a page of its own for search engines too, with its banner and dates.
 * Everything from the address is untrusted: limited in length, stripped of tags, always placed inside a
 * fixed sentence (so a link can't make the preview say just anything), and escaped on output.
 */

defined( 'ABSPATH' ) || exit;

class MusicMap_Preview {

	const CHANNELS = array(
		'popular' => 'Popular',
		'made'    => 'Homegrown',
		'roots'   => 'Roots',
		'genres'  => 'Popular',
		'radio'   => 'Radio',
		'song'    => '',
	);

	/** The Traverse link being opened, or null. Only these two exist; nothing from the address is shown. */
	private static function traverse() {
		$pages = array(
			'biome-beats'     => array(
				'title' => 'Traverse: a musical road trip | MusicMap',
				'desc'  => 'Set off in a pixel car and hear a new soundtrack at every stop. A few songs, then the road or the sea takes you somewhere new on a real map.',
				'alt'   => 'Traverse on MusicMap: a pixel-art red car drives along a coast road toward a sailboat',
			),
			'local-listening' => array(
				'title' => 'Traverse: fly the world by ear | MusicMap',
				'desc'  => 'A vintage plane carries you to a new city every few songs. Hear top charts, homegrown artists and live local radio from around the world.',
				'alt'   => 'Traverse on MusicMap: a vintage airliner flies from Paris to Tokyo above a radio dial',
			),
		);
		$v = isset( $_GET['traverse'] ) && is_string( $_GET['traverse'] ) ? sanitize_key( wp_unslash( $_GET['traverse'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only, matched against the list above
		return isset( $pages[ $v ] ) && ! isset( $_GET['ml_ch'] ) && ! isset( $_GET['mm_pack'] ) && ! isset( $_GET['mm_tour'] ) ? array( 'slug' => $v ) + $pages[ $v ] : null; // phpcs:ignore WordPress.Security.NonceVerification
	}

	const TOURS = array( // the same ids and names as TOURS in the app
		'christmas'  => array( 'Christmas around the world', 'Follow Christmas night from east to west: twelve places, and the songs people there sing.' ),
		'santa'      => array( 'Follow Santa live', 'On Christmas Eve, Santa flies around the world with midnight. Ride along, with Christmas songs all the way.' ),
		'newyear'    => array( 'New Year’s Eve around the world', 'Follow midnight from the first countdown on Earth to the last, with livestreams and the songs people play.' ),
		'edm'        => array( 'How the world learned to rave', 'Electronic dance music in thirteen stops: German machines, a Chicago warehouse, an Ibiza summer and a festival field in Belgium.' ),
		'blues'      => array( 'Blues up the river', 'From the Mississippi Delta to a plugged-in Chicago, and over the ocean.' ),
		'jazz'       => array( 'Jazz takes the train', 'Five cities, each of which changed how jazz was played.' ),
		'rumba'      => array( 'Rumba, there and back', 'African rhythms crossed to Cuba, sailed home on records, and danced on to New York.' ),
		'reggae'     => array( 'Reggae goes abroad', 'What Jamaica’s sound systems started in four other cities.' ),
		'fiddle'     => array( 'The fiddle crosses the sea', 'Scottish tunes sail west and turn up in country music.' ),
		'harbor'     => array( 'Songs of the harbor', 'Four port cities and the songs of longing that grew up in them.' ),
		'silk'       => array( 'Songs of the Silk Road', 'Poets, modes and devotion, from the Bosphorus to Lahore.' ),
		'westafrica' => array( 'West Africa plugs in', 'Highlife, Afrobeat and the guitars of the Sahara.' ),
	);

	/** The pack or built-in tour being opened, or null: title, desc, the one address part to keep, and whether it's a Christmas one. */
	private static function pack_or_tour() {
		static $found = false;
		if ( false !== $found ) {
			return $found;
		}
		$found = null;
		$code  = strtoupper( self::arg( 'mm_pack', 12 ) );
		if ( preg_match( MusicMap_Store::CODE_RE, $code ) ) {
			$found = array(
				'title' => 'A music pack for you on MusicMap',
				'desc'  => 'Someone shared a music pack with you: a soundtrack for the places you go. Tap to see it and add it.',
				'keep'  => array( 'mm_pack' => $code ),
				'xmas'  => false,
			);
			// only packs anyone can browse are named here; a code-only one stays between the people who have its code
			$row  = MusicMap_Store::is_builtin_code( $code ) ? null : MusicMap_Store::get_pack_row( $code );
			$pack = $row && ! empty( $row['public'] ) && 'pack' === $row['kind'] ? json_decode( $row['pack'], true ) : null;
			$name = is_array( $pack ) ? trim( preg_replace( '/[\x00-\x1F\x7F]+|\s+/u', ' ', wp_strip_all_tags( MusicMap_Store::pack_name( $pack ) ) ) ) : '';
			if ( '' !== $name ) {
				$n              = MusicMap_Store::track_count( $pack );
				$found['title'] = $name . ': a music pack on MusicMap';
				$found['desc']  = 'A pack of ' . $n . ( 1 === $n ? ' song' : ' songs' ) . ' for the places you go, made by a MusicMap listener. Tap to add it.';
				$found['xmas']  = (bool) preg_match( '/\b(christmas|xmas|navidad|noël|noel|yule|santa)\b/iu', $name );
			}
			return $found;
		}
		$id = self::arg( 'mm_tour', 20 );
		if ( isset( self::TOURS[ $id ] ) ) {
			$found = array(
				'title' => self::TOURS[ $id ][0] . ': a music tour on MusicMap',
				'desc'  => self::TOURS[ $id ][1],
				'keep'  => array( 'mm_tour' => $id ),
				'xmas'  => in_array( $id, array( 'christmas', 'santa' ), true ),
			);
			if ( 'newyear' === $id ) {
				$year           = (int) gmdate( 'Y', time() - 31 * DAY_IN_SECONDS ); // the year that's ending: still the same one all January, as in the app
				$found['title'] = 'New Year’s Eve around the world: live countdowns to ' . ( $year + 1 ) . ' | MusicMap';
				$found['desc']  = 'Follow midnight through 77 cities, from the first countdown on Earth to the last, with livestreams, fireworks and the songs people play. Free, until January 31.';
				$found['year']  = $year;
			}
		} elseif ( preg_match( MusicMap_Store::CODE_RE . 'D', $id ) ) { // one somebody shared: only a public one is named
			$row   = MusicMap_Store::is_builtin_code( $id ) ? null : MusicMap_Store::get_pack_row( $id );
			$tour  = $row && ! empty( $row['public'] ) && 'tour' === $row['kind'] ? MusicMap_Tours::clean( json_decode( $row['pack'], true ) ) : null;
			$found = array(
				'title' => $tour ? $tour['name'] . ': a music tour on MusicMap' : 'A music tour for you on MusicMap',
				'desc'  => $tour && '' !== $tour['about'] ? $tour['about'] : ( $tour ? count( $tour['stops'] ) . ' stops around the world, with songs and a story at each. Made by a MusicMap listener.' : 'Someone shared a music tour with you: a trip with songs and a story at every stop. Tap to set off.' ),
				'keep'  => array( 'mm_tour' => $id ),
				'xmas'  => $tour && preg_match( '/\b(christmas|xmas|navidad|noël|noel|yule|santa)\b/iu', $tour['name'] ),
			);
		}
		return $found;
	}

	/** A link that's a page of its own for search engines, with its own title and address: Traverse, and New Year's Eve. */
	private static function own_page() {
		$t = self::traverse();
		if ( $t ) {
			return $t;
		}
		$p = self::pack_or_tour();
		return $p && isset( $p['year'] ) ? $p : null;
	}

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'prepare' ) ); // before <head>: other plugins' tags must step aside in time
		add_action( 'wp_head', array( __CLASS__, 'tags' ), 1 );
	}

	public static function prepare() {
		if ( self::on_app_page() && self::describe()[1] ) {
			self::quiet_other_tags();
			$t = self::own_page();
			if ( $t ) {
				$title = function () use ( $t ) {
					return $t['title'];
				};
				add_filter( 'pre_get_document_title', $title, 999 );
				add_filter( 'wpseo_title', $title, 999 );
				add_filter( 'rank_math/frontend/title', $title, 999 );
			}
			add_action( 'wp_head', array( __CLASS__, 'hold_head' ), -999 );
			add_action( 'wp_head', array( __CLASS__, 'release_head' ), PHP_INT_MAX );
		}
	}

	private static $head_level = 0;

	/** Themes and snippets print preview tags too, and the last set can win: on a shared link only ours stay. */
	public static function hold_head() {
		ob_start();
		self::$head_level = ob_get_level();
	}

	public static function release_head() {
		if ( ! self::$head_level || ob_get_level() !== self::$head_level ) {
			return; // something else is holding the page: leave it alone
		}
		$head = (string) ob_get_clean();
		$ours = '';
		$mark = '#<!-- MusicMap link preview -->.*?<!-- /MusicMap link preview -->#s';
		if ( preg_match( $mark, $head, $m ) ) {
			$ours = $m[0];
			$drop = '#<meta\s[^>]*?(?:property|name)\s*=\s*["\'](?:og:|twitter:|article:|description["\'])[^>]*>\s*#i';
			$rest = preg_replace( $drop, '', str_replace( $ours, '', $head ) );
			if ( null !== $rest && self::own_page() ) {
				$rest = preg_replace( '#<link\s[^>]*?rel\s*=\s*["\']canonical["\'][^>]*>\s*#i', '', $rest );
			}
			if ( null !== $rest ) {
				$head = $ours . "\n" . $rest;
			}
		}
		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page's own head, already escaped by whoever wrote it
	}

	private static function on_app_page() {
		$post = get_post();
		return is_singular() && $post && ( has_shortcode( $post->post_content, 'musicmap' ) || has_shortcode( $post->post_content, 'MusicMap' ) );
	}

	/** A short, plain-text value from the address (or ''). */
	private static function arg( $key, $max ) {
		if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only display text
			return '';
		}
		$v = wp_strip_all_tags( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$v = preg_replace( '/[\x00-\x1F\x7F]+|\s+/u', ' ', $v );
		return mb_substr( trim( (string) $v ), 0, $max );
	}

	/** Title and description for this request. */
	private static function describe() {
		$site = array(
			'title' => 'MusicMap',
			'desc'  => 'Wander your world in music: biome soundtracks, live local radio, and the songs and artists from wherever you are.',
		);
		$t = self::traverse();
		if ( $t ) {
			return array( $t, true );
		}
		$p = self::pack_or_tour();
		if ( $p ) {
			return array( $p, true );
		}
		$ch = isset( $_GET['ml_ch'] ) ? sanitize_key( wp_unslash( $_GET['ml_ch'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $ch || ! array_key_exists( $ch, self::CHANNELS ) ) {
			return array( $site, false );
		}
		$place = self::arg( 'ml_p', 60 );
		if ( 'song' === $ch ) {
			$t = self::arg( 'ml_t', 90 );
			$a = self::arg( 'ml_a', 70 );
			if ( '' === $t || '' === $a ) {
				return array( $site, false );
			}
			return array(
				array(
					'title' => '♪ ' . $t . ' — ' . $a,
					'desc'  => 'Someone shared a song with you on MusicMap. Tap to listen.',
				),
				true,
			);
		}
		$name  = self::arg( 'ml_n', 70 );
		$label = self::CHANNELS[ $ch ];
		if ( '' !== $name ) {
			$title = 'Listen to ' . $name . ( '' !== $place ? ' near ' . $place : '' );
		} elseif ( '' !== $place ) {
			$title = 'Listen around ' . $place;
		} else {
			$title = 'Listen on MusicMap';
		}
		$desc = ( '' !== $place ? $label . ' around ' . $place : $label ) . ' on MusicMap: live local radio, the area\'s top songs and its homegrown artists. Tap to listen.';
		return array(
			array(
				'title' => $title,
				'desc'  => $desc,
			),
			true,
		);
	}

	public static function tags() {
		if ( ! self::on_app_page() ) {
			return;
		}
		list( $d, $is_share ) = self::describe();

		// SEO plugins write their own tags for the page. For a share link ours are the useful ones, so theirs
		// step aside; for the plain page, theirs win and we add nothing.
		$seo = defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
		if ( $seo && ! $is_share ) {
			return;
		}

		$trip  = self::traverse();
		$url   = $is_share ? self::current_url() : get_permalink();
		$image = MUSICMAP_URL . 'assets/' . ( $trip ? 'musicmap-traverse-' . $trip['slug'] : 'musicmap-share-card' ) . '.png';
		if ( $trip ) {
			$url   = add_query_arg( 'traverse', $trip['slug'], get_permalink() );
			$image = add_query_arg( 'v', MUSICMAP_VERSION, $image ); // a redrawn banner gets a new address, so apps fetch it again
		}
		$p   = $trip ? null : self::pack_or_tour();
		$alt = $trip ? $trip['alt'] : 'MusicMap: wander your world in music';
		if ( $p ) {
			$url = add_query_arg( $p['keep'], get_permalink() ); // both are checked above: letters and digits only
			if ( isset( $p['year'] ) ) {
				$image = add_query_arg( 'v', MUSICMAP_VERSION, MUSICMAP_URL . 'assets/musicmap-newyear.png' );
				$alt   = 'New Year on MusicMap: a vintage plane flies from Sydney to New York among fireworks, over a radio dial tuned almost to the new year';
			}
			if ( $p['xmas'] ) {
				$tour  = isset( $p['keep']['mm_tour'] ); // packs are Biome Beats' pixel art, tours are Local Listening's radio
				$image = add_query_arg( 'v', MUSICMAP_VERSION, MUSICMAP_URL . 'assets/musicmap-christmas' . ( $tour ? '-local' : '' ) . '.png' );
				$alt   = $tour ? 'Christmas on MusicMap: a tin-toy Santa flies his sleigh from Oberndorf to Tokyo, over a radio dial hung with lights' : 'Christmas on MusicMap: pixel-art Santa flies his sleigh past the moon, over a snowy village';
			}
		}
		$tags  = array(
			'og:type'             => 'website',
			'og:site_name'        => get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'MusicMap',
			'og:title'            => $d['title'],
			'og:description'      => $d['desc'],
			'og:url'              => $url,
			'og:image'            => $image,
			'og:image:width'      => '1200',
			'og:image:height'     => '630',
			'og:image:alt'        => $alt,
			'twitter:card'        => 'summary_large_image',
			'twitter:title'       => $d['title'],
			'twitter:description' => $d['desc'],
			'twitter:image'       => $image,
			'twitter:image:alt'   => $alt,
		);
		echo "\n<!-- MusicMap link preview -->\n";
		foreach ( $tags as $prop => $content ) {
			$attr = 0 === strpos( $prop, 'twitter:' ) ? 'name' : 'property';
			$val  = in_array( $prop, array( 'og:url', 'og:image', 'twitter:image' ), true ) ? esc_url( $content ) : esc_attr( $content );
			printf( "<meta %s=\"%s\" content=\"%s\">\n", esc_attr( $attr ), esc_attr( $prop ), $val ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped just above
		}
		if ( $is_share ) {
			printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( $d['desc'] ) );
		}
		if ( self::own_page() ) {
			printf( "<link rel=\"canonical\" href=\"%s\">\n", esc_url( $url ) );
		}
		if ( $p && isset( $p['year'] ) ) { // when it is and that it's online, for search engines
			$event = array(
				'@context'            => 'https://schema.org',
				'@type'               => 'Event',
				'name'                => self::TOURS['newyear'][0],
				'description'         => $d['desc'],
				'startDate'           => $p['year'] . '-12-31T10:00:00Z', // midnight in Kiritimati
				'endDate'             => ( $p['year'] + 1 ) . '-01-31T23:59:59Z',
				'eventStatus'         => 'https://schema.org/EventScheduled',
				'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode',
				'location'            => array(
					'@type' => 'VirtualLocation',
					'url'   => $url,
				),
				'image'               => array( $image ),
				'isAccessibleForFree' => true,
				'organizer'           => array(
					'@type' => 'Organization',
					'name'  => 'MusicMap',
					'url'   => get_permalink(),
				),
			);
			echo '<script type="application/ld+json">' . wp_json_encode( $event, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, with < and > encoded
		}
		echo "<!-- /MusicMap link preview -->\n";
	}

	/** This page's address with only MusicMap's share parameters kept (and nothing else from the request). */
	private static function current_url() {
		$keep = array();
		foreach ( array( 'ml_lat', 'ml_lon', 'ml_ch', 'ml_st', 'ml_t', 'ml_a', 'ml_g', 'ml_v', 'ml_n', 'ml_p' ) as $k ) {
			$v = self::arg( $k, 160 );
			if ( '' !== $v ) {
				$keep[ $k ] = $v;
			}
		}
		return add_query_arg( array_map( 'rawurlencode', $keep ), get_permalink() );
	}

	/** Stop other plugins' Open Graph tags for this request (so a share link's preview isn't overridden). */
	private static function quiet_other_tags() {
		add_filter( 'jetpack_enable_open_graph', '__return_false' );
		add_filter(
			'wpseo_frontend_presenters',
			function ( $presenters ) {
				return array_filter(
					(array) $presenters,
					function ( $p ) {
						$c = is_object( $p ) ? get_class( $p ) : '';
						return false === strpos( $c, 'Open_Graph' ) && false === strpos( $c, 'Twitter' ) && false === strpos( $c, 'Meta_Description' );
					}
				);
			}
		);
		add_filter( 'rank_math/opengraph/facebook', '__return_false' );
		add_filter( 'rank_math/opengraph/twitter', '__return_false' );
	}
}
