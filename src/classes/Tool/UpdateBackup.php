<?php
declare(strict_types=1);

/**
 * Creates and restores a file snapshot around a module update.
 */
class Hymn_Tool_UpdateBackup
{
	protected string $directory;

	/** @var array<string,array{type: string, backup?: string, target?: string, mode?: int}> $manifest */
	protected array $manifest	= [];

	protected ?string $databaseDumpPath	= NULL;

	public function __construct( string $directory )
	{
		$this->directory	= rtrim( $directory, '/' );
	}

	/**
	 * @param list<string> $paths
	 */
	public function create( array $paths ): void
	{
		if( file_exists( $this->directory ) )
			throw new RuntimeException( 'Backup path already exists: '.$this->directory );
		if( !mkdir( $this->directory.'/files', 0700, TRUE ) )
			throw new RuntimeException( 'Creating backup path failed: '.$this->directory );
		@chmod( $this->directory, 0700 );
		@chmod( $this->directory.'/files', 0700 );

		foreach( array_values( array_unique( $paths ) ) as $index => $path ){
			if( '' === trim( $path ) )
				throw new RuntimeException( 'Cannot back up an empty file path' );
			$entry	= ['type' => 'missing'];
			if( is_link( $path ) ){
				$target	= readlink( $path );
				if( FALSE === $target )
					throw new RuntimeException( 'Reading symbolic link failed: '.$path );
				$entry	= ['type' => 'link', 'target' => $target];
			}
			else if( file_exists( $path ) ){
				if( !is_file( $path ) || !is_readable( $path ) )
					throw new RuntimeException( 'Cannot back up non-readable file: '.$path );
				$backupFile	= 'files/'.str_pad( (string) $index, 6, '0', STR_PAD_LEFT );
				if( !copy( $path, $this->directory.'/'.$backupFile ) )
					throw new RuntimeException( 'Copying file into backup failed: '.$path );
				@chmod( $this->directory.'/'.$backupFile, 0600 );
				$entry	= [
					'type'	=> 'file',
					'backup'	=> $backupFile,
					'mode'	=> (int) fileperms( $path ) & 0777,
				];
			}
			$this->manifest[$path]	= $entry;
		}

		$manifestFile	= $this->directory.'/manifest.json';
		$content		= json_encode( $this->manifest, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT );
		if( FALSE === file_put_contents( $manifestFile, $content ) )
			throw new RuntimeException( 'Writing backup manifest failed: '.$manifestFile );
		@chmod( $manifestFile, 0600 );
	}

	public function addDatabaseDump( Hymn_Client $client ): ?string
	{
		if( $client->flags & Hymn_Client::FLAG_NO_DB )
			return NULL;
		$config	= $client->getConfig()->database;
		if( '' === trim( $config->driver ) && '' === trim( $config->name ) )
			return NULL;
		if( '' === trim( $config->driver ) || '' === trim( $config->name ) )
			throw new RuntimeException( 'Database backup requires a configured driver and database name' );
		if( !Hymn_Command_Database_Test::test( $client ) )
			throw new RuntimeException( 'Database backup failed: '.Hymn_Command_Database_Test::$lastError );

		$dumpPath	= $this->directory.'/database.sql';
		$dumpTool	= new Hymn_Tool_Database_CLI_MySQL( $client );
		$result		= $dumpTool->exportToFile( $dumpPath, $config->prefix );
		if( 0 !== $result->code || !is_file( $dumpPath ) ){
			@unlink( $dumpPath );
			$output	= implode( PHP_EOL, $result->output );
			throw new RuntimeException( 'Database backup failed: '.trim( $output ) );
		}
		@chmod( $dumpPath, 0600 );
		$this->databaseDumpPath	= $dumpPath;
		return $dumpPath;
	}

	public function restore(): void
	{
		$errors	= [];
		foreach( $this->manifest as $path => $entry ){
			try{
				if( is_dir( $path ) && !is_link( $path ) )
					throw new RuntimeException( 'Expected a file but found a directory: '.$path );
				if( is_file( $path ) || is_link( $path ) )
					if( !unlink( $path ) )
						throw new RuntimeException( 'Removing changed file failed: '.$path );
				if( 'file' === $entry['type'] ){
					$backupFile	= $this->directory.'/'.$entry['backup'];
					if( !is_dir( dirname( $path ) ) && !mkdir( dirname( $path ), 0775, TRUE ) && !is_dir( dirname( $path ) ) )
						throw new RuntimeException( 'Creating target folder failed: '.dirname( $path ) );
					if( !copy( $backupFile, $path ) )
						throw new RuntimeException( 'Restoring file failed: '.$path );
					@chmod( $path, $entry['mode'] );
				}
				else if( 'link' === $entry['type'] ){
					if( !is_dir( dirname( $path ) ) && !mkdir( dirname( $path ), 0775, TRUE ) && !is_dir( dirname( $path ) ) )
						throw new RuntimeException( 'Creating target folder failed: '.dirname( $path ) );
					if( !symlink( $entry['target'], $path ) )
						throw new RuntimeException( 'Restoring symbolic link failed: '.$path );
				}
			}
			catch( RuntimeException $e ){
				$errors[]	= $e->getMessage();
			}
		}
		if( [] !== $errors )
			throw new RuntimeException( implode( PHP_EOL, $errors ) );
	}

	public function getDirectory(): string
	{
		return $this->directory;
	}

	public function getDatabaseDumpPath(): ?string
	{
		return $this->databaseDumpPath;
	}
}