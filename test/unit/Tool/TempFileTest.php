<?php
declare(strict_types=1);

class Hymn_Test_Tool_TempFileTest extends PHPUnit_Framework_TestCase
{
	public function testDestroyDoesNotWarnWhenFileWasAlreadyRemoved(): void
	{
		$tempFile	= Hymn_Tool_TempFile::getInstance( 'hymn-test-' );
		$filePath	= $tempFile->getFilePath();
		unlink( $filePath );
		$warnings	= [];
		set_error_handler( static function( int $severity, string $message ) use ( &$warnings ): bool {
			$warnings[]	= $message;
			return TRUE;
		}, E_WARNING );
		try{
			$result	= $tempFile->destroy();
		}
		finally{
			restore_error_handler();
		}

		self::assertTrue( $result );
		self::assertSame( [], $warnings );
	}
}