<?php
declare(strict_types=1);

class Hymn_Test_Tool_XML_ValidatorTest extends PHPUnit_Framework_TestCase
{
	public function testValidationDoesNotTriggerDeprecations(): void
	{
		$deprecations	= [];
		set_error_handler( static function( int $severity, string $message ) use ( &$deprecations ): bool {
			if( E_DEPRECATED !== $severity )
				return FALSE;
			$deprecations[]	= $message;
			return TRUE;
		} );
		try{
			$validator	= new Hymn_Tool_XML_Validator();
			self::assertTrue( $validator->validate( '<root/>' ) );
			self::assertFalse( $validator->validate( '<root></wrong>' ) );
		}
		finally{
			restore_error_handler();
		}
		self::assertSame( [], $deprecations );
	}
}