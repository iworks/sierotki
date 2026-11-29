<?php
/**
 * Export filename — test group with hostile site-name payloads.
 *
 * The export download name is embedded in the `Content-Disposition`
 * HTTP header, so every component (site title from the database, date,
 * site-URL hash) crosses a trust boundary: an admin-set site title is
 * stored data that an attacker with a compromised account could fill
 * with header-injection or traversal payloads. `build_filename()` must
 * reduce any such input to an inert, single-line, path-free filename.
 *
 * @package sierotki
 * @group security-filename
 */

require_once __DIR__ . '/../bootstrap.php';
require_once dirname( __DIR__, 3 ) . '/includes/iworks/orphans/class-iworks-orphans-export.php';

#[\PHPUnit\Framework\Attributes\Group( 'security-filename' )]
final class ExportFilenameSecurityTest extends OrphanTestCase {

	/**
	 * Hostile site titles covering header injection, path traversal,
	 * CRLF, null bytes, and markup smuggling.
	 */
	public function hostile_blognames(): array {
		return array(
			'crlf header injection'  => "My Blog\r\nSet-Cookie: pwned=1",
			'cr only'                => "My\rBlog",
			'lf only'                => "My\nBlog",
			'null byte'              => "My\x00Blog",
			'path traversal unix'    => '../../../../etc/passwd',
			'path traversal windows' => '..\\..\\..\\windows\\win.ini',
			'absolute path'          => '/etc/passwd',
			'quoted header escape'   => 'My "Blog".json"',
			'single quotes'          => "My 'Blog'",
			'html script tag'        => '<script>alert(1)</script>',
			'event handler'          => '<img src=x onerror=alert(1)>',
			'semicolon separator'    => 'My; Blog; evil=1',
			'percent encoding'       => 'My%20Blog%0d%0aX',
			'plus and space'         => 'My+Blog with spaces',
			'control chars'          => "My\x01\x02\x7fBlog",
			'unicode rtl override'   => "My‮Blog",
			'long title'             => str_repeat( 'A', 500 ),
			'empty title'            => '',
			'polish diacritics'      => 'Świetny Blog Żółwia',
		);
	}

	private function filename_for( string $blogname ): string {
		global $test_orphan_options;
		$test_orphan_options['blogname'] = $blogname;
		$export                          = new iWorks_Orphans_Export();
		return $export->build_filename();
	}

	public function test_filename_shape_and_prefix(): void {
		global $test_orphan_options;
		$test_orphan_options['blogname'] = 'My Test Blog';
		$export                          = new iWorks_Orphans_Export();
		$filename                        = $export->build_filename();
		$this->assertMatchesRegularExpression(
			'/^sierotki-my-test-blog-\d{4}-\d{2}-\d{2}T[0-9:+-]+-[0-9a-f]{8}\.json$/',
			$filename,
			'Filename must match sierotki-{blogname}-{date}-{hash}.json with lowercased blogname'
		);
		$this->assertStringStartsWith( 'sierotki-', $filename );
		$this->assertStringEndsWith( '.json', $filename );
	}

	public function test_blogname_is_lowercased(): void {
		$filename = $this->filename_for( 'My SUPER Blog' );
		$this->assertStringContainsString( 'my-super-blog', $filename );
		$this->assertStringNotContainsStringIgnoringCase( 'super', str_replace( 'my-super-blog', '', $filename ) );
	}

	public function test_site_hash_is_stable_and_hex(): void {
		$filename = $this->filename_for( 'Whatever Site' );
		$this->assertMatchesRegularExpression( '/-([0-9a-f]{8})\.json$/', $filename, 'Hash must be 8 lowercase hex chars before .json' );
		// Same URL → same hash.
		$this->assertSame( $filename, $this->filename_for( 'Whatever Site' ) );
		// Different URL → different hash.
		global $test_home_url;
		$test_home_url = 'https://other.example.org';
		$filename2     = $this->filename_for( 'Whatever Site' );
		$this->assertNotSame( $filename, $filename2, 'Different site URLs must produce different hashes' );
		unset( $test_home_url );
	}

	public function test_hostile_blognames_produce_inert_filename(): void {
		foreach ( $this->hostile_blognames() as $label => $blogname ) {
			$filename = $this->filename_for( $blogname );
			// Single line — no CRLF can break the Content-Disposition header.
			$this->assertSame( 0, preg_match( '/[\r\n]/', $filename ), $label . ': newline survived into filename' );
			// No null bytes or control characters.
			$this->assertSame( 0, preg_match( '/[\x00-\x1f\x7f]/', $filename ), $label . ': control character survived' );
			// No path traversal segments can survive: no slashes at all.
			$this->assertStringNotContainsString( '/', $filename, $label . ': slash survived (traversal!)' );
			$this->assertStringNotContainsString( '\\', $filename, $label . ': backslash survived (traversal!)' );
			// No parent-directory remnants.
			$this->assertStringNotContainsString( '..', $filename, $label . ': dot-dot survived' );
			// No quote characters — filename sits inside a double-quoted header value.
			$this->assertStringNotContainsString( '"', $filename, $label . ': double quote survived (header escape!)' );
			$this->assertStringNotContainsString( "'", $filename, $label . ': single quote survived' );
			// No HTML markup characters.
			$this->assertStringNotContainsString( '<', $filename, $label . ': angle bracket survived' );
			$this->assertStringNotContainsString( '>', $filename, $label . ': angle bracket survived' );
			// Still a valid overall shape: prefix + .json suffix intact.
			$this->assertStringStartsWith( 'sierotki-', $filename, $label );
			$this->assertStringEndsWith( '.json', $filename, $label );
			// No leading dots/dashes (hidden files / option parsing).
			$this->assertSame( 0, preg_match( '/^[.\-]/', $filename ), $label . ': filename starts with a dot or dash' );
		}
	}

	public function test_header_safe_chars_only(): void {
		foreach ( $this->hostile_blognames() as $label => $blogname ) {
			$filename = $this->filename_for( $blogname );
			// Every character must be in a conservative header-safe set.
			$this->assertSame(
				1,
				preg_match( '/^[A-Za-z0-9._+\-:,\x{00C0}-\x{024F}]+$/u', $filename ),
				$label . ': unsafe character in filename: ' . bin2hex( $filename )
			);
		}
	}

	public function test_long_blogname_does_not_break_structure(): void {
		$filename = $this->filename_for( str_repeat( 'A', 500 ) );
		$this->assertStringStartsWith( 'sierotki-', $filename );
		$this->assertStringEndsWith( '.json', $filename );
		// Traversal/quote invariants must still hold for the giant name.
		$this->assertStringNotContainsString( '/', $filename );
		$this->assertStringNotContainsString( '"', $filename );
	}
}
