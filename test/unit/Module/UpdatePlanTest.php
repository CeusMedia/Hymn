<?php
declare(strict_types=1);

class Hymn_Test_Module_UpdatePlanTest extends PHPUnit_Framework_TestCase
{
	protected string $temporaryPath;
	protected string $fileName;
	protected Hymn_Client $client;

	protected function setUp(): void
	{
		$this->fileName			= Hymn_Client::$fileName;
		$this->temporaryPath	= sys_get_temp_dir().'/hymn-test-update-plan-'.uniqid().'/';
		mkdir( $this->temporaryPath.'config', 0775, TRUE );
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
		exec( 'rm -rf '.escapeshellarg( $this->temporaryPath ) );
	}

	public function testCompareFileTargetsSeparatesAddedReplacedAndRemovedFiles(): void
	{
		$changes	= Hymn_Module_UpdatePlan::compareFileTargets(
			['/app/old.php', '/app/shared.php', '/app/shared.php'],
			['/app/new.php', '/app/shared.php']
		);

		self::assertSame( [
			'added'     => ['/app/new.php'],
			'replaced'  => ['/app/shared.php'],
			'removed'   => ['/app/old.php'],
		], $changes );
	}

	public function testConfigurationSummaryDoesNotExposeValues(): void
	{
		$changes	= Hymn_Module_UpdatePlan::summarizeConfigurationChanges( [
			(object) [
				'status'    => 'changed',
				'key'       => 'database.password',
				'type'      => 'string',
				'valueOld'  => 'old-secret',
				'valueNew'  => 'new-secret',
			],
		] );

		self::assertSame( [['status' => 'changed', 'key' => 'database.password', 'type' => 'string']], $changes );
		self::assertStringNotContainsString( 'secret', json_encode( $changes, JSON_THROW_ON_ERROR ) );
	}

	public function testInstalledModuleDependencyVersionMustSatisfyConstraint(): void
	{
		$installedRoot	= $this->createModule( 'Root', '1.0.0' );
		$installedDep	= $this->createModule( 'Dep', '1.0.0' );
		$availableRoot	= $this->createModule( 'Root', '1.1.0' );
		$availableRoot->install->path	= $this->temporaryPath;
		$availableRoot->relations->needs['Dep']	= new Hymn_Structure_Module_Relation(
			'Dep', Hymn_Structure_Module_Relation::TYPE_MODULE, '', '^2.0', 'needs'
		);
		$library	= $this->createLibrary( ['Root' => $installedRoot, 'Dep' => $installedDep] );
		$plan		= $this->createPlan( $library )->build( ['Root' => $availableRoot] );

		self::assertStringContainsString( 'Module Dep version 1.0.0 does not satisfy ^2.0.', implode( ' ', $plan['blockers'] ) );
	}

	public function testRemovedModuleDependencyIncludesUninstallSqlInPlan(): void
	{
		$installedRoot	= $this->createModule( 'Root', '1.0.0' );
		$installedRoot->relations->needs['Dep']	= new Hymn_Structure_Module_Relation(
			'Dep', Hymn_Structure_Module_Relation::TYPE_MODULE, '', '*', 'needs'
		);
		$installedDep	= $this->createModule( 'Dep', '1.0.0' );
		$installedDep->sql[]	= new Hymn_Structure_Module_SQL( 'uninstall', 'final', 'mysql', 'DROP TABLE dep;' );
		$availableRoot	= $this->createModule( 'Root', '1.1.0' );
		$availableRoot->install->path	= $this->temporaryPath;
		$library	= $this->createLibrary( ['Root' => $installedRoot, 'Dep' => $installedDep] );
		$plan		= $this->createPlan( $library )->build( ['Root' => $availableRoot] );

		self::assertContains( [
			'event'   => 'uninstall',
			'version' => 'final',
			'driver'  => 'mysql',
			'module'  => 'Dep',
		], $plan['modules'][0]['sql'] );
	}

	public function testExecutionSummaryReportsFailuresAndPartialApplication(): void
	{
		$summary	= Hymn_Command_App_Update::summarizeExecutionResults( [
			['id' => 'Good', 'action' => 'update', 'success' => TRUE, 'applied' => TRUE, 'error' => NULL],
			['id' => 'Broken', 'action' => 'install', 'success' => FALSE, 'applied' => FALSE, 'error' => 'install failed'],
		] );

		self::assertFalse( $summary['success'] );
		self::assertTrue( $summary['applied'] );
	}

	protected function createModule( string $id, string $version ): Hymn_Structure_Module
	{
		return new Hymn_Structure_Module( $id, $version, '' );
	}

	/** @param array<string,Hymn_Structure_Module> $installed */
	protected function createLibrary( array $installed ): Hymn_Module_Library
	{
		return new class( $this->client, $installed ) extends Hymn_Module_Library {
			/** @var array<string,Hymn_Structure_Module> */
			protected array $testInstalledModules;

			/** @param array<string,Hymn_Structure_Module> $installed */
			public function __construct( Hymn_Client $client, array $installed )
			{
				$this->testInstalledModules	= $installed;
				parent::__construct( $client );
			}

			public function listInstalledModules( ?string $sourceId = NULL ): array
			{
				return $this->testInstalledModules;
			}

			public function getAvailableModules( ?string $sourceId = NULL ): array
			{
				return [];
			}
		};
	}

	protected function createPlan( Hymn_Module_Library $library ): Hymn_Module_UpdatePlan
	{
		return new class( $this->client, $library ) extends Hymn_Module_UpdatePlan {
			protected function createSqlManager(): Hymn_Module_SQL
			{
				return new class( $this->client ) extends Hymn_Module_SQL {
					protected function checkDriver(): string
					{
						return 'mysql';
					}
				};
			}
		};
	}
}