<?php
declare(strict_types=1);

class Hymn_Test_Tool_CLI_TableTest extends PHPUnit_Framework_TestCase
{
	public function testDetectWidthDoesNotTriggerDeprecations(): void
	{
		$file	= dirname( __DIR__, 4 ).'/src/classes/Tool/CLI/Table.php';
		$code	= 'require '.var_export( $file, TRUE ).'; '
			.'$table = (new ReflectionClass("Hymn_Tool_CLI_Table"))->newInstanceWithoutConstructor(); '
			.'$table->detectWidth();';
		$command	= escapeshellarg( PHP_BINARY ).' -d error_reporting='.E_ALL.' -d display_errors=1 -r '.escapeshellarg( $code ).' 2>&1';
		exec( $command, $output, $exitCode );
		$result	= implode( "\n", $output );

		self::assertSame( 0, $exitCode, $result );
		self::assertStringNotContainsString( 'Deprecated', $result );
	}
}