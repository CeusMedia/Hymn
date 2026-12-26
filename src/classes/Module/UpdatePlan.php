<?php
declare(strict_types=1);

/**
 * Creates a read-only summary of module update and installation changes.
 */
class Hymn_Module_UpdatePlan
{
	protected Hymn_Client $client;
	protected Hymn_Module_Library $library;

	public function __construct( Hymn_Client $client, Hymn_Module_Library $library )
	{
		$this->client	= $client;
		$this->library	= $library;
	}

	/**
	 * @param array<string,Hymn_Structure_Module> $updates
	 * @param array<string,Hymn_Structure_Module> $installs
	 * @return array{modules: list<array<string,scalar|array|null>>, blockers: list<string>}
	 */
	public function build( array $updates, array $installs = [] ): array
	{
		$installedModules	= $this->library->listInstalledModules();
		$availableModules	= $this->library->getAvailableModules();
		$plannedInstalls	= array_fill_keys( array_keys( $installs ), TRUE );
		$modules			= [];
		$blockers			= [];

		foreach( $updates as $moduleId => $module ){
			if( !isset( $installedModules[$moduleId] ) ){
				$blockers[]	= 'Module '.$moduleId.' is not installed.';
				continue;
			}
			$entry		= $this->buildModule( $module, $installedModules[$moduleId], $installedModules, $availableModules, $plannedInstalls );
			$modules[]	= $entry;
			foreach( $entry['blockers'] as $blocker )
				$blockers[]	= $moduleId.': '.$blocker;
		}

		foreach( $installs as $moduleId => $module ){
			if( isset( $installedModules[$moduleId] ) || isset( $updates[$moduleId] ) )
				continue;
			$entry		= $this->buildModule( $module, NULL, $installedModules, $availableModules, $plannedInstalls );
			$modules[]	= $entry;
			foreach( $entry['blockers'] as $blocker )
				$blockers[]	= $moduleId.': '.$blocker;
		}

		return [
			'modules'   => $modules,
			'blockers'  => $blockers,
		];
	}

	/**
	 * @param array<string,Hymn_Structure_Module> $installedModules
	 * @param array<string,Hymn_Structure_Module> $availableModules
	 * @param array<string,true> $plannedInstalls
	 * @return array<string,scalar|array|null>
	 */
	protected function buildModule(
		Hymn_Structure_Module $module,
		?Hymn_Structure_Module $installedModule,
		array $installedModules,
		array $availableModules,
		array $plannedInstalls
	): array
	{
		$blockers	= [];
		try{
			$this->client->getFramework()->checkModuleSupport( $module );
		}
		catch( Exception $e ){
			$blockers[]	= 'Framework compatibility: '.$e->getMessage();
		}

		$fileManager	= new Hymn_Module_Files( $this->client );
		$oldFiles	= $installedModule ? $fileManager->getTargetFiles( $installedModule, FALSE ) : [];
		$newFiles	= $fileManager->getTargetFiles( $module );
		$files		= self::compareFileTargets( $oldFiles, $newFiles );

		$configChanges	= [];
		if( $installedModule ){
			$diff	= new Hymn_Module_Diff( $this->client, $this->library );
			$configChanges	= self::summarizeConfigurationChanges( $diff->compareConfigByModules( $installedModule, $module ) );
		}
		else{
			foreach( $module->config as $key => $config )
				$configChanges[]	= [
					'status' => 'added',
					'key'    => (string) $key,
					'type'   => $config->type,
				];
		}

		$sql		= $this->createSqlManager();
		$sqlScripts	= [];
		try{
			$scripts	= $installedModule
				? $sql->getModuleUpdateSql( $installedModule, $module )
				: $sql->getModuleInstallSql( $module );
			foreach( $scripts as $script )
				$sqlScripts[]	= [
					'event'   => $script->event,
					'version' => $script->version,
					'driver'  => $script->type,
				];
		}
		catch( RuntimeException $e ){
			$blockers[]	= 'SQL changes could not be determined: '.$e->getMessage();
		}

		$dependencies	= $this->getDependencyChanges( $module, $installedModule, $installedModules, $availableModules, $plannedInstalls, $blockers );
		foreach( $dependencies as $dependency ){
			if( 'module' !== $dependency['type'] || 'uninstall' !== $dependency['action'] )
				continue;
			$dependencyId	= (string) $dependency['id'];
			try{
				foreach( $sql->getModuleUninstallSql( $installedModules[$dependencyId] ) as $script )
					$sqlScripts[]	= [
						'event'   => $script->event,
						'version' => $script->version,
						'driver'  => $script->type,
						'module'  => $dependencyId,
					];
			}
			catch( RuntimeException $e ){
				$blockers[]	= 'SQL changes for removed module '.$dependencyId.' could not be determined: '.$e->getMessage();
			}
		}
		return [
			'action'       => $installedModule ? 'update' : 'install',
			'id'           => $module->id,
			'source'       => $module->sourceId ?? $installedModule?->install?->source,
			'installed'    => $installedModule?->version->current,
			'available'    => $module->version->current,
			'dependencies' => $dependencies,
			'files'        => $files,
			'configuration'=> $configChanges,
			'sql'          => $sqlScripts,
			'blockers'     => $blockers,
		];
	}

	/**
	 * @param list<string> $installed
	 * @param list<string> $available
	 * @return array{added:list<string>, replaced:list<string>, removed:list<string>}
	 */
	public static function compareFileTargets( array $installed, array $available ): array
	{
		$installed	= array_values( array_unique( $installed ) );
		$available	= array_values( array_unique( $available ) );
		return [
			'added'     => array_values( array_diff( $available, $installed ) ),
			'replaced'  => array_values( array_intersect( $available, $installed ) ),
			'removed'   => array_values( array_diff( $installed, $available ) ),
		];
	}

	/**
	 * @param list<object> $changes
	 * @return list<array{status:string,key:string,type:string}>
	 */
	public static function summarizeConfigurationChanges( array $changes ): array
	{
		$summary	= [];
		foreach( $changes as $change )
			$summary[]	= [
				'status' => (string) $change->status,
				'key'    => (string) $change->key,
				'type'   => (string) $change->type,
			];
		return $summary;
	}

	/**
	 * @param array<string,Hymn_Structure_Module> $installedModules
	 * @param array<string,Hymn_Structure_Module> $availableModules
	 * @param array<string,true> $plannedInstalls
	 * @param list<string> $blockers
	 * @return list<array<string,scalar|null>>
	 */
	protected function getDependencyChanges(
		Hymn_Structure_Module $module,
		?Hymn_Structure_Module $installedModule,
		array $installedModules,
		array $availableModules,
		array $plannedInstalls,
		array &$blockers
	): array
	{
		$oldNeeds	= $this->getModuleRelations( $installedModule );
		$newNeeds	= $this->getModuleRelations( $module );
		$ids		= array_unique( array_merge( array_keys( $oldNeeds ), array_keys( $newNeeds ) ) );
		$result		= [];
		foreach( $ids as $dependencyId ){
			$relation	= $newNeeds[$dependencyId] ?? $oldNeeds[$dependencyId];
			$isOld		= isset( $oldNeeds[$dependencyId] );
			$isNew		= isset( $newNeeds[$dependencyId] );
			$action		= 'required';
			$installedVersion	= NULL;
			$availableVersion	= NULL;
			if( Hymn_Structure_Module_Relation::TYPE_MODULE === $relation->type ){
				if( $isOld && !$isNew ){
					if( !isset( $installedModules[$dependencyId] ) )
						$action	= 'not-installed';
					else{
						$usedByOther	= FALSE;
						foreach( $installedModules as $otherModule ){
							if( $otherModule->id === $module->id )
								continue;
							if( isset( $otherModule->relations->needs[$dependencyId] ) ){
								$usedByOther	= TRUE;
								break;
							}
						}
						$action			= $usedByOther ? 'retain' : 'uninstall';
						$installedVersion	= $installedModules[$dependencyId]->version->current;
					}
				}
				else if( isset( $installedModules[$dependencyId] ) ){
					$action	= $isOld ? 'unchanged' : 'already-installed';
					$installedVersion	= $installedModules[$dependencyId]->version->current;
					if( $isNew ){
						if( !Hymn_Tool_SemVer_Version_Parser::isValid( $installedVersion ) )
							$blockers[]	= 'Installed module '.$dependencyId.' version '.$installedVersion.' is not a valid semantic version and cannot be checked against '.$relation->version.'.';
						else{
							try{
								$constraint	= new Hymn_Tool_SemVer_Constraint( $relation->version );
								$version	= Hymn_Tool_SemVer_Version::fromString( $installedVersion );
								if( !$constraint->checkVersion( $version ) )
									$blockers[]	= 'Module '.$dependencyId.' version '.$installedVersion.' does not satisfy '.$relation->version.'.';
							}
							catch( InvalidArgumentException $e ){
								$blockers[]	= 'Invalid version constraint for module '.$dependencyId.': '.$e->getMessage();
							}
						}
					}
				}
				else if( $isNew ){
					$availableDependency	= $availableModules[$dependencyId] ?? NULL;
					if( !$availableDependency )
						$blockers[]	= 'Required module '.$dependencyId.' is not available.';
					$action	= isset( $plannedInstalls[$dependencyId] ) || $availableDependency ? 'install' : 'unavailable';
					$availableVersion	= $availableDependency?->version->current;
				}
			}
			else{
				if( !$isNew )
					$action	= 'remove';
				else{
					$package	= $this->getPackageState( $dependencyId );
					if( $package['checked'] ){
						if( !$package['installed'] )
							$blockers[]	= 'Required Composer package '.$dependencyId.' is not installed.';
						else{
							$installedVersion	= $package['version'];
							if( NULL !== $installedVersion
								&& !str_starts_with( $installedVersion, 'dev-' )
								&& !str_ends_with( $installedVersion, '-dev' )
								&& Hymn_Tool_SemVer_Version_Parser::isValid( $installedVersion )
							){
								try{
									$constraint	= new Hymn_Tool_SemVer_Constraint( $relation->version );
									$version	= Hymn_Tool_SemVer_Version::fromString( $installedVersion );
									if( !$constraint->checkVersion( $version ) )
										$blockers[]	= 'Composer package '.$dependencyId.' version '.$installedVersion.' does not satisfy '.$relation->version.'.';
								}
								catch( InvalidArgumentException $e ){
									$blockers[]	= 'Invalid version constraint for Composer package '.$dependencyId.': '.$e->getMessage();
								}
							}
						}
					}
				}
			}
			$result[]	= [
				'id'         => $dependencyId,
				'type'       => Hymn_Structure_Module_Relation::TYPE_MODULE === $relation->type ? 'module' : 'package',
				'required'   => $relation->version,
				'action'     => $action,
				'installed'  => $installedVersion,
				'available'  => $availableVersion,
			];
		}
		return $result;
	}

	/**
	 * @return array<string,Hymn_Structure_Module_Relation>
	 */
	protected function getModuleRelations( ?Hymn_Structure_Module $module ): array
	{
		$relations	= [];
		if( !$module )
			return $relations;
		foreach( $module->relations->needs as $relation )
			$relations[$relation->id]	= $relation;
		return $relations;
	}

	protected function createSqlManager(): Hymn_Module_SQL
	{
		return new Hymn_Module_SQL( $this->client );
	}

	/**
	 * @return array{checked:bool,installed:bool,version:?string}
	 */
	protected function getPackageState( string $packageId ): array
	{
		$config	= $this->client->getConfig();
		$path	= trim( $config->application->uri );
		if( '' === $path )
			$path	= (string) getcwd();
		$versionsFile	= rtrim( $path, '/' ).'/vendor/composer/InstalledVersions.php';
		if( !class_exists( \Composer\InstalledVersions::class, FALSE ) && file_exists( $versionsFile ) )
			include_once $versionsFile;
		if( !class_exists( \Composer\InstalledVersions::class, FALSE ) )
			return ['checked' => FALSE, 'installed' => FALSE, 'version' => NULL];
		if( !\Composer\InstalledVersions::isInstalled( $packageId ) )
			return ['checked' => TRUE, 'installed' => FALSE, 'version' => NULL];
		return [
			'checked'   => TRUE,
			'installed' => TRUE,
			'version'   => \Composer\InstalledVersions::getPrettyVersion( $packageId ),
		];
	}
}