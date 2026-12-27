<?php
declare(strict_types=1);

class Hymn_Test_Tool_CLI_JsonOutputTest extends PHPUnit_Framework_TestCase
{
	protected string $originalPharPath;
	protected string $configFile;
	protected array $temporaryPaths	= [];

	protected function setUp(): void
	{
		$this->originalPharPath	= Hymn_Client::$pharPath;
		Hymn_Client::$pharPath	= dirname( __DIR__, 4 ).'/src/';
		$this->configFile	= sys_get_temp_dir().'/hymn-json-test-'.uniqid().'.json';
		file_put_contents( $this->configFile, json_encode( [
			'application'	=> ['uri' => sys_get_temp_dir().'/', 'title' => 'JSON test'],
			'sources'		=> [],
			'modules'		=> [],
		] ) );
	}

	protected function tearDown(): void
	{
		Hymn_Client::$pharPath	= $this->originalPharPath;
		@unlink( $this->configFile );
		foreach( $this->temporaryPaths as $path )
			$this->removePath( $path );
	}

	public function testSuccessfulCommandReturnsJsonOutput(): void
	{
		ob_start();
		$client	= new Hymn_Client( ['version', '--format=json'], FALSE );
		$client->run();
		$output	= (string) ob_get_clean();
		$data	= json_decode( $output, TRUE, 512, JSON_THROW_ON_ERROR );

		self::assertTrue( $data['success'] );
		self::assertNotEmpty( $data['output'] );
		self::assertSame( [], $data['errors'] );
	}

	public function testCommandErrorIsReturnedAsStructuredJson(): void
	{
		ob_start();
		$client	= new Hymn_Client( ['unknown-command', '--file='.$this->configFile, '--format=json'], FALSE );
		$client->run();
		$output	= (string) ob_get_clean();
		$data	= json_decode( $output, TRUE, 512, JSON_THROW_ON_ERROR );

		self::assertFalse( $data['success'] );
		self::assertNotEmpty( $data['errors'] );
	}

	public function testDoctorReportsMissingConfigWithoutLoadingItFirst(): void
	{
		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file=/not/a/hymn/project', '--format=json'], FALSE );
		$client->run();
		$output	= (string) ob_get_clean();
		$data	= json_decode( $output, TRUE, 512, JSON_THROW_ON_ERROR );

		self::assertFalse( $data['success'] );
		self::assertContains( 'config', array_column( $data['checks'], 'name' ) );
	}

	public function testAppStatusReturnsStructuredModuleLists(): void
	{
		ob_start();
		$client	= new Hymn_Client( ['app-status', '--file='.$this->configFile, '--format=json'], FALSE );
		$client->run();
		$output	= (string) ob_get_clean();
		$data	= json_decode( $output, TRUE, 512, JSON_THROW_ON_ERROR );

		self::assertTrue( $data['success'] );
		self::assertSame( 'app-status', $data['command'] );
		self::assertArrayHasKey( 'installedModules', $data );
		self::assertArrayHasKey( 'updatableModules', $data );
	}

	public function testDoctorAcceptsValidProjectConfig(): void
	{
		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json'], FALSE );
		$client->run();
		$output	= (string) ob_get_clean();
		$data	= json_decode( $output, TRUE, 512, JSON_THROW_ON_ERROR );

		self::assertTrue( $data['success'], json_encode( $data, JSON_PRETTY_PRINT ) );
		self::assertContains( 'pass', array_column( $data['checks'], 'status' ) );
		self::assertContains( 'skipped', array_column( $data['checks'], 'status' ) );
		$checks	= array_column( $data['checks'], NULL, 'name' );
		self::assertSame( 'pass', $checks['php']['status'] );
		self::assertStringContainsString( 'requires PHP 8.1 or newer', $checks['php']['message'] );
		self::assertSame( 'skipped', $checks['extension.pdo_mysql']['status'] );
	}

	public function testDoctorReportsDeclaredEnvironmentAndSecurityChecksAreOptIn(): void
	{
		$this->writeConfig( [
			'application' => ['uri' => sys_get_temp_dir().'/', 'title' => 'Environment test', 'installMode' => 'dev'],
			'sources' => [],
			'modules' => [],
		] );

		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		self::assertSame( 'dev', $data['environment'] );
		self::assertSame( 'pass', $checks['environment']['status'] );
		self::assertArrayNotHasKey( 'security.profile', $checks );

		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json', '--security'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		self::assertSame( 'pass', $checks['security.profile']['status'] );
		self::assertArrayHasKey( 'security.file.hymn', $checks );
	}

	public function testDoctorUnknownEnvironmentDoesNotAssumeLiveProfile(): void
	{
		$this->writeConfig( [
			'application' => ['uri' => sys_get_temp_dir().'/', 'title' => 'Unknown environment'],
			'sources' => [],
			'modules' => [],
		] );

		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json', '--security'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		self::assertNull( $data['environment'] );
		self::assertSame( 'warning', $checks['environment']['status'] );
		self::assertSame( 'skipped', $checks['security.profile']['status'] );
		self::assertArrayNotHasKey( 'security.url.https', $checks );
	}

	public function testLiveSecurityProfileChecksHttpsAndPermissionBoundaries(): void
	{
		$projectPath	= sys_get_temp_dir().'/hymn-doctor-security-'.uniqid().'/';
		$this->temporaryPaths[]	= $projectPath;
		mkdir( $projectPath.'config', 0755, TRUE );
		mkdir( $projectPath.'classes', 0755, TRUE );
		file_put_contents( $projectPath.'config/config.ini', '' );
		chmod( $projectPath.'config/config.ini', 0644 );
		chmod( $projectPath.'classes', 0777 );
		$this->writeConfig( [
			'application' => ['uri' => $projectPath, 'url' => 'http://example.test/', 'title' => 'Live security test', 'installMode' => 'live'],
			'paths' => ['config' => 'config/', 'classes' => 'classes/'],
			'sources' => [],
			'modules' => [],
		] );
		chmod( $this->configFile, 0600 );

		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json', '--security'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		self::assertSame( 'live', $data['environment'] );
		self::assertSame( 'fail', $checks['security.url.https']['status'] );
		self::assertSame( 'pass', $checks['security.file.hymn']['status'] );
		self::assertSame( 'warning', $checks['security.file.config']['status'] );
		self::assertSame( 'warning', $checks['security.directory.classes']['status'] );
		self::assertSame( 'skipped', $checks['security.php.web-settings']['status'] );
		self::assertFalse( $data['success'] );
	}

	public function testDoctorChecksConfiguredPathsRelativeToProject(): void
	{
		$projectPath	= sys_get_temp_dir().'/hymn-doctor-paths-'.uniqid().'/';
		$this->temporaryPaths[]	= $projectPath;
		mkdir( $projectPath.'config', 0775, TRUE );
		mkdir( $projectPath.'classes', 0775, TRUE );
		file_put_contents( $projectPath.'blocked', 'not a directory' );
		$this->writeConfig( [
			'application' => ['uri' => $projectPath, 'title' => 'Path test'],
			'paths' => [
				'config' => $projectPath.'config/',
				'classes' => 'classes/',
				'custom' => 'custom/new/',
				'blocked' => 'blocked/child/',
			],
			'sources' => [],
			'modules' => [],
		] );

		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		self::assertSame( 'pass', $checks['path.classes']['status'] );
		self::assertSame( 'warning', $checks['path.custom']['status'] );
		self::assertSame( 'fail', $checks['path.blocked']['status'] );
	}

	public function testDoctorChecksPdoMysqlOnlyForConfiguredDatabase(): void
	{
		$this->writeConfig( [
			'application' => ['uri' => sys_get_temp_dir().'/', 'title' => 'Database test'],
			'database' => ['driver' => 'mysql', 'name' => 'test'],
			'sources' => [],
			'modules' => [],
		] );

		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json', '--db=no'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		self::assertSame( extension_loaded( 'pdo_mysql' ) ? 'pass' : 'fail', $checks['extension.pdo_mysql']['status'] );
		self::assertSame( 'skipped', $checks['database']['status'] );
	}

	public function testDoctorReportsOptionalToolsWithoutFailing(): void
	{
		ob_start();
		$client	= new Hymn_Client( ['doctor', '--file='.$this->configFile, '--format=json'], FALSE );
		$client->run();
		$data	= json_decode( (string) ob_get_clean(), TRUE, 512, JSON_THROW_ON_ERROR );
		$checks	= array_column( $data['checks'], NULL, 'name' );

		foreach( ['mysql', 'mysqldump', 'composer', 'dot'] as $tool ){
			self::assertArrayHasKey( 'tool.'.$tool, $checks );
			self::assertContains( $checks['tool.'.$tool]['status'], ['pass', 'warning'] );
		}
		self::assertTrue( $data['success'] );
	}

	protected function writeConfig( array $config ): void
	{
		file_put_contents( $this->configFile, json_encode( $config, JSON_THROW_ON_ERROR ) );
	}

	protected function removePath( string $path ): void
	{
		if( is_file( $path ) || is_link( $path ) ){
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