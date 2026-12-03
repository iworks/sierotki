<?php
/**
 * Site Health integration for the Orphans plugin.
 *
 * Registers a direct Site Health test warning when the plugin is active
 * but its language configuration makes the replacement engine inactive,
 * and an "Orphans" section on the Site Health "Info" tab exposing the
 * current configuration.
 *
 * @package    WordPress
 * @subpackage Sierotki
 * @author     Marcin Pietrzak <marcin@iworks.pl>
 * @copyright  2026-PLUGIN_TILL_YEAR Marcin Pietrzak
 * @license    GPL-2.0+ <https://www.gnu.org/licenses/gpl-2.0.html>
 * @since      3.6.0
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

// Prevent class duplication
if ( class_exists( 'iworks_sierotki_site_health' ) ) {
	return;
}

/**
 * Site Health integration: status test and "Info" section.
 *
 * @since 3.6.0
 */
class iworks_sierotki_site_health {

	/**
	 * The plugin engine instance.
	 *
	 * @var iworks_orphan
	 */
	private $orphan;

	/**
	 * Constructor: wires the plugin instance and registers hooks.
	 *
	 * @param iworks_orphan $orphan Plugin engine instance.
	 */
	public function __construct( $orphan ) {
		$this->orphan = $orphan;
		add_filter( 'site_status_tests', array( $this, 'register_site_health_test' ) );
		add_filter( 'debug_information', array( $this, 'register_site_health_info' ) );
	}

	/**
	 * Register the Site Health language-configuration test.
	 *
	 * @since 3.6.0
	 *
	 * @param array $tests Site Health tests.
	 * @return array Tests with the "orphans-language" direct test added.
	 */
	public function register_site_health_test( $tests ) {
		$tests['direct']['orphans-language'] = array(
			'label' => __( 'Orphans language configuration', 'sierotki' ),
			'test'  => array( $this, 'site_health_language_test' ),
		);
		return $tests;
	}

	/**
	 * Register the Site Health "Info" debug section.
	 *
	 * @since 3.6.0
	 *
	 * @param array $info Debug information sections.
	 * @return array Info with the "Orphans" section added.
	 */
	public function register_site_health_info( $info ) {
		$info['orphans'] = array(
			'label'       => __( 'Orphans', 'sierotki' ),
			'description' => __( 'Shows the configuration of the Orphans plugin.', 'sierotki' ),
			'test_count'  => 0,
			'fields'      => $this->get_fields(),
		);
		return $info;
	}

	/**
	 * Build the Site Health "Info" fields for the current configuration.
	 *
	 * Values are safe for display: options are scalars or arrays; HTML is
	 * escaped by Site Health itself, but we still normalize to strings and
	 * never expose anything sensitive.
	 *
	 * @since 3.6.0
	 *
	 * @return array Field definitions (name => label/value pairs).
	 */
	private function get_fields() {
		if ( empty( $this->orphan->get_settings() ) ) {
			$this->orphan->load_settings();
		}
		$fields = array();

		/**
		 * Locale and language gate state.
		 */
		$locale = apply_filters( 'wpml_current_language', get_locale() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter, applied to integrate with its language detection.
		if ( function_exists( 'pll_current_language' ) ) {
			$locale = pll_current_language( 'slug' );
		}
		$locale         = (string) $locale;
		$gate_active    = (bool) preg_match( '/^(pl|cs)/', $locale );
		$ignore         = $this->orphan->apply_legacy_filter(
			'iworks_orphan_apply_to_all_languages',
			'iworks/orphans/apply-to-all-languages',
			$this->orphan->is_on( 'ignore_language' )
		);
		$handled_status = ( $gate_active || $ignore )
			? __( 'Handled', 'sierotki' )
			: __( 'Not handled — plugin does nothing for this language', 'sierotki' );

		$fields['orphans_locale'] = array(
			'label' => __( 'Site locale', 'sierotki' ),
			'value' => $locale,
		);
		$fields['orphans_ignore_language'] = array(
			'label' => __( 'Ignore Language', 'sierotki' ),
			'value' => $ignore ? __( 'Yes', 'sierotki' ) : __( 'No', 'sierotki' ),
		);
		$fields['orphans_language_handled'] = array(
			'label' => __( 'Language handling', 'sierotki' ),
			'value' => $handled_status,
		);

		/**
		 * Language file selection and resolved term files.
		 */
		$language = $this->orphan->get_options()->get_option( 'language' );
		if ( 'function_get_locale' === $language ) {
			$language = get_locale();
		}
		$language = (string) $language;
		$files    = array(
			sprintf( 'terms-%s.txt', $language ),
			sprintf( 'terms-%s.txt', preg_replace( '/_[A-Z]+$/', '', $language ) ),
		);
		$resolved = __( 'None', 'sierotki' );
		foreach ( $files as $file ) {
			if ( is_file( IWORKS_ORPHANS_PLUGIN_DIR . '/etc/' . $file ) ) {
				$resolved = $file;
				break;
			}
		}
		$fields['orphans_language_file'] = array(
			'label' => __( 'Language File', 'sierotki' ),
			'value' => ( '0' === $language )
				? __( 'Do not load any files', 'sierotki' )
				: $language,
		);
		$fields['orphans_terms_file'] = array(
			'label' => __( 'Resolved term file', 'sierotki' ),
			'value' => $resolved,
		);

		/**
		 * Terms count actually loaded.
		 */
		$terms = $this->orphan->get_terms();
		$fields['orphans_terms_count'] = array(
			'label' => __( 'Loaded orphan terms', 'sierotki' ),
			'value' => is_array( $terms ) ? count( $terms ) : 0,
		);

		/**
		 * Replacement targets.
		 */
		$targets = array();
		foreach ( array( 'the_title', 'the_excerpt', 'the_content', 'comment_text', 'widget_title', 'widget_text' ) as $key ) {
			if ( $this->orphan->is_on( $key ) ) {
				$targets[] = $key;
			}
		}
		$fields['orphans_replacement_targets'] = array(
			'label' => __( 'Replacement targets', 'sierotki' ),
			'value' => implode( ', ', $targets ),
		);

		/**
		 * Excluded CSS classes (issue #18).
		 */
		$skip_classes = $this->orphan->get_skip_classes();
		$fields['orphans_skip_classes'] = array(
			'label' => __( 'Excluded CSS classes', 'sierotki' ),
			'value' => implode( ', ', $skip_classes ),
		);

		return $fields;
	}

	/**
	 * Site Health test: is the plugin actually handling the site language?
	 *
	 * The engine replaces orphans only when either the "Ignore Language"
	 * option (or the `iworks/orphans/apply-to-all-languages` filter) is on,
	 * or the current locale starts with `pl` or `cs`. A site running any
	 * other language with the option off gets a warning, because the plugin
	 * is active but silently does nothing. A language is considered handled
	 * when term files exist for its locale (pl, cs, en).
	 *
	 * @since 3.6.0
	 *
	 * @return array{label:string,test:string,status:string,badge:array,description:array,actions:string}
	 */
	public function site_health_language_test() {
		/**
		 * Replicate the engine's language gate without touching content.
		 * The health check runs in admin, where `init()` bails before
		 * populating settings — load them here.
		 */
		if ( empty( $this->orphan->get_settings() ) ) {
			$this->orphan->load_settings();
		}
		$ignore_language = $this->orphan->apply_legacy_filter(
			'iworks_orphan_apply_to_all_languages',
			'iworks/orphans/apply-to-all-languages',
			$this->orphan->is_on( 'ignore_language' )
		);
		$locale = apply_filters( 'wpml_current_language', get_locale() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter, applied to integrate with its language detection.
		if ( function_exists( 'pll_current_language' ) ) {
			$locale = pll_current_language( 'slug' );
		}
		$locale      = (string) $locale;
		$locale_hand = (bool) preg_match( '/^(pl|cs)/', $locale );

		if ( ! $ignore_language && ! $locale_hand ) {
			return array(
				'label'       => __( 'The Orphans plugin is not handling this site language', 'sierotki' ),
				'test'        => 'orphans-language',
				'status'      => 'recommended',
				'badge'       => array(
					'label' => __( 'Orphans', 'sierotki' ),
					'color' => 'blue',
				),
				'description' => sprintf(
					'<p>%s</p>',
					sprintf(
						/* translators: %1$s: current site locale code. */
						esc_html__( 'Your site locale is %1$s, but the plugin only applies Polish and Czech rules unless the "Ignore Language" option is enabled. Right now the plugin is active but does not change anything on your site.', 'sierotki' ),
						'<code>' . esc_html( $locale ) . '</code>'
					)
				),
				'actions'     => sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'themes.php?page=iworks_orphan_index' ) ),
					esc_html__( 'Open the Orphans settings', 'sierotki' )
				),
			);
		}
		/**
		 * Language is handled by the gate (or ignored) — check that terms
		 * actually resolve for the configured language file.
		 */
		$language = $this->orphan->get_options()->get_option( 'language' );
		if ( 'function_get_locale' === $language ) {
			$language = get_locale();
		}
		$language = (string) $language;
		$files    = array(
			sprintf( 'terms-%s.txt', $language ),
			sprintf( 'terms-%s.txt', preg_replace( '/_[A-Z]+$/', '', $language ) ),
		);
		$known = false;
		foreach ( $files as $file ) {
			if ( is_file( IWORKS_ORPHANS_PLUGIN_DIR . '/etc/' . $file ) ) {
				$known = true;
				break;
			}
		}
		if ( ! $known && '0' !== (string) $language ) {
			return array(
				'label'       => __( 'The Orphans plugin has no rules for the selected language file', 'sierotki' ),
				'test'        => 'orphans-language',
				'status'      => 'recommended',
				'badge'       => array(
					'label' => __( 'Orphans', 'sierotki' ),
					'color' => 'blue',
				),
				'description' => sprintf(
					'<p>%s</p>',
					sprintf(
						/* translators: %1$s: selected language file code. */
						esc_html__( 'The "Language File" option is set to %1$s, but the plugin does not ship term files for it. The plugin will rely only on your own defined orphans.', 'sierotki' ),
						'<code>' . esc_html( $language ) . '</code>'
					)
				),
				'actions'     => sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'themes.php?page=iworks_orphan_index' ) ),
					esc_html__( 'Open the Orphans settings', 'sierotki' )
				),
			);
		}
		return array(
			'label'       => __( 'The Orphans plugin is handling this site language', 'sierotki' ),
			'test'        => 'orphans-language',
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Orphans', 'sierotki' ),
				'color' => 'blue',
			),
			'description' => sprintf(
				'<p>%s</p>',
				esc_html__( 'The plugin is active and its replacement rules apply to the current site language configuration.', 'sierotki' )
			),
			'actions'     => '',
		);
	}
}
