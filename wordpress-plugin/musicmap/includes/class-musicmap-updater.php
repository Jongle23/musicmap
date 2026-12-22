<?php
/**
 * Updates from GitHub: this site's Plugins page offers new MusicMap versions like any other plugin's.
 *
 * It only ever asks one public repository, named here and not in a setting. The version number is read from the branch
 * picked under MusicMap > Settings; the download is that version's own tag, so a half-finished push can't be installed.
 * WordPress does the rest (capability checks, unpacking, rolling back a failed update). Nothing about the site is sent.
 */

defined( 'ABSPATH' ) || exit;

class MusicMap_Updater {

	const REPO     = 'Jongle23/musicmap';
	const BRANCHES = array( 'main', 'beta' );
	const LAST     = 'musicmap_update_check';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'offer' ), 10, 3 ); // for plugins whose Update URI is on github.com
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'updated' ), 20, 2 );
		add_action( 'admin_post_musicmap_check_updates', array( __CLASS__, 'check_now' ) );
	}

	private static function page() {
		return 'https://github.com/' . self::REPO;
	}

	private static function branch() {
		$b = MusicMap_Settings::get( 'update_branch' );
		return in_array( $b, self::BRANCHES, true ) ? $b : 'main';
	}

	/** The newest version on the branch, or '' when GitHub can't be reached or says something odd. */
	private static function newest() {
		$res = wp_safe_remote_get(
			'https://raw.githubusercontent.com/' . self::REPO . '/' . self::branch() . '/wordpress-plugin/musicmap/musicmap.php',
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 4096, // the header is all it needs
				'user-agent'          => 'MusicMap/' . MUSICMAP_VERSION, // (WordPress's own would name this site)
			)
		);
		$ok = ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res )
			&& preg_match( '/^ \* Version:\s+(\d{1,4}\.\d{1,4}(?:\.\d{1,4})?)\s*$/m', wp_remote_retrieve_body( $res ), $m );
		$v = $ok ? $m[1] : '';
		update_option( self::LAST, array( 'at' => time(), 'version' => $v ), false );
		return $v;
	}

	/** WordPress asks this whenever it looks for plugin updates. */
	public static function offer( $update, $plugin, $file ) {
		if ( plugin_basename( MUSICMAP_FILE ) !== $file ) {
			return $update;
		}
		$v = self::newest();
		if ( '' === $v ) {
			return $update;
		}
		return array(
			'slug'         => 'musicmap',
			'version'      => $v,
			'url'          => self::page(),
			'package'      => 'https://raw.githubusercontent.com/' . self::REPO . '/v' . $v . '/dist/musicmap.zip',
			'requires'     => $plugin['RequiresWP'],
			'requires_php' => $plugin['RequiresPHP'],
		);
	}

	/** The "View version details" window. */
	public static function details( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'musicmap' !== $args->slug ) {
			return $res;
		}
		$last = get_option( self::LAST, array() );
		$log  = self::page() . '/blob/' . self::branch() . '/CHANGELOG.md';
		return (object) array(
			'name'          => 'MusicMap',
			'slug'          => 'musicmap',
			'version'       => ! empty( $last['version'] ) ? $last['version'] : MUSICMAP_VERSION,
			'author'        => '<a href="https://jongle.me">Jongle</a>',
			'homepage'      => self::page(),
			'external'      => true,
			'sections'      => array( 'changelog' => '<p><a href="' . esc_url( $log ) . '" target="_blank" rel="noopener">' . esc_html__( 'See what changed in each version', 'musicmap' ) . '</a></p>' ),
			'download_link' => '',
		);
	}

	/** After MusicMap was updated or uploaded: clear W3 Total Cache, so visitors get the new version right away. */
	public static function updated( $upgrader, $info ) {
		if ( ! is_array( $info ) || 'plugin' !== ( isset( $info['type'] ) ? $info['type'] : '' ) ) {
			return;
		}
		$me   = plugin_basename( MUSICMAP_FILE );
		$list = isset( $info['plugins'] ) ? (array) $info['plugins'] : array();
		if ( isset( $info['plugin'] ) ) {
			$list[] = $info['plugin'];
		}
		if ( ! $list && is_callable( array( $upgrader, 'plugin_info' ) ) ) {
			$list[] = $upgrader->plugin_info(); // uploaded by hand
		}
		if ( in_array( $me, $list, true ) && function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
	}

	public static function check_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=musicmap_check_updates' ), 'musicmap_check_updates' );
	}

	/** "Check for updates now": ask again, then show the Plugins page, where the update (if any) is waiting. */
	public static function check_now() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You can\'t update plugins on this site.', 'musicmap' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'musicmap_check_updates' );
		wp_clean_plugins_cache( true );
		wp_update_plugins();
		$last = get_option( self::LAST, array() );
		$ok   = ! empty( $last['version'] );
		if ( $ok && version_compare( $last['version'], MUSICMAP_VERSION, '>' ) ) {
			wp_safe_redirect( self_admin_url( 'plugins.php?s=musicmap' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=' . MusicMap_Settings::PAGE . '&mm_checked=' . ( $ok ? '1' : '0' ) . '#mm-updates' ) );
		}
		exit;
	}

	/** The Updates part of MusicMap > Settings. */
	public static function settings_rows( $s ) {
		$last = get_option( self::LAST, array() );
		$name = MusicMap_Settings::OPTION . '[update_branch]';
		?>
		<h2 id="mm-updates"><?php esc_html_e( 'Updates', 'musicmap' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="mm_update_branch"><?php esc_html_e( 'Get versions from', 'musicmap' ); ?></label></th>
				<td>
					<select id="mm_update_branch" name="<?php echo esc_attr( $name ); ?>">
						<option value="main" <?php selected( $s['update_branch'], 'main' ); ?>><?php esc_html_e( 'Main: finished versions', 'musicmap' ); ?></option>
						<option value="beta" <?php selected( $s['update_branch'], 'beta' ); ?>><?php esc_html_e( 'Beta: every new version, sooner', 'musicmap' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'New versions come from MusicMap\'s GitHub page and show up under Plugins. To have them install by themselves, turn on auto-updates for MusicMap on that page, or in your update manager plugin if you use one.', 'musicmap' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'This site has', 'musicmap' ); ?></th>
				<td>
					<?php
					echo esc_html( MUSICMAP_VERSION ) . ' ';
					if ( ! empty( $last['at'] ) ) {
						/* translators: 1: how long ago, 2: version number */
						echo esc_html( empty( $last['version'] ) ? __( '(the last check couldn\'t reach GitHub)', 'musicmap' ) : sprintf( __( '(checked %1$s ago; the newest was %2$s)', 'musicmap' ), human_time_diff( (int) $last['at'] ), $last['version'] ) );
					}
					if ( current_user_can( 'update_plugins' ) ) {
						echo '<p><a class="button" href="' . esc_url( self::check_url() ) . '">' . esc_html__( 'Check for updates now', 'musicmap' ) . '</a></p>';
					}
					?>
				</td>
			</tr>
		</table>
		<?php
	}
}
