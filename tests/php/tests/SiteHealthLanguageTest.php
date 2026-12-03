<?php
/**
 * Site Health language test — test group.
 *
 * The `site_health_language_test()` must report:
 * - "recommended" when the plugin is active but the locale gate makes it
 *   do nothing (locale not pl/cs and "Ignore Language" off),
 * - "recommended" when the configured Language File does not exist,
 * - "good" when the language is handled or intentionally ignored.
 *
 * The `register_site_health_info()` "Orphans" section must expose the
 * current configuration: locale, gate state, language file, resolved
 * term file, loaded term count, replacement targets and skip classes.
 *
 * @package sierotki
 */

require_once __DIR__ . '/../OrphanTestCase.php';

if ( ! class_exists( 'iworks_sierotki_site_health' ) ) {
	require_once dirname( __DIR__, 3 ) . '/includes/iworks/orphans/class-iworks-orphans-site-health.php';
}

#[\PHPUnit\Framework\Attributes\Group('site-health')]
final class SiteHealthLanguageTest extends OrphanTestCase {


	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['test_locale'] = 'pl_PL';
	}

	protected function tearDown(): void {
		$GLOBALS['test_locale'] = 'pl_PL';
		parent::tearDown();
	}

	/**
	 * Runs the health test against a fresh engine using the given options.
	 */
	private function run_test( array $options = array() ): array {
		$GLOBALS['test_orphan_options'] = $options;
		$orphan = new iworks_orphan();
		$health = new iworks_sierotki_site_health( $orphan );
		return $health->site_health_language_test();
	}

	/**
	 * Runs the "Info" section against a fresh engine using given options.
	 */
	private function run_info( array $options = array() ): array {
		$GLOBALS['test_orphan_options'] = $options;
		$orphan = new iworks_orphan();
		$health = new iworks_sierotki_site_health( $orphan );
		return $health->register_site_health_info( array() )['orphans']['fields'];
	}

	public function test_good_for_polish_locale(): void {
		$result = $this->run_test( array( 'language' => 'function_get_locale' ) );
		$this->assertSame( 'good', $result['status'] );
	}

	public function test_good_for_czech_locale(): void {
		$GLOBALS['test_locale'] = 'cs_CZ';
		$result                 = $this->run_test( array( 'language' => 'function_get_locale' ) );
		$this->assertSame( 'good', $result['status'] );
	}

	public function test_recommended_for_unhandled_locale_without_ignore(): void {
		foreach ( array( 'en_US', 'de_DE', 'fr_FR' ) as $locale ) {
			$GLOBALS['test_locale'] = $locale;
			$result                 = $this->run_test(
				array(
					'language'        => 'function_get_locale',
					'ignore_language' => 0,
				)
			);
			$this->assertSame( 'recommended', $result['status'], "locale $locale should warn" );
			$this->assertStringContainsString( '<code>' . $locale . '</code>', $result['description'] );
		}
		$GLOBALS['test_locale'] = 'pl_PL';
	}

	public function test_good_when_ignore_language_enabled(): void {
		$GLOBALS['test_locale'] = 'en_US';
		// ...even though terms-en.txt exists, the gate path is what matters.
		$result = $this->run_test(
			array(
				'language'        => 'function_get_locale',
				'ignore_language' => 1,
			)
		);
		$this->assertSame( 'good', $result['status'] );
		$GLOBALS['test_locale'] = 'pl_PL';
	}

	public function test_apply_to_all_languages_filter_silences_warning(): void {
		$GLOBALS['test_locale'] = 'en_US';
		add_filter( 'iworks/orphans/apply-to-all-languages', '__return_true' );
		add_test_filter( 'iworks/orphans/apply-to-all-languages', '__return_true' );
		$result = $this->run_test(
			array(
				'language'        => 'function_get_locale',
				'ignore_language' => 0,
			)
		);
		$this->assertSame( 'good', $result['status'] );
		$GLOBALS['test_locale'] = 'pl_PL';
	}

	public function test_recommended_when_language_file_unknown(): void {
		// Language handled by the gate but no term file for the locale.
		$result = $this->run_test( array( 'language' => 'xx_XX' ) );
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>xx_XX</code>', $result['description'] );
	}

	public function test_good_when_language_file_explicitly_disabled(): void {
		// "Do not load any files" (value 0) is intentional — no warning.
		$result = $this->run_test( array( 'language' => 0 ) );
		$this->assertSame( 'good', $result['status'] );
		$result = $this->run_test( array( 'language' => '0' ) );
		$this->assertSame( 'good', $result['status'] );
	}

	public function test_result_structure_is_valid(): void {
		$result = $this->run_test( array( 'language' => 'function_get_locale' ) );
		foreach ( array( 'label', 'test', 'status', 'badge', 'description', 'actions' ) as $key ) {
			$this->assertArrayHasKey( $key, $result );
		}
		$this->assertSame( 'orphans-language', $result['test'] );
		$this->assertContains( $result['status'], array( 'good', 'recommended', 'critical' ) );
		$this->assertArrayHasKey( 'color', $result['badge'] );
	}

	public function test_register_adds_direct_test(): void {
		$GLOBALS['test_orphan_options'] = array();
		$orphan = new iworks_orphan();
		$health = new iworks_sierotki_site_health( $orphan );
		$tests  = $health->register_site_health_test( array( 'direct' => array() ) );
		$this->assertArrayHasKey( 'orphans-language', $tests['direct'] );
		$this->assertSame( array( $health, 'site_health_language_test' ), $tests['direct']['orphans-language']['test'] );
		// Existing tests must not be dropped.
		$tests = $health->register_site_health_test( array( 'direct' => array( 'other' => array() ) ) );
		$this->assertArrayHasKey( 'other', $tests['direct'] );
	}

	public function test_output_contains_no_raw_locale_garbage(): void {
		$GLOBALS['test_orphan_options'] = array( 'language' => '<script>alert(1)</script>' );
		$orphan = new iworks_orphan();
		$health = new iworks_sierotki_site_health( $orphan );
		$result = $health->site_health_language_test();
		$this->assertStringNotContainsStringIgnoringCase( '<script', $result['description'] );
		$this->assertStringContainsString( 'alert(1)', $result['description'] ); // escaped, visible as text.
		$GLOBALS['test_orphan_options'] = array();
	}

	/**
	 * Site Health "Info" section (debug_information).
	 */
	public function test_info_section_registered(): void {
		$GLOBALS['test_orphan_options'] = array();
		$orphan = new iworks_orphan();
		$health = new iworks_sierotki_site_health( $orphan );
		$info   = $health->register_site_health_info( array( 'wp-core' => array( 'label' => 'X' ) ) );
		$this->assertArrayHasKey( 'orphans', $info );
		$this->assertSame( 'Orphans', $info['orphans']['label'] );
		$this->assertNotEmpty( $info['orphans']['fields'] );
		// Existing sections preserved.
		$this->assertArrayHasKey( 'wp-core', $info );
	}

	public function test_info_fields_content(): void {
		$fields = $this->run_info(
			array(
				'language'        => 'function_get_locale',
				'ignore_language' => 0,
				'the_content'     => 1,
				'the_title'       => 0,
			)
		);
		$this->assertSame( 'pl_PL', $fields['orphans_locale']['value'] );
		$this->assertSame( 'No', $fields['orphans_ignore_language']['value'] );
		$this->assertSame( 'Handled', $fields['orphans_language_handled']['value'] );
		$this->assertSame( 'terms-pl.txt', $fields['orphans_terms_file']['value'] );
		$this->assertGreaterThan( 0, $fields['orphans_terms_count']['value'] );
		$this->assertSame( 'the_content', $fields['orphans_replacement_targets']['value'] );
		// Default skip class is always present.
		$this->assertStringContainsString( 'skip-orphans-check', $fields['orphans_skip_classes']['value'] );
	}

	public function test_info_fields_not_handled_status(): void {
		$GLOBALS['test_locale'] = 'en_US';
		$fields                 = $this->run_info( array( 'ignore_language' => 0 ) );
		$this->assertSame(
			'Not handled — plugin does nothing for this language',
			$fields['orphans_language_handled']['value']
		);
		$GLOBALS['test_locale'] = 'pl_PL';
	}

	public function test_info_fields_ignore_language_and_no_file(): void {
		$GLOBALS['test_locale'] = 'en_US';
		$fields                 = $this->run_info(
			array(
				'language'        => 'xx_XX',
				'ignore_language' => 1,
			)
		);
		$this->assertSame( 'Yes', $fields['orphans_ignore_language']['value'] );
		$this->assertSame( 'xx_XX', $fields['orphans_language_file']['value'] );
		$this->assertSame( 'None', $fields['orphans_terms_file']['value'] );
		$GLOBALS['test_locale'] = 'pl_PL';
	}

	public function test_info_fields_language_disabled_option(): void {
		$fields = $this->run_info( array( 'language' => 0 ) );
		$this->assertSame(
			'Do not load any files',
			$fields['orphans_language_file']['value']
		);
	}
}
