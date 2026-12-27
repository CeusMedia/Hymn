<?php
declare(strict_types=1);

/**
 * Checks Hymn's runtime and project configuration.
 */
class Hymn_Command_Doctor extends Hymn_Command_Abstract implements Hymn_Command_Interface
{
	protected array $argumentOptions	= [
		'security' => [
			'pattern' => '/^--security$/',
			'resolve' => TRUE,
			'default' => NULL,
		],
	];

	public function run(): void
	{
		$checks	= [];
		$this->addCheck( $checks, 'php', version_compare( PHP_VERSION, '8.1.0', '>=' ), 'PHP '.PHP_VERSION.' (requires PHP 8.1 or newer)' );
		foreach( ['dom', 'json', 'pdo', 'SimpleXML', 'xml'] as $extension )
			$this->addCheck( $checks, 'extension.'.$extension, extension_loaded( $extension ), 'PHP extension '.$extension );
		$this->checkOptionalTools( $checks );

		$configFile	= Hymn_Client::$fileName;
		$config		= NULL;
		$environment	= NULL;
		if( !is_file( $configFile ) )
			$this->addCheck( $checks, 'config', FALSE, 'Configuration file is missing: '.$configFile );
		else if( !is_readable( $configFile ) )
			$this->addCheck( $checks, 'config', FALSE, 'Configuration file is not readable: '.$configFile );
		else{
			try{
				$config	= $this->client->getConfig();
				$this->addCheck( $checks, 'config', TRUE, 'Configuration file is valid: '.$configFile );
			}
			catch( RuntimeException|TypeError $e ){
				$this->addCheck( $checks, 'config', FALSE, $e->getMessage() );
			}
		}

		if( $config ){
			$projectPath	= $config->application->uri;
			$environment	= $this->getEnvironment( $config );
			$this->addCheckWithStatus(
				$checks,
				'environment',
				NULL === $environment ? 'warning' : 'pass',
				NULL === $environment
					? 'Declared application environment is unknown; expected dev, live or test'
					: 'Declared application environment: '.$environment
			);
			$projectPathOkay	= '' !== $projectPath && is_dir( $projectPath ) && is_writable( $projectPath );
			$this->addCheck(
				$checks,
				'application.path',
				$projectPathOkay,
				$projectPathOkay ? 'Application path exists and is writable: '.$projectPath : 'Application path is missing or not writable: '.$projectPath
			);
			$this->checkConfiguredPaths( $checks, $config, $projectPath );
			$this->checkDatabaseExtension( $checks, $config );
			$this->checkDatabase( $checks, $config );
			if( TRUE === $this->client->arguments->getOption( 'security' ) )
				$this->checkSecurity( $checks, $config, $projectPath, $environment );
		}

		$success	= TRUE;
		foreach( $checks as $check )
			if( 'fail' === $check['status'] )
				$success	= FALSE;

		if( 'json' === $this->client->arguments->getOption( 'format' ) )
			$this->client->outJsonData( [
				'command'	=> 'doctor',
				'success'	=> $success,
				'environment' => $environment,
				'checks'	=> $checks,
			] );
		else
			foreach( $checks as $check )
				$this->out( strtoupper( $check['status'] ).': '.$check['message'] );

		if( !$success )
			$this->client->outError( 'One or more health checks failed.', Hymn_Client::EXIT_ON_RUN );
	}

	protected function getEnvironment( Hymn_Structure_Config $config ): ?string
	{
		if( '' === trim( $config->application->uri ) )
			return NULL;
		$environment	= strtolower( trim( $config->application->installMode ) );
		if( !in_array( $environment, ['dev', 'live', 'test'], TRUE ) )
			return NULL;
		return $environment;
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function addCheck( array &$checks, string $name, bool $passed, string $message ): void
	{
		$this->addCheckWithStatus( $checks, $name, $passed ? 'pass' : 'fail', $message );
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function addCheckWithStatus( array &$checks, string $name, string $status, string $message ): void
	{
		$checks[]	= [
			'name'		=> $name,
			'status'	=> $status,
			'message'	=> $message,
		];
	}

	protected function isWritableDirectoryOrParent( string $path ): bool
	{
		if( is_dir( $path ) )
			return is_writable( $path );
		if( file_exists( $path ) || is_link( $path ) )
			return FALSE;
		$parent	= dirname( rtrim( $path, '/\\' ) );
		while( TRUE ){
			if( is_dir( $parent ) )
				return is_writable( $parent );
			if( file_exists( $parent ) || is_link( $parent ) )
				return FALSE;
			$nextParent	= dirname( $parent );
			if( $nextParent === $parent )
				return FALSE;
			$parent	= $nextParent;
		}
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkConfiguredPaths( array &$checks, Hymn_Structure_Config $config, string $projectPath ): void
	{
		/** @var array<string, mixed> $paths */
		$paths	= get_object_vars( $config->paths );
		foreach( $paths as $name => $path ){
			$checkName	= 'config' === $name ? 'config.directory' : 'path.'.$name;
			if( !is_string( $path ) || '' === trim( $path ) ){
				$this->addCheck( $checks, $checkName, FALSE, 'Configured path is empty: '.$name );
				continue;
			}
			$resolvedPath	= $this->resolveProjectPath( $path, $projectPath );
			if( is_dir( $resolvedPath ) ){
				$readable	= is_readable( $resolvedPath );
				$writable	= is_writable( $resolvedPath );
				$this->addCheck(
					$checks,
					$checkName,
					$readable && $writable,
					$readable && $writable
						? 'Configured path exists and is readable and writable: '.$resolvedPath
						: 'Configured path is not readable or writable: '.$resolvedPath
				);
				continue;
			}
			$canCreate	= $this->isWritableDirectoryOrParent( $resolvedPath );
			$this->addCheckWithStatus(
				$checks,
				$checkName,
				$canCreate ? 'warning' : 'fail',
				$canCreate
					? 'Configured directory does not exist but can be created: '.$resolvedPath
					: 'Configured directory does not exist and cannot be created: '.$resolvedPath
			);
		}
	}

	protected function resolveProjectPath( string $path, string $projectPath ): string
	{
		if( str_starts_with( $path, '/' ) || preg_match( '/^[A-Za-z]:[\\\\\/]/', $path ) )
			return $path;
		if( '' === $projectPath )
			return $path;
		return rtrim( $projectPath, '/\\' ).DIRECTORY_SEPARATOR.ltrim( $path, '/\\' );
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkDatabaseExtension( array &$checks, Hymn_Structure_Config $config ): void
	{
		$database	= $config->database;
		$driver		= strtolower( trim( $database->driver ) );
		if( '' === $driver && '' === trim( $database->name ) ){
			$checks[]	= ['name' => 'extension.pdo_mysql', 'status' => 'skipped', 'message' => 'MySQL extension check skipped because no database is configured'];
			return;
		}
		if( 'mysql' !== $driver ){
			$checks[]	= ['name' => 'extension.pdo_mysql', 'status' => 'skipped', 'message' => 'MySQL extension check skipped because the configured driver is not MySQL'];
			return;
		}
		$this->addCheck(
			$checks,
			'extension.pdo_mysql',
			extension_loaded( 'pdo_mysql' ),
			'PHP extension pdo_mysql required by the configured MySQL database'
		);
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkOptionalTools( array &$checks ): void
	{
		$tools	= [
			'mysql' => 'MySQL command-line client',
			'mysqldump' => 'database dump command',
			'composer' => 'Composer project initialization',
			'dot' => 'Graphviz graph rendering',
		];
		foreach( $tools as $name => $purpose ){
			$executable	= $this->findExecutable( $name );
			$this->addCheckWithStatus(
				$checks,
				'tool.'.$name,
				NULL === $executable ? 'warning' : 'pass',
				NULL === $executable
					? 'Optional tool '.$name.' is not available on PATH ('.$purpose.')'
					: 'Optional tool '.$name.' is available: '.$executable
			);
		}
	}

	protected function findExecutable( string $name ): ?string
	{
		$path	= getenv( 'PATH' );
		if( FALSE === $path || '' === $path )
			return NULL;
		$suffixes	= [''];
		if( '\\' === DIRECTORY_SEPARATOR )
			$suffixes	= explode( ';', getenv( 'PATHEXT' ) ?: '.EXE;.BAT;.CMD' );
		foreach( explode( PATH_SEPARATOR, $path ) as $directory ){
			$directory	= '' === $directory ? '.' : $directory;
			foreach( $suffixes as $suffix ){
				$file	= rtrim( $directory, '/\\' ).DIRECTORY_SEPARATOR.$name.$suffix;
				if( is_file( $file ) && is_executable( $file ) )
					return $file;
			}
		}
		return NULL;
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkSecurity( array &$checks, Hymn_Structure_Config $config, string $projectPath, ?string $environment ): void
	{
		$this->checkSensitiveFilePermissions( $checks, 'security.file.hymn', Hymn_Client::$fileName );
		$configDirectory	= $this->resolveProjectPath( $config->paths->config ?? '', $projectPath );
		$configFile		= rtrim( $configDirectory, '/\\' ).DIRECTORY_SEPARATOR.'config.ini';
		$this->checkSensitiveFilePermissions( $checks, 'security.file.config', $configFile );

		if( NULL === $environment ){
			$this->addCheckWithStatus( $checks, 'security.profile', 'skipped', 'Environment-specific security checks skipped because application.installMode is unknown' );
			return;
		}
		if( 'live' !== $environment ){
			$this->addCheckWithStatus( $checks, 'security.profile', 'pass', 'Non-production security profile: live-only checks are not applied to '.$environment.' installations' );
			return;
		}

		$url		= trim( $config->application->url );
		$parsedUrl	= '' !== $url ? parse_url( $url ) : FALSE;
		$usesHttps	= is_array( $parsedUrl )
			&& 'https' === strtolower( (string) ( $parsedUrl['scheme'] ?? '' ) )
			&& '' !== (string) ( $parsedUrl['host'] ?? '' );
		$this->addCheck( $checks, 'security.url.https', $usesHttps, 'Live applications must configure application.url with an https:// URL' );

		$this->checkDirectoryPermissions( $checks, 'security.directory.application', $projectPath );
		$classesDirectory	= $this->resolveProjectPath( $config->paths->classes ?? '', $projectPath );
		$this->checkDirectoryPermissions( $checks, 'security.directory.classes', $classesDirectory );
		$this->checkDirectoryPermissions( $checks, 'security.directory.config', $configDirectory );

		$this->addCheckWithStatus(
			$checks,
			'security.php.web-settings',
			'skipped',
			'CLI cannot verify display_errors or log_errors for the web SAPI; inspect the PHP-FPM or web-server PHP configuration separately'
		);
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkSensitiveFilePermissions( array &$checks, string $name, string $path ): void
	{
		if( '\\' === DIRECTORY_SEPARATOR ){
			$this->addCheckWithStatus( $checks, $name, 'skipped', 'POSIX file permissions are not available on this platform' );
			return;
		}
		if( !is_file( $path ) ){
			$this->addCheckWithStatus( $checks, $name, 'skipped', 'Sensitive configuration file is not present: '.$path );
			return;
		}
		clearstatcache( TRUE, $path );
		$permissions	= fileperms( $path );
		if( FALSE === $permissions ){
			$this->addCheckWithStatus( $checks, $name, 'warning', 'Could not read permissions for sensitive configuration file: '.$path );
			return;
		}
		$mode		= $permissions & 0777;
		$issues		= [];
		if( 0 !== ( $mode & 0004 ) )
			$issues[]	= 'world-readable';
		if( 0 !== ( $mode & 0022 ) )
			$issues[]	= 'group/world writable';
		$this->addCheckWithStatus(
			$checks,
			$name,
			[] === $issues ? 'pass' : 'warning',
			[] === $issues
				? sprintf( 'Sensitive configuration file has restricted mode %04o: %s (ACLs are not inspected)', $mode, $path )
				: sprintf( 'Sensitive configuration file is %s (mode %04o): %s', implode( ' and ', $issues ), $mode, $path )
		);
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkDirectoryPermissions( array &$checks, string $name, string $path ): void
	{
		if( '\\' === DIRECTORY_SEPARATOR ){
			$this->addCheckWithStatus( $checks, $name, 'skipped', 'POSIX directory permissions are not available on this platform' );
			return;
		}
		if( !is_dir( $path ) ){
			$this->addCheckWithStatus( $checks, $name, 'skipped', 'Directory is not present: '.$path );
			return;
		}
		clearstatcache( TRUE, $path );
		$permissions	= fileperms( $path );
		if( FALSE === $permissions ){
			$this->addCheckWithStatus( $checks, $name, 'warning', 'Could not read directory permissions: '.$path );
			return;
		}
		$mode	= $permissions & 0777;
		$writable	= 0 !== ( $mode & 0022 );
		$this->addCheckWithStatus(
			$checks,
			$name,
			$writable ? 'warning' : 'pass',
			$writable
				? sprintf( 'Directory is group/world writable (mode %04o): %s; verify the web-server identity and ACLs', $mode, $path )
				: sprintf( 'Directory is not group/world writable (mode %04o): %s; web-server identity and ACLs are not verified', $mode, $path )
		);
	}

	/**
	 * @param list<array{name: string, status: string, message: string}> $checks
	 */
	protected function checkDatabase( array &$checks, Hymn_Structure_Config $config ): void
	{
		if( $this->client->flags & Hymn_Client::FLAG_NO_DB ){
			$checks[]	= ['name' => 'database', 'status' => 'skipped', 'message' => 'Database check disabled by --db=no'];
			return;
		}
		$database	= $config->database;
		if( '' === trim( $database->driver ) && '' === trim( $database->name ) ){
			$checks[]	= ['name' => 'database', 'status' => 'skipped', 'message' => 'Database is not configured'];
			return;
		}
		if( '' === trim( $database->driver ) || '' === trim( $database->name ) ){
			$this->addCheck( $checks, 'database', FALSE, 'Database driver or name is missing' );
			return;
		}
		if( 'mysql' === strtolower( trim( $database->driver ) ) && !extension_loaded( 'pdo_mysql' ) ){
			$checks[]	= ['name' => 'database', 'status' => 'skipped', 'message' => 'Database connection check skipped because PHP extension pdo_mysql is missing'];
			return;
		}
		if( !Hymn_Command_Database_Test::test( $this->client ) ){
			$this->addCheck( $checks, 'database', FALSE, 'Database connection failed: '.Hymn_Command_Database_Test::$lastError );
			return;
		}
		$this->addCheck( $checks, 'database', TRUE, 'Database connection succeeded' );
	}
}