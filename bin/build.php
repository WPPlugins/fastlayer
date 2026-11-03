<?php
/**
 * Builds the production plugin archive.
 *
 * The archive is assembled from an explicit rule set instead of "zip the
 * working copy", so the payload cannot silently pick up a dev file (docs/,
 * tests/, AGENTS.md, a leftover wp-config.php) or drop a shipped one.
 *
 * The build is reproducible: the same sources always produce the same bytes,
 * because entries are added in a fixed order with a fixed timestamp and a
 * fixed compression level. Two builds can therefore be compared by hash, which
 * is what makes "is the uploaded ZIP the one I tested?" answerable.
 *
 * Usage:
 *
 *     php bin/build.php                       # write release/fastlayer-<version>.zip
 *     php bin/build.php --output=/tmp/dist
 *     php bin/build.php --manifest-only       # list the payload, write no archive
 *     php bin/build.php --verify=release/fastlayer-1.5.2.zip
 *
 * Exit status: 0 = success, 1 = a gate failed (missing file, version mismatch,
 * dev file in the payload, archive that does not match the working copy).
 *
 * @package FastLayer
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$fastlayer_root    = dirname( __DIR__ );
$fastlayer_errors  = array();
$fastlayer_notices = array();

/* -------------------------------------------------------------------------
 * Options
 * ---------------------------------------------------------------------- */

$fastlayer_options = array(
	'output'        => $fastlayer_root . '/release',
	'manifest_only' => false,
	'verify'        => '',
);

foreach ( array_slice( $argv, 1 ) as $fastlayer_argument ) {
	if ( 0 === strpos( $fastlayer_argument, '--output=' ) ) {
		$fastlayer_options['output'] = rtrim( substr( $fastlayer_argument, 9 ), '/' );
	} elseif ( 0 === strpos( $fastlayer_argument, '--verify=' ) ) {
		$fastlayer_options['verify'] = substr( $fastlayer_argument, 9 );
	} elseif ( '--manifest-only' === $fastlayer_argument ) {
		$fastlayer_options['manifest_only'] = true;
	} elseif ( '--help' === $fastlayer_argument || '-h' === $fastlayer_argument ) {
		echo "Usage: php bin/build.php [--output=DIR] [--manifest-only] [--verify=ZIP]\n";
		exit( 0 );
	} else {
		fwrite( STDERR, "Unknown option: {$fastlayer_argument}\n" );
		exit( 2 );
	}
}

/* -------------------------------------------------------------------------
 * Reading the version
 * ---------------------------------------------------------------------- */

/**
 * Reads the plugin version from the main file header.
 *
 * @param string $root Plugin root.
 * @return string
 */
function fastlayer_read_plugin_version( $root ) {
	$main = $root . '/wp-fastlayer.php';
	if ( ! file_exists( $main ) ) {
		return '';
	}

	$head = (string) file_get_contents( $main, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local source file in a CLI build script.
	if ( preg_match( '/^[ \t\/*#@]*Version:\s*([0-9A-Za-z.\-]+)/mi', $head, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Reads `Stable tag:` from readme.txt.
 *
 * @param string $root Plugin root.
 * @return string
 */
function fastlayer_read_readme_tag( $root ) {
	$readme = $root . '/readme.txt';
	if ( ! file_exists( $readme ) ) {
		return '';
	}

	$head = (string) file_get_contents( $readme, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local source file in a CLI build script.
	if ( preg_match( '/^Stable tag:\s*([0-9A-Za-z.\-]+)/mi', $head, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Reads the FASTLAYER_VERSION constant from the main file.
 *
 * @param string $root Plugin root.
 * @return string
 */
function fastlayer_read_constant_version( $root ) {
	$main = $root . '/wp-fastlayer.php';
	if ( ! file_exists( $main ) ) {
		return '';
	}

	$source = (string) file_get_contents( $main ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local source file in a CLI build script.
	if ( preg_match( "/define\(\s*'FASTLAYER_VERSION'\s*,\s*'([^']+)'/", $source, $matches ) ) {
		return $matches[1];
	}

	return '';
}

$fastlayer_version       = fastlayer_read_plugin_version( $fastlayer_root );
$fastlayer_readme_tag    = fastlayer_read_readme_tag( $fastlayer_root );
$fastlayer_const_version = fastlayer_read_constant_version( $fastlayer_root );

if ( '' === $fastlayer_version ) {
	$fastlayer_errors[] = 'Cannot read the Version header from wp-fastlayer.php.';
}

/*
 * AGENTS.md requires the three version locations to move together; a build is
 * the last cheap moment to catch a half-bumped release.
 */
$fastlayer_versions = array(
	'wp-fastlayer.php header'        => $fastlayer_version,
	'readme.txt Stable tag'          => $fastlayer_readme_tag,
	'FASTLAYER_VERSION constant'     => $fastlayer_const_version,
);

foreach ( $fastlayer_versions as $fastlayer_label => $fastlayer_value ) {
	if ( $fastlayer_value !== $fastlayer_version ) {
		$fastlayer_errors[] = sprintf(
			'Version mismatch: %s is "%s" but the plugin header says "%s".',
			$fastlayer_label,
			'' === $fastlayer_value ? '(missing)' : $fastlayer_value,
			$fastlayer_version
		);
	}
}

/* -------------------------------------------------------------------------
 * Collecting the payload
 * ---------------------------------------------------------------------- */

/**
 * Expands one inclusion rule into absolute file paths.
 *
 * @param string $root Plugin root.
 * @param string $pattern Rule, relative to the plugin root; `*` is supported.
 * @return string[]
 */
function fastlayer_expand_rule( $root, $pattern ) {
	$matches = glob( $root . '/' . $pattern );
	if ( false === $matches ) {
		return array();
	}

	$files = array();
	foreach ( $matches as $match ) {
		if ( is_file( $match ) ) {
			$files[] = $match;
		}
	}

	return $files;
}

/**
 * Returns the shipped payload as relative paths, sorted.
 *
 * @param string $root Plugin root.
 * @param string[] $errors Error collector.
 * @return string[]
 */
function fastlayer_collect_payload( $root, &$errors ) {
	$rules = array(
		'advanced-cache.php',
		'assets/css/*.css',
		'assets/js/*.js',
		'includes/class-*.php',
		'languages/*.pot',
		'languages/*.po',
		'languages/*.mo',
		'readme.txt',
		'uninstall.php',
		'wp-fastlayer.php',
	);

	// These must exist or the release is broken in a way a static check misses.
	$required = array(
		'advanced-cache.php',
		'readme.txt',
		'uninstall.php',
		'wp-fastlayer.php',
		'includes/class-bootstrap.php',
		'includes/class-page-cache.php',
		'includes/class-webp.php',
		'includes/class-cli.php',
		'includes/class-optimizer.php',
		'assets/css/admin.css',
		'assets/js/admin.js',
		'languages/fastlayer.pot',
	);

	$payload = array();
	foreach ( $rules as $rule ) {
		foreach ( fastlayer_expand_rule( $root, $rule ) as $file ) {
			$relative = str_replace( $root . '/', '', $file );
			if ( 0 !== strpos( $relative, '/' ) ) {
				$payload[ $relative ] = $file;
			}
		}
	}

	ksort( $payload, SORT_STRING );

	foreach ( $required as $needle ) {
		if ( ! isset( $payload[ $needle ] ) ) {
			$errors[] = 'Missing required file: ' . $needle;
		}
	}

	// Belt and braces: nothing development-only may ride along, whatever the
	// rules say today.
	foreach ( array_keys( $payload ) as $relative ) {
		foreach ( array( 'AGENTS.md', 'docs/', 'tests/', 'bin/', '.github/', 'node_modules/', 'vendor/' ) as $forbidden ) {
			if ( 0 === strpos( $relative, $forbidden ) ) {
				$errors[] = 'Development path in the payload: ' . $relative;
				unset( $payload[ $relative ] );
				break;
			}
		}
	}

	return $payload;
}

$fastlayer_payload = fastlayer_collect_payload( $fastlayer_root, $fastlayer_errors );

if ( $fastlayer_options['manifest_only'] && empty( $fastlayer_errors ) ) {
	echo "Payload for fastlayer {$fastlayer_version} (" . count( $fastlayer_payload ) . " files):\n";
	foreach ( $fastlayer_payload as $fastlayer_relative => $fastlayer_file ) {
		printf( "  %-44s %9d  %s\n", $fastlayer_relative, filesize( $fastlayer_file ), substr( hash_file( 'sha256', $fastlayer_file ), 0, 12 ) );
	}
	exit( 0 );
}

if ( ! empty( $fastlayer_errors ) ) {
	fwrite( STDERR, "Build failed:\n - " . implode( "\n - ", $fastlayer_errors ) . "\n" );
	exit( 1 );
}

/* -------------------------------------------------------------------------
 * Verification mode
 * ---------------------------------------------------------------------- */

/**
 * Compares an existing archive against the working copy.
 *
 * @param string $zip_path     Archive to inspect.
 * @param array  $payload      Relative path => absolute path.
 * @param string $root         Plugin root.
 * @param string $version      Expected version.
 * @param array  $errors       Error collector.
 * @return void
 */
function fastlayer_verify_archive( $zip_path, $payload, $root, $version, &$errors ) {
	if ( ! file_exists( $zip_path ) ) {
		$errors[] = 'Archive not found: ' . $zip_path;
		return;
	}

	$zip = new ZipArchive();
	if ( true !== $zip->open( $zip_path ) ) {
		$errors[] = 'Cannot open archive: ' . $zip_path;
		return;
	}

	$expected_prefix = 'fastlayer/';
	$found           = array();

	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$name = $zip->getNameIndex( $i );
		if ( substr( $name, -1 ) === '/' ) {
			continue;
		}

		if ( 0 !== strpos( $name, $expected_prefix ) ) {
			$errors[] = 'Entry outside the fastlayer/ folder: ' . $name;
			continue;
		}

		$relative = substr( $name, strlen( $expected_prefix ) );
		$found[ $relative ] = $zip->getFromIndex( $i );
	}

	$zip->close();

	foreach ( $payload as $relative => $absolute ) {
		if ( ! array_key_exists( $relative, $found ) ) {
			$errors[] = 'Archive is missing: ' . $relative;
			continue;
		}

		if ( $found[ $relative ] !== file_get_contents( $absolute ) ) {
			$errors[] = 'Archive content differs from the working copy: ' . $relative;
		}
	}

	foreach ( array_keys( $found ) as $relative ) {
		if ( ! array_key_exists( $relative, $payload ) ) {
			$errors[] = 'Archive contains a file that is not in the payload: ' . $relative;
		}
	}

	if ( ! empty( $found['wp-fastlayer.php'] ) && false === strpos( $found['wp-fastlayer.php'], 'Version: ' . $version ) ) {
		$errors[] = 'Archive plugin header does not declare version ' . $version . '.';
	}

	printf(
		"Verified %s against the working copy: %d archive file(s), %d payload file(s).\n",
		basename( $zip_path ),
		count( $found ),
		count( $payload )
	);

	if ( empty( $errors ) ) {
		echo "Content matches. sha256: " . hash_file( 'sha256', $zip_path ) . "\n";
	}
}

if ( '' !== $fastlayer_options['verify'] ) {
	fastlayer_verify_archive(
		$fastlayer_options['verify'],
		$fastlayer_payload,
		$fastlayer_root,
		$fastlayer_version,
		$fastlayer_errors
	);

	if ( ! empty( $fastlayer_errors ) ) {
		fwrite( STDERR, "Verification failed:\n - " . implode( "\n - ", $fastlayer_errors ) . "\n" );
		exit( 1 );
	}

	exit( 0 );
}

/* -------------------------------------------------------------------------
 * Writing the archive
 * ---------------------------------------------------------------------- */

if ( ! class_exists( 'ZipArchive' ) ) {
	fwrite( STDERR, "Build failed: the zip extension is not available.\n" );
	exit( 1 );
}

$fastlayer_output = $fastlayer_options['output'];
if ( ! is_dir( $fastlayer_output ) && ! mkdir( $fastlayer_output, 0755, true ) && ! is_dir( $fastlayer_output ) ) {
	fwrite( STDERR, "Build failed: cannot create {$fastlayer_output}\n" );
	exit( 1 );
}

$fastlayer_zip_path = $fastlayer_output . '/fastlayer-' . $fastlayer_version . '.zip';

if ( file_exists( $fastlayer_zip_path ) && ! unlink( $fastlayer_zip_path ) ) {
	fwrite( STDERR, "Build failed: cannot replace {$fastlayer_zip_path}\n" );
	exit( 1 );
}

/*
 * A fixed timestamp makes the archive byte-identical across machines and
 * builds. 1980-01-01 is the earliest date the ZIP format can represent.
 */
$fastlayer_epoch = gmmktime( 0, 0, 0, 1, 1, 1980 );

$zip = new ZipArchive();
if ( true !== $zip->open( $fastlayer_zip_path, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "Build failed: cannot create {$fastlayer_zip_path}\n" );
	exit( 1 );
}

$fastlayer_manifest = array();
$fastlayer_binary   = 0;

foreach ( $fastlayer_payload as $fastlayer_relative => $fastlayer_file ) {
	$fastlayer_contents = file_get_contents( $fastlayer_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local source file in a CLI build script.
	if ( false === $fastlayer_contents ) {
		fwrite( STDERR, "Build failed: cannot read {$fastlayer_file}\n" );
		exit( 1 );
	}

	if ( false !== strpos( $fastlayer_contents, "\0" ) ) {
		++$fastlayer_binary;
	}

	$fastlayer_entry = 'fastlayer/' . $fastlayer_relative;
	$zip->addFromString( $fastlayer_entry, $fastlayer_contents );
	$zip->setCompressionName( $fastlayer_entry, ZipArchive::CM_DEFLATE, 9 );

	if ( method_exists( $zip, 'setMtimeName' ) ) {
		$zip->setMtimeName( $fastlayer_entry, $fastlayer_epoch );
	}

	$fastlayer_manifest[] = array(
		'path'   => $fastlayer_relative,
		'bytes'  => strlen( $fastlayer_contents ),
		'sha256' => hash( 'sha256', $fastlayer_contents ),
	);
}

$zip->close();

$fastlayer_zip_sha = hash_file( 'sha256', $fastlayer_zip_path );

$fastlayer_lines = array(
	'# FastLayer ' . $fastlayer_version . ' — release manifest',
	'#',
	'# Generated by bin/build.php. Verify an archive before upload with:',
	'#     php bin/build.php --verify=' . basename( $fastlayer_zip_path ),
	'',
	'archive: fastlayer-' . $fastlayer_version . '.zip',
	'archive_sha256: ' . $fastlayer_zip_sha,
	'archive_bytes: ' . filesize( $fastlayer_zip_path ),
	'files: ' . count( $fastlayer_manifest ),
	'',
	'# path | bytes | sha256',
);

foreach ( $fastlayer_manifest as $fastlayer_row ) {
	$fastlayer_lines[] = $fastlayer_row['path'] . ' | ' . $fastlayer_row['bytes'] . ' | ' . $fastlayer_row['sha256'];
}

$fastlayer_manifest_path = $fastlayer_output . '/fastlayer-' . $fastlayer_version . '.manifest.txt';
file_put_contents( $fastlayer_manifest_path, implode( "\n", $fastlayer_lines ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI build script writing its own manifest.

file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI build script writing its own checksum.
	$fastlayer_zip_path . '.sha256',
	$fastlayer_zip_sha . '  fastlayer-' . $fastlayer_version . '.zip' . "\n"
);

if ( ! method_exists( $zip, 'setMtimeName' ) ) {
	$fastlayer_notices[] = 'ZipArchive::setMtimeName() is missing (PHP < 8.0), so timestamps are not fixed and the archive is not byte-reproducible.';
}

foreach ( $fastlayer_notices as $fastlayer_notice ) {
	echo 'Notice: ' . $fastlayer_notice . "\n";
}

printf(
	"Built %s\n  %d file(s), %s, %s binary\n  sha256 %s\n  manifest %s\n",
	$fastlayer_zip_path,
	count( $fastlayer_manifest ),
	size_format_bytes( filesize( $fastlayer_zip_path ) ),
	$fastlayer_binary,
	$fastlayer_zip_sha,
	basename( $fastlayer_manifest_path )
);

/**
 * Formats a byte count without WordPress.
 *
 * @param int $bytes Byte count.
 * @return string
 */
function size_format_bytes( $bytes ) {
	$units = array( 'B', 'KB', 'MB', 'GB' );
	$index = 0;
	$value = (float) $bytes;

	while ( $value >= 1024 && $index < count( $units ) - 1 ) {
		$value /= 1024;
		++$index;
	}

	return round( $value, $index > 0 ? 1 : 0 ) . ' ' . $units[ $index ];
}

exit( 0 );
