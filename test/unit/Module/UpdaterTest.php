<?php
declare(strict_types=1);

class Hymn_Test_Module_UpdaterTest extends PHPUnit_Framework_TestCase
{
	protected string $temporaryPath;
	protected string $fileName;
	protected Hymn_Client $client;

	protected function setUp(): void
	{
		$this->fileName			= Hymn_Client::$fileName;
		$this->temporaryPath	= sys_get_temp_dir().'/hymn-test-updater-'.uniqid().'/';
		mkdir( $this->temporaryPath.'config/modules', 0775, TRUE );
		Hymn_Client::$fileName	= $this->temporaryPath.'.hymn';
		file_put_contents( $this->temporaryPath.'.hymn', json_encode( [
			'application' => ['title' => 'Test', 'uri' => $this->temporaryPath],
			'sources'    => [],
			'modules'    => [],
		], JSON_THROW_ON_ERROR ) );
		$this->client	= new Hymn_Client( ['--quiet'], FALSE );
	}

	protected function tearDown(): void
	{
		Hymn_Client::$fileName	= $this->fileName;
		$this->removePath( $this->temporaryPath );
		$this->removePath( $this->temporaryPath.'.hymn' );
	}

	public function testBackupIgnoresInvalidFilePathsFromUnrelatedModules(): void
	{
		$installedModule	= new Hymn_Structure_Module( 'Target', '1.0.0', '' );
		$installedModule->files->files[]	= new Hymn_Structure_Module_File( 'old.php' );
		$installedModule->relations->needs['OldDependency']	= new Hymn_Structure_Module_Relation(
			'OldDependency', Hymn_Structure_Module_Relation::TYPE_MODULE, '', '*', 'needs'
		);
		$installedDependency	= new Hymn_Structure_Module( 'OldDependency', '1.0.0', '' );
		$installedDependency->files->files[]	= new Hymn_Structure_Module_File( 'old-dependency.php' );
		$unrelatedModule	= new Hymn_Structure_Module( 'UI_CSS_Form', '1.0.0', '' );
		$unrelatedModule->files->files[]	= new Hymn_Structure_Module_File( '' );
		$availableModule	= new Hymn_Structure_Module( 'Target', '1.1.0', '' );
		$availableModule->install->path	= $this->temporaryPath.'source/';
		$availableModule->files->files[]	= new Hymn_Structure_Module_File( 'new.php' );
		$availableModule->relations->needs['NewDependency']	= new Hymn_Structure_Module_Relation(
			'NewDependency', Hymn_Structure_Module_Relation::TYPE_MODULE, '', '*', 'needs'
		);
		$availableDependency	= new Hymn_Structure_Module( 'NewDependency', '1.0.0', '' );
		$availableDependency->install->path	= $this->temporaryPath.'source/';
		$availableDependency->files->files[]	= new Hymn_Structure_Module_File( 'new-dependency.php' );

		$library	= new class( $this->client, [
			'Target'        => $installedModule,
			'OldDependency' => $installedDependency,
			'UI_CSS_Form'   => $unrelatedModule,
		], [
			'Target'        => $availableModule,
			'NewDependency' => $availableDependency,
		] ) extends Hymn_Module_Library {
			/** @var array<string,Hymn_Structure_Module> */
			protected array $testInstalledModules;
			/** @var array<string,Hymn_Structure_Module> */
			protected array $testAvailableModules;

			/**
			 * @param array<string,Hymn_Structure_Module> $installed
			 * @param array<string,Hymn_Structure_Module> $available
			 */
			public function __construct( Hymn_Client $client, array $installed, array $available )
			{
				$this->testInstalledModules	= $installed;
				$this->testAvailableModules	= $available;
				parent::__construct( $client );
			}

			public function listInstalledModules( ?string $sourceId = NULL ): array
			{
				return $this->testInstalledModules;
			}

			public function getAvailableModules( ?string $sourceId = NULL ): array
			{
				return $this->testAvailableModules;
			}
		};
		$updater	= new class( $this->client, $library ) extends Hymn_Module_Updater {
			public function createBackup( Hymn_Structure_Module $available, Hymn_Structure_Module $installed ): Hymn_Tool_UpdateBackup
			{
				return $this->createUpdateBackup( $available, $installed );
			}
		};

		$backup	= $updater->createBackup( $availableModule, $installedModule );
		$manifestPath	= $backup->getDirectory().'/manifest.json';
		$manifest	= json_decode( (string) file_get_contents( $manifestPath ), TRUE, 512, JSON_THROW_ON_ERROR );

		self::assertArrayHasKey( $this->temporaryPath.'old.php', $manifest );
		self::assertArrayHasKey( $this->temporaryPath.'new.php', $manifest );
		self::assertArrayHasKey( $this->temporaryPath.'old-dependency.php', $manifest );
		self::assertArrayHasKey( $this->temporaryPath.'new-dependency.php', $manifest );
		self::assertArrayNotHasKey( $this->temporaryPath.'config/modules/UI_CSS_Form.xml', $manifest );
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