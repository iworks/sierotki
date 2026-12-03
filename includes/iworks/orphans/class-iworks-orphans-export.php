<?php
/**
 * Export functionality for Orphans plugin configuration.
 *
 * @package    WordPress
 * @subpackage Sierotki
 * @author     Marcin Pietrzak <marcin@iworks.pl>
 * @license    GPL-2.0+ <https://www.gnu.org/licenses/gpl-2.0.txt>
 * @link       https://wordpress.org/plugins/sierotki/
 * @copyright  2024-PLUGIN_TILL_YEAR Marcin Pietrzak
 */

/*
This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License, version 2, as
published by the Free Software Foundation.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

defined( 'ABSPATH' ) || exit; // Exit if accessed directly

/**
 * Handles the export functionality for Orphans plugin configuration.
 *
 * This class provides methods to export the plugin's configuration to a JSON file,
 * including optional WordPress settings, active plugins, and theme information.
 *
 * @since 3.3.0
 */
class iWorks_Orphans_Export {
	/**
	 * Plugin options handler.
	 *
	 * @since 3.3.0
	 * @var iWorks_Options
	 */
	private $options;

	/**
	 * Class constructor.
	 *
	 * Initializes the export functionality by setting up necessary hooks.
	 *
	 * @since 3.3.0
	 */
	public function __construct() {
		add_action( 'admin_print_scripts', array( $this, 'action_admin_print_scripts' ), PHP_INT_MAX );
	}

	/**
	 * Enqueues necessary admin scripts for the export functionality.
	 *
	 * Adds a jQuery script that handles the export form submission dynamically.
	 * The script is printed only on the plugin settings screen.
	 *
	 * @since 3.3.0
	 * @since 3.4.5 - restricted to the plugin settings screen.
	 * @action admin_print_scripts
	 *
	 * @return void
	 */
	public function action_admin_print_scripts() {
		$screen = get_current_screen();
		if ( ! $screen || 'appearance_page_iworks_orphan_index' !== $screen->id ) {
			return;
		}
		echo PHP_EOL;
		?><script id="<?php echo esc_attr( __CLASS__ ); ?>">
jQuery(document).ready(function($) {
	$('input[name=iworks_orphan_export]').on( 'click', function(e) {
		e.preventDefault();
		$form = $('<form method="post"></form>');
		$form.append('<input type="hidden" name="nonce" value="'+$(this).data('nonce') +'">');
		$form.append('<input type="hidden" name="extra" value="'+$('input[name=iworks_orphan_export_extra]').is(':checked') +'">');
		$('body').append($form);
		$form.submit();
	});
});
</script>
		<?php
	}

	/**
	 * Prepares and sends the configuration data as a JSON file download.
	 *
	 * Collects plugin settings and optionally WordPress environment data,
	 * then sends it as a downloadable JSON file with appropriate headers.
	 *
	 * @since 3.3.0
	 *
	 * @return void Exits the script after sending the file.
	 */
	public function send_json() {
		/**
		 * Capability + nonce checks, mirrored from the caller
		 * (iworks_orphan::send_json()) as defense-in-depth.
		 *
		 * @since 3.6.0
		 */
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce_value = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
		if ( empty( $nonce_value ) || ! wp_verify_nonce( $nonce_value, 'iworks_orphan_export' ) ) {
			return;
		}
		$add_wordpress_data = 'true' === sanitize_text_field( wp_unslash( $_POST['extra'] ?? '' ) );
		/**
		 * data
		 */
		$data = array(
			'Meta'      => array(
				'date'   => gmdate( 'c' ),
				'plugin' => array(
					'name'    => 'Orphans',
					'version' => 'PLUGIN_VERSION',
				),
				'url'    => array(
					'GitHub'    => 'https://github.com/iworks/sierotki',
					'WordPress' => 'https://wordpress.org/plugins/sierotki/',
				),
			),
			'Orphans'   => $this->get_settings_plugin(),
			'WordPress' => $add_wordpress_data ? $this->get_wordpress_settings() : array(),
		);
		/**
		 * filename
		 */
		$filename = $this->build_filename();
		/**
		 * export file
		 */
		header( 'Content-Description: File Transfer' );
		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Transfer-Encoding: binary' );
		header( 'Expires: 0' );
		header( 'Cache-Control: must-revalidate, post-check=0, pre-check=0' );
		header( 'Pragma: public' );
		echo json_encode( $data, JSON_PRETTY_PRINT );
		exit;
	}

	/**
	 * Builds a safe download filename for the export file.
	 *
	 * Shape: sierotki-{blogname}-{date}-{site-hash}.json
	 *
	 * - `sierotki` fixed prefix,
	 * - lowercased site title (decorative, human-recognizable),
	 * - ISO date (download timestamp),
	 * - short HMAC of the site URL — disambiguates sites without
	 *   leaking the URL itself.
	 *
	 * `sanitize_file_name()` runs last and is the security boundary:
	 * it strips path separators, quotes, and control characters, so
	 * the result is safe to embed in the `Content-Disposition` header.
	 *
	 * @since 3.5.2
	 *
	 * @return string Sanitized filename.
	 */
	public function build_filename() {
		return sanitize_file_name(
			sprintf(
				'sierotki-%s-%s-%s.json',
				// Core's sanitize_file_name() does not remove control
				// characters; strip them here so nothing beyond the
				// conservative header-safe set can survive.
				preg_replace( '/[\x00-\x1f\x7f]/', '', mb_strtolower( get_option( 'blogname' ) ) ),
				gmdate( 'c' ),
				substr( wp_hash( home_url() ), 0, 8 )
			)
		);
	}

	/**
	 * Apply a filter with its new namespaced name and a deprecated fallback.
	 *
	 * @since 3.4.5
	 *
	 * @param string $old   Legacy filter name (deprecated since 3.7.0).
	 * @param string $new   New filter name (iworks/orphans/... schema).
	 * @param mixed  $value Filtered value.
	 * @param mixed  ...$args Additional filter arguments.
	 * @return mixed Filtered value.
	 */
	private function apply_legacy_filter( $old, $new, $value, ...$args ) {
		$value = apply_filters( $new, $value, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- $new is always an iworks/orphans/* name passed by call sites.
		if ( has_filter( $old ) ) {
			$value = apply_filters_deprecated(
				$old,
				array_merge( array( $value ), $args ),
				'3.7.0',
				$new
			);
		}
		return $value;
	}

	/**
	 * Retrieves the plugin settings for export.
	 *
	 * Collects all plugin options and their values in a structured format.
	 *
	 * @since 3.3.0
	 *
	 * @return array Array of plugin settings with their names, option names, and values.
	 */
	private function get_settings_plugin() {
		$this->options = get_orphan_options();
		$options       = $this->options->get_group();
		$data          = array();
		if (
			is_array( $options )
			&& isset( $options['options'] )
		) {
			foreach ( $options['options'] as $one ) {
				if ( ! isset( $one['name'] ) ) {
					continue;
				}
				$option_name = $this->options->get_option_name( $one['name'] );
				$data[]      = array(
					'name'         => $one['name'],
					'option_name'  => $this->options->get_option_name( $one['name'] ),
					'option_value' => $this->options->get_option( $one['name'] ),
				);
			}
		}
		return $data;
	}

	/**
	 * Retrieves WordPress environment settings for export.
	 *
	 * Collects WordPress site settings, active plugins, and theme information.
	 * The data collection can be filtered using 'iworks_orphans_export_plugins'
	 * and 'iworks_orphans_export_theme' filters.
	 *
	 * @since 3.3.0
	 *
	 * @return array Array containing WordPress settings, plugins, and theme information.
	 */
	private function get_wordpress_settings() {
		$fields = array(
			'siteurl',
			'blogname',
			'blog_charset',
			'WPLANG',
		);
		$data   = array();
		foreach ( $fields as $option_name ) {
			$data[ $option_name ] = get_option( $option_name );
		}
		/**
		 * plugins
		 */
		$data['Plugins'] = array();
		if ( $this->apply_legacy_filter( 'iworks_orphans_export_plugins', 'iworks/orphans/export/plugins', true ) ) {
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = get_option( 'active_plugins' );
			$fields  = array(
				'Name',
				'PluginURI',
				'Version',
			);
			if ( is_array( $plugins ) ) {
				foreach ( $plugins as $one ) {
					$plugin = get_plugin_data( WP_PLUGIN_DIR . '/' . $one );
					foreach ( $fields as $field_name ) {
						$data['Plugins'][ $plugin['Name'] ][ $field_name ] = $plugin[ $field_name ];
					}
				}
			}
		}
		/**
		 * theme
		 */
		$data['Theme'] = array();
		if ( $this->apply_legacy_filter( 'iworks_orphans_export_theme', 'iworks/orphans/export/theme', true ) ) {
			$theme  = wp_get_theme();
			$fields = array(
				'Name',
				'ThemeURI',
				'Description',
				'Version',
			);
			foreach ( $fields as $one ) {
				$data['Theme'][ $one ] = $theme->get( $one );
			}
		}
		return $data;
	}
}

