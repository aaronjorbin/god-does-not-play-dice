<?php
/**
 * Fails when the line coverage in a Clover report is below a threshold.
 *
 * Usage: php bin/check-coverage.php <clover.xml> [<minimum percentage>]
 *
 * @package God_Does_Not_Play_Dice
 */

$file    = $argv[1] ?? '';
$minimum = (float) ( $argv[2] ?? 100 );

if ( ! is_readable( $file ) ) {
	fwrite( STDERR, "Coverage report not found: {$file}\n" );
	exit( 2 );
}

$report = simplexml_load_file( $file );

if ( false === $report || ! isset( $report->project->metrics ) ) {
	fwrite( STDERR, "Coverage report could not be read: {$file}\n" );
	exit( 2 );
}

$metrics    = $report->project->metrics;
$statements = (int) $metrics['statements'];
$covered    = (int) $metrics['coveredstatements'];

if ( 0 === $statements ) {
	fwrite( STDERR, "The coverage report does not contain any statements.\n" );
	exit( 2 );
}

$percentage = $covered / $statements * 100;

printf( "Line coverage: %.2f%% (%d of %d lines).\n", $percentage, $covered, $statements );

if ( $percentage < $minimum ) {
	foreach ( (array) $report->xpath( '//file' ) as $source ) {
		$lines = array();

		foreach ( $source->line as $line ) {
			if ( 'stmt' === (string) $line['type'] && 0 === (int) $line['count'] ) {
				$lines[] = (int) $line['num'];
			}
		}

		if ( $lines ) {
			printf( "  %s: %s\n", $source['name'], implode( ', ', $lines ) );
		}
	}

	fwrite( STDERR, sprintf( "Line coverage is below the required %s%%.\n", $minimum ) );
	exit( 1 );
}
