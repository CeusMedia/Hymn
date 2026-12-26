<?php
declare(strict_types=1);

class Hymn_Test_Tool_UpdateBackupTest extends PHPUnit_Framework_TestCase
{
	protected string $path;

	protected function setUp(): void
	{
		$this->path	= sys_get_temp_dir().'/hymn-test-backup-'.uniqid().'/';
		mkdir( $this->path, 0775, TRUE );
	}

	protected function tearDown(): void
	{
		$this->removePath( $this->path );
	}

	public function testRestoreReinstatesFilesAndRemovesNewFiles(): void
	{
		$existing	= $this->path.'existing.php';
		$added		= $this->path.'added.php';
		file_put_contents( $existing, 'before' );
		$backup	= new Hymn_Tool_UpdateBackup( $this->path.'backup' );
		$backup->create( [$existing, $added] );

		file_put_contents( $existing, 'after' );
		file_put_contents( $added, 'new' );
		$backup->restore();

		self::assertSame( 'before', file_get_contents( $existing ) );
		self::assertFileDoesNotExist( $added );
	}

	public function testRestoreReinstatesSymbolicLinks(): void
	{
		$source	= $this->path.'source.php';
		$link	= $this->path.'module.php';
		file_put_contents( $source, 'source' );
		symlink( $source, $link );
		$backup	= new Hymn_Tool_UpdateBackup( $this->path.'backup' );
		$backup->create( [$link] );

		unlink( $link );
		file_put_contents( $link, 'replaced' );
		$backup->restore();

		self::assertTrue( is_link( $link ) );
		self::assertSame( $source, readlink( $link ) );
	}

	protected function removePath( string $path ): void
	{
		if( is_link( $path ) || is_file( $path ) ){
			unlink( $path );
			return;
		}
		if( !is_dir( $path ) )
			return;
		foreach( new DirectoryIterator( $path ) as $entry )
			if( !$entry->isDot() )
				$this->removePath( $entry->getPathname() );
		rmdir( $path );
	}
}