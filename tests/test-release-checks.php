<?php
/**
 * The checks a release has to pass: the update manifest
 * (.github/release-manifest.py) and the versions (.github/check-versions.sh).
 *
 * Every installed copy of the plugin reads the manifest. Up to updater 1.5.1 the
 * release workflow put it together as text and only after the GitHub release was
 * public: one double quote in a "**Word:** text" line of README.md, wherever it
 * stood, and the version would have been public but never offered to any site.
 *
 * Runs the scripts on small plugins in a temporary directory; needs bash and
 * python3, as CI does. The last section reads the order of the steps in
 * release.yml, which can only run on GitHub.
 *
 *     php tests/test-release-checks.php
 *     RELEASE_YML=/path/to/release.yml php tests/test-release-checks.php
 *
 * Identical in every JPKCom plugin.
 */

declare(strict_types=1);

$passed = 0;
$failed = 0;

function check( string $name, bool $cond, string $detail = '' ): void {
	global $passed, $failed;
	$cond ? ++$passed : ++$failed;
	echo ( $cond ? '  PASS  ' : '  FAIL  ' ) . $name . ( ! $cond && '' !== $detail ? "  ({$detail})" : '' ) . "\n";
}

$script = dirname( __DIR__ ) . '/.github/release-manifest.py';
$base   = sys_get_temp_dir() . '/jpkcom-release-checks-' . getmypid();

function remove_tree( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $dir );
}
register_shutdown_function( 'remove_tree', $base );

const SLUG = 'jpkcom-example';
const META = [
	'Plugin Name'       => 'JPKCom Example',
	'Plugin URI'        => 'https://github.com/JPKCom/jpkcom-example',
	'Description'       => 'An example.',
	'Version'           => '1.2.3',
	'Author'            => 'Jane Doe <jane@example.com>',
	'Author URI'        => 'https://www.example.com/',
	'Contributors'      => 'JPKCom',
	'Tags'              => 'one, two words',
	'Requires Plugins'  => 'acf, other',
	'Requires at least' => '6.9',
	'Tested up to'      => '7.2',
	'Requires PHP'      => '8.3',
	'Network'           => 'true',
	'Stable tag'        => '1.2.3',
];

/** Run a command without a shell; returns [ exit code, output ]. */
function run( array $command, string $cwd, array $env = [] ): array {
	$process = proc_open( $command, [ 1 => [ 'pipe', 'w' ], 2 => [ 'redirect', 1 ] ], $pipes, $cwd, $env + getenv() );
	$output  = (string) stream_get_contents( $pipes[1] );
	fclose( $pipes[1] );
	return [ proc_close( $process ), trim( $output ) ];
}

/**
 * A plugin checkout as the release job has it before the manifest is built.
 *
 * @param array<string, string|null> $meta Metadata to change; null removes the line.
 * @param string                     $body README below the metadata.
 * @return string Directory.
 */
function plugin( array $meta = [], string $body = "## Description\n\ntext\n" ): string {
	global $base, $script;
	static $n = 0;
	$dir = $base . '/' . ( ++$n );
	foreach ( [ '.github', 'assets', 'gh-pages-json', 'gh-pages-html', SLUG ] as $sub ) {
		mkdir( $dir . '/' . $sub, 0755, true );
	}
	copy( $script, $dir . '/.github/release-manifest.py' );
	$readme = "# Example\n\n";
	foreach ( array_merge( META, $meta ) as $name => $value ) {
		$readme .= null === $value ? '' : "**{$name}:** {$value}  \n";
	}
	file_put_contents( $dir . '/README.md', $readme . "\nText above the first section.\n\n" . $body );
	foreach ( [ 'banner-772x250.avif', 'banner-1544x500.avif', 'icon-128x128.png', 'icon-256x256.png' ] as $image ) {
		file_put_contents( $dir . '/assets/' . $image, 'x' );
	}
	foreach ( [ 'description' => '<p>text</p>', 'installation' => '<p>text</p>', 'changelog' => '<h3>1.2.3</h3>', 'faq' => '' ] as $name => $html ) {
		file_put_contents( $dir . "/gh-pages-json/{$name}.html", $html );
	}
	file_put_contents( $dir . '/gh-pages-html/readme.html', '<h1>Example</h1>' );
	$name    = $meta['Plugin Name'] ?? META['Plugin Name'];
	$version = $meta['Version'] ?? META['Version'];
	$limits  = '';
	foreach ( [ 'Requires at least', 'Tested up to', 'Requires PHP' ] as $limit ) {
		$limits .= $limit . ': ' . ( $meta[ $limit ] ?? META[ $limit ] ) . "\n";
	}
	file_put_contents( $dir . '/' . SLUG . '/' . SLUG . '.php', "<?php\n/*\nPlugin Name: {$name}\nVersion: {$version}\n{$limits}*/\n" );
	[ $rc, $out ] = run( [ 'python3', '-c', 'import sys, zipfile; z = zipfile.ZipFile(sys.argv[1], "w"); z.write(sys.argv[2]); z.close()', SLUG . '.zip', SLUG . '/' . SLUG . '.php' ], $dir );
	if ( 0 !== $rc ) {
		check( 'python3 is available', false, $out );
		exit( 1 );
	}
	return $dir;
}

/** The variables release.yml sets for tag v1.2.3. */
function release_env( string $dir, array $change = [] ): array {
	return $change + [
		'GITHUB_REPOSITORY' => 'JPKCom/' . SLUG,
		'GITHUB_REF'        => 'refs/tags/v1.2.3',
		'PLUGIN_SLUG'       => SLUG,
		'TAG_NAME'          => '1.2.3',
		'DATE'              => '2026-12-22',
		'DOWNLOAD_URL'      => 'https://github.com/JPKCom/' . SLUG . '/releases/download/v1.2.3/' . SLUG . '.zip',
		'SHA256_HASH'       => (string) hash_file( 'sha256', $dir . '/' . SLUG . '.zip' ),
	];
}

const MANIFEST = 'gh-pages-json/plugin_' . SLUG . '.json';

function build( string $dir, array $env = [] ): array {
	return run( [ 'python3', '.github/release-manifest.py', 'build' ], $dir, release_env( $dir, $env ) );
}

function verify( string $dir, array $env = [], string $manifest = MANIFEST ): array {
	return run( [ 'python3', '.github/release-manifest.py', 'check', $manifest, SLUG . '.zip' ], $dir, release_env( $dir, $env ) );
}

function manifest( string $dir, string $file = MANIFEST ): array {
	return (array) json_decode( (string) @file_get_contents( $dir . '/' . $file ), true );
}

echo "\nA normal release\n";
$dir          = plugin();
[ $rc, $out ] = build( $dir );
check( 'the manifest is built', 0 === $rc, $out );
[ $rc, $out ] = verify( $dir );
check( 'and accepted', 0 === $rc, $out );
$pages = 'https://jpkcom.github.io/' . SLUG . '/assets/';
check(
	'it holds exactly the fields the updater reads',
	[
		'name'             => 'JPKCom Example',
		'display_name'     => 'JPKCom Example',
		'slug'             => SLUG,
		'version'          => '1.2.3',
		'download_url'     => 'https://github.com/JPKCom/' . SLUG . '/releases/download/v1.2.3/' . SLUG . '.zip',
		'checksum_sha256'  => hash_file( 'sha256', $dir . '/' . SLUG . '.zip' ),
		'requires'         => '6.9',
		'tested'           => '7.2',
		'requires_php'     => '8.3',
		'author'           => 'Jane Doe <jane@example.com>',
		'author_profile'   => 'https://www.example.com/',
		'contributors'     => [ 'JPKCom' => [ 'profile' => 'https://profiles.wordpress.org/JPKCom', 'avatar' => 'https://wordpress.org/grav-redirect.php?user=JPKCom&s=36' ] ],
		'tags'             => [ 'one', 'two words' ],
		'license'          => 'GPL-2.0-or-later',
		'license_uri'      => 'https://www.gnu.org/licenses/gpl-2.0.html',
		'text_domain'      => '',
		'domain_path'      => '/languages',
		'network'          => true,
		'requires_plugins' => [ 'acf', 'other' ],
		'homepage'         => 'https://github.com/JPKCom/jpkcom-example',
		'last_updated'     => '2026-12-22',
		'sections'         => [ 'description' => '<p>text</p>', 'installation' => '<p>text</p>', 'changelog' => '<h3>1.2.3</h3>', 'faq' => '' ],
		'readme_html'      => '<h1>Example</h1>',
		'banners'          => [ 'low' => $pages . 'banner-772x250.avif', 'high' => $pages . 'banner-1544x500.avif' ],
		'icons'            => [ '1x' => $pages . 'icon-128x128.png', '2x' => $pages . 'icon-256x256.png', 'default' => $pages . 'icon-256x256.png' ],
	] === manifest( $dir ),
	(string) json_encode( manifest( $dir ) )
);

echo "\nAny text in README.md\n";
$nasty = [
	'double quotes'       => 'Say "hello" to "it"',
	'backslashes'         => 'C:\\new\\table \\" \\u00e4 \\',
	'umlauts and symbols' => 'Größe – „ä“ ☃ 😀',
	'percent signs'       => '100% %s %1$s %%',
	'ampersands'          => 'Harden & Trim &amp; <b>more</b>',
	'shell characters'    => '$HOME `id` $(id) \'; echo x; #',
	'a colon'             => 'one: two:three',
	'JSON'                => '"} {"version": "9.9.9"}',
];
foreach ( $nasty as $what => $text ) {
	$dir            = plugin( [ 'Plugin Name' => $text, 'Author' => $text, 'Description' => $text, 'Tags' => "first, {$text}" ], "## Description\n\n**Note:** {$text}\n" );
	[ $rc, $out ]   = build( $dir );
	[ $rc2, $out2 ] = verify( $dir );
	$m              = manifest( $dir );
	$raw            = manifest( $dir, 'gh-pages-json/readme_meta.json' );
	check( "{$what}: name, author and tags arrive unchanged, the manifest is accepted", 0 === $rc && 0 === $rc2 && $text === ( $m['name'] ?? null ) && $text === ( $m['author'] ?? null ) && in_array( $text, $m['tags'] ?? [], true ), $out . $out2 . json_encode( [ $m['name'] ?? null, $m['tags'] ?? null ] ) );
	check( "{$what}: readme_meta.json is valid as well", $text === ( $raw['Description'] ?? null ) && true === ( $raw['_generated'] ?? null ), (string) json_encode( $raw ) );
}
$dir = plugin( [], "## Description\n\n**Version:** 9.9.9\n**Decorative images:** \"Mark as decorative\"\n\n## Tags\n\n**Tags:** wrong\n" );
build( $dir );
$raw = manifest( $dir, 'gh-pages-json/readme_meta.json' );
check( 'lines below the first "## " heading are no metadata', '1.2.3' === ( manifest( $dir )['version'] ?? null ) && [ 'one', 'two words' ] === ( manifest( $dir )['tags'] ?? null ) && ! isset( $raw['Decorativeimages'] ), (string) json_encode( $raw ) );
$dir = plugin();
unlink( $dir . '/assets/banner-1544x500.avif' );
build( $dir );
check( 'an image that is not there is not announced', [ 'low' => $pages . 'banner-772x250.avif' ] === ( manifest( $dir )['banners'] ?? null ), (string) json_encode( manifest( $dir )['banners'] ?? null ) );

echo "\nIncomplete metadata stops CI and the release\n";
foreach ( [
	'no Plugin Name'            => [ 'Plugin Name' => null ],
	'an empty Author'           => [ 'Author' => '' ],
	'no Tags'                   => [ 'Tags' => null ],
	'no Requires at least'      => [ 'Requires at least' => null ],
	'a word as Tested up to'    => [ 'Tested up to' => 'latest' ],
	'text behind the version'   => [ 'Version' => '1.2.3 (unreleased)' ],
	'the same line twice'       => [ 'Author ' => 'Someone else' ],
] as $what => $meta ) {
	$dir          = plugin( $meta );
	[ $rc, $out ] = run( [ 'python3', '.github/release-manifest.py', 'metadata' ], $dir );
	[ $rc2 ]      = build( $dir );
	check( $what, 1 === $rc && 1 === $rc2 && str_starts_with( $out, '::error::README.md' ), "{$rc} {$rc2} {$out}" );
}
[ $rc, $out ] = run( [ 'python3', $script, 'metadata' ], sys_get_temp_dir() );
check( 'the README.md of this plugin is complete', 0 === $rc, $out );

echo "\nA manifest that does not fit is refused\n";
$dir = plugin();
build( $dir );
$good = manifest( $dir );
foreach ( [
	'no name'                       => [ 'name' => '' ],
	'another name than the ZIP'     => [ 'name' => 'Another' ],
	'a name that is not text'       => [ 'name' => [ 'x' ] ],
	'another version than the tag'  => [ 'version' => '1.2.2' ],
	'the version with a "v"'        => [ 'version' => 'v1.2.3' ],
	'the ZIP of another version'    => [ 'download_url' => str_replace( 'v1.2.3', 'v1.2.2', $good['download_url'] ) ],
	'no download URL'               => [ 'download_url' => null ],
	'another checksum'              => [ 'checksum_sha256' => str_repeat( 'a', 64 ) ],
	'no checksum'                   => [ 'checksum_sha256' => '' ],
	'another slug'                  => [ 'slug' => 'jpkcom-other' ],
	'no required WordPress version' => [ 'requires' => '' ],
	'another one than the ZIP'      => [ 'requires' => '6.8' ],
	'another PHP version'           => [ 'requires_php' => '8.9' ],
	'another tested version'        => [ 'tested' => '7.1' ],
	'no sections'                   => [ 'sections' => null ],
	'an empty description'          => [ 'sections' => [ 'description' => "<p>\n</p>" ] + $good['sections'] ],
	'an empty installation'         => [ 'sections' => [ 'installation' => '' ] + $good['sections'] ],
	'an empty changelog'            => [ 'sections' => [ 'changelog' => '' ] + $good['sections'] ],
	'a changelog without it'        => [ 'sections' => [ 'changelog' => '<h3>1.2.2</h3>' ] + $good['sections'] ],
] as $what => $change ) {
	file_put_contents( $dir . '/' . MANIFEST, json_encode( $change + $good ) );
	[ $rc, $out ] = verify( $dir );
	check( $what, 1 === $rc && str_starts_with( $out, '::error::' ), "{$rc} {$out}" );
}
foreach ( [ 'broken JSON' => '{"name": "a "quoted" word"}', 'an empty file' => '', 'a list' => '[]', 'broken UTF-8' => "{\"name\": \"\xff\"}" ] as $what => $bytes ) {
	file_put_contents( $dir . '/' . MANIFEST, $bytes );
	[ $rc, $out ] = verify( $dir );
	check( $what, 1 === $rc && str_starts_with( $out, '::error::' ), "{$rc} {$out}" );
}
file_put_contents( $dir . '/' . MANIFEST, json_encode( $good ) );
check( 'the unchanged one is still accepted', 0 === verify( $dir )[0] );
check( 'not for another tag', 1 === verify( $dir, [ 'GITHUB_REF' => 'refs/tags/v1.2.4' ] )[0] );
check( 'not under another file name', 1 === verify( $dir, [], 'gh-pages-json/readme_meta.json' )[0] );
unlink( $dir . '/' . MANIFEST );
check( 'not when it is missing', 1 === verify( $dir )[0] );
build( $dir );
file_put_contents( $dir . '/' . SLUG . '.zip', 'x', FILE_APPEND );
check( 'not after the ZIP was changed', 1 === verify( $dir )[0] );
file_put_contents( $dir . '/' . SLUG . '.zip', 'no zip' );
build( $dir );
check( 'not for a ZIP that is none', 1 === verify( $dir )[0] );

echo "\nThe versions and the changelog (check-versions.sh)\n";
$dir = plugin();
copy( dirname( __DIR__ ) . '/.github/check-versions.sh', $dir . '/.github/check-versions.sh' );
file_put_contents( $dir . '/' . SLUG . '.php', "<?php\n/*\nPlugin Name: JPKCom Example\nVersion: 1.2.3\nStable tag: 1.2.3\n*/\ndefine( 'JPKCOM_EXAMPLE_VERSION', '1.2.3' );\n" );
$readme   = (string) file_get_contents( $dir . '/README.md' );
$versions = static function ( string $changelog, string ...$tag ) use ( $dir, $readme ): array {
	file_put_contents( $dir . '/README.md', $readme . "\n## Changelog\n\n" . $changelog );
	return run( [ 'bash', '.github/check-versions.sh', ...$tag ], $dir );
};
$released = "### 1.2.3\n\n* Fixed: unreleased memory; not released before 1.2.2\n\n### 1.2.2\n\n* x\n";
[ $rc, $out ] = $versions( $released, '1.2.3' );
check( 'a finished changelog passes for its tag, whatever the entries say', 0 === $rc, $out );
check( 'and in CI', 0 === $versions( $released )[0] );
[ $rc, $out ] = $versions( "**Version:** 9.9.9\n**Stable tag:** 9.9.9\n\n" . $released, '1.2.3' );
check( 'a "**Version:**" line below the metadata is ordinary text', 0 === $rc, $out );
[ $rc, $out ] = $versions( $released, '1.2.4' );
check( 'another tag is refused', 1 === $rc, $out );
foreach ( [
	'### 1.2.3 (unreleased)',
	'### 1.2.3 (Unreleased)',
	'### 1.2.3 - unreleased',
	'### 1.2.3 [UNRELEASED]',
	'### 1.2.3 (unreleased, planned)',
	'### 1.2.3 – un-released',
	'### 1.2.3 (not yet released)',
	'### 1.2.4 (Unreleased)',
	'### Unreleased',
	'## [Unreleased]',
	'#### Unreleased changes',
] as $heading ) {
	$open         = "{$heading}\n\n* y\n\n{$released}";
	[ $rc, $out ] = $versions( $open, '1.2.3' );
	check( "\"{$heading}\" stops a release", 1 === $rc && str_contains( $out, 'unreleased section' ), "{$rc} {$out}" );
	[ $rc, $out ] = $versions( $open );
	check( "\"{$heading}\" is fine during development", 0 === $rc, $out );
}
check( 'an open section below a finished one stops a release', 1 === $versions( $released . "\n### 1.2.1 (Unreleased)\n", '1.2.3' )[0] );

echo "\nThe order of the release job\n";
$yml   = (string) file_get_contents( getenv( 'RELEASE_YML' ) ?: dirname( __DIR__ ) . '/.github/workflows/release.yml' );
$job   = (string) strstr( $yml, "\n  build-and-deploy:\n" );
$steps = array_slice( preg_split( '/^      - name: /m', $job ) ?: [], 1 );
$find  = static function ( string $text ) use ( $steps ): int {
	$hits = array_keys( array_filter( $steps, static fn( string $step ): bool => str_contains( $step, $text ) ) );
	return 1 === count( $hits ) ? $hits[0] : -1;
};
$verified  = $find( 'release-manifest.py check "gh-pages-deploy/plugin_$PLUGIN_SLUG.json" "$ZIP_FILE"' );
$published = $find( 'uses: softprops/action-gh-release@' );
$deployed  = $find( 'uses: peaceiris/actions-gh-pages@' );
check( 'the manifest is checked, then the release is published, then the manifest is deployed', $verified >= 0 && $verified < $published && $published < $deployed, "{$verified} {$published} {$deployed}" );
check( 'the deployment is the last step and directly follows the publication', $deployed === $published + 1 && $deployed === count( $steps ) - 1, "{$published} {$deployed} " . count( $steps ) );
check( 'nothing is built or changed after the check', $verified >= 0 && [] === array_filter( array_slice( $steps, $verified + 1 ), static fn( string $step ): bool => str_contains( $step, 'run:' ) ) );
check( 'no step before the check can publish', $verified >= 0 && [] === array_filter( array_slice( $steps, 0, $verified ), static fn( string $step ): bool => 1 === preg_match( '~uses: (softprops|peaceiris)/|actions/attest@|GITHUB_TOKEN|git push|gh release~', $step ) ) );

echo "\n  {$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
