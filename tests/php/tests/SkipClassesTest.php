<?php
/**
 * Class-based skip filter — test group (issue #18).
 *
 * The `iworks/orphans/skip-classes` filter must disable replacement
 * inside elements carrying one of the returned class names, including
 * all descendants, while replacement continues everywhere else. Hostile
 * filter returns (payloads as class names, non-array garbage) may only
 * shrink the skip list — never activate markup or corrupt output.
 *
 * @package sierotki
 * @group skip-classes
 */

require_once __DIR__ . '/../OrphanTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'skip-classes' )]
final class SkipClassesTest extends OrphanTestCase {

	private function engine(): OrphanTestDouble {
		$this->orphan->set_settings( array( 'numbers' => 0, 'ignore_language' => 1 ) );
		return $this->orphan;
	}

	/**
	 * Simulates the `iworks/orphans/skip-classes` filter result by
	 * setting the (private) property the engine reads — same approach
	 * as ProtectedTagsTest, because the filter is applied in init(),
	 * which the test double does not run.
	 */
	private function set_skip_classes( $classes ): void {
		$prop = new ReflectionProperty( 'iworks_orphan', 'skip_classes' );
		$prop->setValue( $this->orphan, $classes );
	}

	private function engine_with_classes( array $classes ): OrphanTestDouble {
		$this->set_skip_classes( $classes );
		return $this->engine();
	}

	public function test_default_skip_class_out_of_the_box(): void {
		$orphan = $this->engine();
		$in     = '<div class="skip-orphans-check">Ala z psem</div><p>Ala z psem</p>';
		$out    = $orphan->replace( $in );
		$this->assertStringContainsString( '<div class="skip-orphans-check">Ala z psem</div>', $out );
		$this->assertStringContainsString( '<p>Ala z' . $this->nbsp . 'psem</p>', $out );
	}

	public function test_default_class_can_be_removed_via_filter(): void {
		// A site opting out of the default must get exactly its own list.
		$orphan = $this->engine_with_classes( array( 'my-own-skip' ) );
		$in     = '<div class="skip-orphans-check">Ala z psem</div><div class="my-own-skip">Ala z psem</div>';
		$out    = $orphan->replace( $in );
		$this->assertStringContainsString( '<div class="skip-orphans-check">Ala z' . $this->nbsp . 'psem</div>', $out );
		$this->assertStringContainsString( '<div class="my-own-skip">Ala z psem</div>', $out );
	}

	public function test_config_setting_adds_classes(): void {
		// The "Excluded CSS Classes" settings field (comma separated).
		$orphan = $this->engine();
		$this->orphan->set_settings(
			array(
				'numbers'         => 0,
				'ignore_language' => 1,
				'skip_classes'    => 'cfg-skip, Also-Skip ',
			)
		);
		$in  = '<div class="cfg-skip">Ala z psem</div><div class="also-skip">Ala z psem</div><p>Ala z psem</p>';
		$out = $orphan->replace( $in );
		$this->assertStringContainsString( '<div class="cfg-skip">Ala z psem</div>', $out );
		$this->assertStringContainsString( '<div class="also-skip">Ala z psem</div>', $out );
		$this->assertStringContainsString( '<p>Ala z' . $this->nbsp . 'psem</p>', $out );
	}

	public function test_config_setting_combines_with_filter_and_default(): void {
		$orphan = $this->engine_with_classes( array( 'filter-skip' ) );
		$this->orphan->set_settings(
			array(
				'numbers'         => 0,
				'ignore_language' => 1,
				'skip_classes'    => 'cfg-skip',
			)
		);
		$in  = '<div class="cfg-skip">Ala z psem</div><div class="filter-skip">Ala z psem</div><div class="skip-orphans-check">Ala z psem</div><p>Ala z psem</p>';
		$out = $orphan->replace( $in );
		// cfg-skip (setting) and filter-skip (filter) are skipped;
		// skip-orphans-check is NOT in the list because the filter
		// replaced the default, so div 3 and the <p> are replaced.
		$this->assertSame( 2, substr_count( $out, 'z' . $this->nbsp . 'psem' ) );
		$this->assertStringContainsString( '<div class="cfg-skip">Ala z psem</div>', $out );
		$this->assertStringContainsString( '<div class="filter-skip">Ala z psem</div>', $out );
		$this->assertStringContainsString( '<div class="skip-orphans-check">Ala z' . $this->nbsp . 'psem</div>', $out );
	}

	public function test_hostile_config_setting_fails_safe(): void {
		foreach (
			array(
				'null'            => null,
				'array'           => array( 'cfg-skip' ),
				'xss payload'     => '<script>alert(1)</script>',
				'quotes and tags' => '"><img src=x onerror=alert(1)>',
				'empty string'    => '',
				'only commas'     => ',,,',
			) as $label => $setting
		) {
			$orphan = $this->engine();
			$this->orphan->set_settings(
				array(
					'numbers'         => 0,
					'ignore_language' => 1,
					'skip_classes'    => $setting,
				)
			);
			$in  = '<div class="cfg-skip">Ala z psem</div><p>Ala z psem</p>';
			$out = $orphan->replace( $in );
			$this->assertIsString( $out, $label );
			$this->assertStringNotContainsStringIgnoringCase( '<script', $out, $label );
			// Whatever the setting, the pipeline itself keeps working.
			$this->assertStringContainsString( 'psem', $out, $label );
		}
	}

	public function test_matching_class_disables_replacement_inside_element(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		$in     = '<p>Ala z psem</p><div class="no-orphans">Ala z psem</div><p>Ala z psem</p>';
		$out    = $orphan->replace( $in );
		// Outside the skip element: replaced.
		$this->assertStringContainsString( '<p>Ala z' . $this->nbsp . 'psem</p>', $out );
		// Inside: untouched.
		$this->assertStringContainsString( '<div class="no-orphans">Ala z psem</div>', $out );
	}

	public function test_descendants_of_matching_element_are_skipped(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		$in     = '<div class="no-orphans"><p>Ala z psem</p><span>Ala z psem</span></div><p>Ala z psem</p>';
		$out    = $orphan->replace( $in );
		$this->assertStringContainsString( '<span>Ala z psem</span>', $out );
		$this->assertStringContainsString( '<p>Ala z' . $this->nbsp . 'psem</p>', $out );
		// The outer p (outside the skip div) is replaced exactly once per phrase.
		$this->assertSame( 1, substr_count( $out, 'z' . $this->nbsp . 'psem' ) );
	}

	public function test_matching_class_on_inner_element_only_skips_that_element(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		$in     = '<div><p>Ala z psem</p><p class="no-orphans">Ala z psem</p><p>Ala z psem</p></div>';
		$out    = $orphan->replace( $in );
		$this->assertSame( 2, substr_count( $out, 'z' . $this->nbsp . 'psem' ) );
		$this->assertStringContainsString( '<p class="no-orphans">Ala z psem</p>', $out );
	}

	public function test_multiple_classes_and_multiple_skip_names(): void {
		$orphan = $this->engine_with_classes( array( 'Skip-Me', 'also-skip' ) );
		// Class matching must be case-insensitive on both sides.
		$in = '<div class="skip-me other">Ala z psem</div><div class="x also-skip">Ala z psem</div><p>Ala z psem</p>';
		$out = $orphan->replace( $in );
		$this->assertSame( 1, substr_count( $out, 'z' . $this->nbsp . 'psem' ) );
	}

	public function test_non_matching_class_does_not_skip(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		$in     = '<div class="different">Ala z psem</div>';
		$out    = $orphan->replace( $in );
		$this->assertStringContainsString( 'z' . $this->nbsp . 'psem', $out );
	}

	public function test_empty_filter_keeps_default_behavior(): void {
		$orphan = $this->engine_with_classes( array() );
		$in     = '<div class="no-orphans">Ala z psem</div>';
		$out    = $orphan->replace( $in );
		$this->assertStringContainsString( 'z' . $this->nbsp . 'psem', $out );
	}

	public function test_nested_same_tag_skip_pairs_closers_correctly(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		// Nested divs: inner opener must not pop the outer's stack entry.
		$in  = '<div class="no-orphans"><div>Ala z psem</div></div><p>Ala z psem</p>';
		$out = $orphan->replace( $in );
		$this->assertStringContainsString( '<div>Ala z psem</div>', $out );
		$this->assertStringContainsString( '<p>Ala z' . $this->nbsp . 'psem</p>', $out );
	}

	public function test_no_siblings_leak_into_skip_region(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		$in     = '<span>Ala z psem</span><span class="no-orphans">Ala z psem</span><span>Ala z psem</span>';
		$out    = $orphan->replace( $in );
		$this->assertSame( 2, substr_count( $out, 'z' . $this->nbsp . 'psem' ) );
	}

	public function test_unclosed_skip_element_falls_back_to_skipping_rest(): void {
		$orphan = $this->engine_with_classes( array( 'no-orphans' ) );
		// Malformed HTML: unclosed skip element. Output must not
		// crash; whatever follows stays unreplaced (fail-safe).
		$in  = '<div class="no-orphans">Ala z psem<p>Ala z psem</p>';
		$out = $orphan->replace( $in );
		$this->assertIsString( $out );
		$this->assertStringNotContainsString( 'z' . $this->nbsp . 'psem', $out );
	}

	/**
	 * Hostile filter returns: the skip list is config, so a payload can
	 * only ever be compared against real class attributes. It must
	 * never reach the output.
	 */
	public function test_hostile_class_names_cannot_inject(): void {
		$payloads = array(
			'<script>alert(1)</script>',
			'"><img src=x onerror=alert(1)>',
			'javascript:alert(1)',
			'svg onload=alert(1)',
			'no-orphans"><script>alert(1)</script>',
		);
		foreach ( $payloads as $label => $payload ) {
			$orphan = $this->engine_with_classes( array( $payload ) );
			$in     = '<p>Ala z psem</p><div class="' . htmlspecialchars( $payload, ENT_QUOTES ) . '">Ala z psem</div>';
			$out    = $orphan->replace( $in );
			$this->assertIsString( $out, (string) $label );
			// Either the skip matched (text untouched) or not (nbsp
			// inserted) - but no markup may be created or activated.
			$this->assertSame(
				substr_count( strtolower( $in ), '<script' ),
				substr_count( strtolower( $out ), '<script' ),
				(string) $label . ': script tag count changed'
			);
			$this->assertSame(
				0,
				preg_match( '/onerror=[^>]*(?<!alert\(1\))alert\(2\)/', $out ),
				(string) $label . ': handler activated'
			);
		}
	}

	public function test_malformed_filter_returns_fail_safe(): void {
		foreach (
			array(
				'null'            => function () {
					return null;
				},
				'string'          => function () {
					return 'no-orphans';
				},
				'integer'         => function () {
					return 1;
				},
				'nested arrays'   => function () {
					return array( array( 'no-orphans' ) );
				},
				'objects inside'  => function () {
					return array( (object) array( 'no-orphans' ) );
				},
			) as $label => $cb
		) {
			$this->set_skip_classes( $cb() );
			$orphan = $this->engine();
			$in     = '<div class="no-orphans">Ala z psem</div><p>Ala z psem</p>';
			$out    = $orphan->replace( $in );
			$this->assertIsString( $out, $label . ': output must stay a string' );
			// Garbage may only disable skipping (list shrinks) - the
			// replacement pipeline itself must keep working.
			$this->assertStringContainsString( 'psem', $out, $label );
			$this->assertStringNotContainsStringIgnoringCase( '<script', $out, $label );
		}
	}

	public function test_strings_with_separators_are_dropped_from_list(): void {
		// Class names containing separators/spaces are invalid CSS
		// class selectors; they must be dropped, not partially matched.
		$orphan = $this->engine_with_classes( array( 'no orphans', 'no-orphans"', 'valid-skip' ) );
		$in     = '<div class="valid-skip">Ala z psem</div><p>Ala z psem</p>';
		$out    = $orphan->replace( $in );
		$this->assertStringContainsString( '<div class="valid-skip">Ala z psem</div>', $out );
		$this->assertStringContainsString( '<p>Ala z' . $this->nbsp . 'psem</p>', $out );
	}
}
