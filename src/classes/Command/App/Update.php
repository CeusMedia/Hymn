<?php /** @noinspection PhpUnused */
declare(strict_types=1);

/**
 *	...
 *
 *	Copyright (c) 2014-2026 Christian Würker (ceusmedia.de)
 *
 *	This program is free software: you can redistribute it and/or modify
 *	it under the terms of the GNU General Public License as published by
 *	the Free Software Foundation, either version 3 of the License, or
 *	(at your option) any later version.
 *
 *	This program is distributed in the hope that it will be useful,
 *	but WITHOUT ANY WARRANTY; without even the implied warranty of
 *	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *	GNU General Public License for more details.
 *
 *	You should have received a copy of the GNU General Public License
 *	along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 *	@category		Tool
 *	@package		CeusMedia.Hymn.Command.App
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2014-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Hymn
 */
/**
 *	...
 *
 *	@category		Tool
 *	@package		CeusMedia.Hymn.Command.App
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2014-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Hymn
 *	@todo			code documentation
 *	@todo 			handle relations (new relations after update)
 */
class Hymn_Command_App_Update extends Hymn_Command_Abstract implements Hymn_Command_Interface
{
	protected string $installType	= "link";
	protected string $installMode	= "dev";

	/**
	 *	Execute this command.
	 *	Implements flags:
	 *	Missing flags: database-no, force, quiet, verbose
	 *	@todo		implement missing flags
	 *	@access		public
	 *	@return		void
	 */
	public function run(): void
	{
		$config				= $this->client->getConfig();											//  shortcut hymn config

		//  apply default install type and mode if not set in application hymn file
		if( isset( $config->application->installType ) )
			$this->installType	= $config->application->installType;
		if( isset( $config->application->installMode ) )
			$this->installMode	= $config->application->installMode;

		[$modulesToUpdate, $selectionBlockers]	= $this->getModulesToUpdate();
		$modulesToInstall	= $this->getModulesToInstall();
		$plan	= ( new Hymn_Module_UpdatePlan( $this->client, $this->getLibrary() ) )->build( $modulesToUpdate, $modulesToInstall );
		$plan['blockers']	= array_merge( $selectionBlockers, $plan['blockers'] );
		$format	= $this->client->arguments->getOption( 'format' );
		$yes	= (bool) $this->client->arguments->getOption( 'yes' );
		$canApply	= !$this->flags->dry && $yes && [] === $plan['blockers'] && [] !== $plan['modules'];
		if( 'json' === $format ){
			if( !$canApply ){
				$this->client->outJsonData( [
					'command'   => 'app-update',
					'success'   => [] === $plan['blockers'],
					'applied'   => FALSE,
					'execution' => [],
					'plan'      => $plan,
				] );
				return;
			}
		}
		else{
			$this->renderUpdatePlan( $plan );
			if( $this->flags->dry ){
				$this->out( 'Dry run: this plan is read-only.' );
				return;
			}
			if( [] !== $plan['blockers'] ){
				$this->out( 'Update cancelled because the plan contains blockers.' );
				return;
			}
			if( [] === $plan['modules'] )
				return;
			if( $this->flags->quiet && !$yes )
				return;
			if( !$yes && TRUE !== $this->ask( 'Apply this update plan?', 'bool', 'n' ) ){
				$this->out( 'Update cancelled.' );
				return;
			}
		}

		$execution	= array_merge(
			$this->updateOutdatedModules( $modulesToUpdate ),
			$this->installNewlyNeededModules()
		);
		if( 'json' === $format ){
			$summary	= self::summarizeExecutionResults( $execution );
			$this->client->outJsonData( [
				'command'   => 'app-update',
				'success'   => [] === $plan['blockers'] && $summary['success'],
				'applied'   => $summary['applied'],
				'execution' => $execution,
				'plan'      => $plan,
			] );
		}
	}

	/**
	 * @param list<array{id:string,action:string,success:bool,applied:bool,error:?string}> $results
	 * @return array{success:bool,applied:bool}
	 */
	public static function summarizeExecutionResults( array $results ): array
	{
		$failed	= array_filter( $results, static fn( array $result ): bool => !$result['success'] );
		$applied	= array_filter( $results, static fn( array $result ): bool => $result['applied'] );
		return [
			'success' => [] === $failed,
			'applied' => [] !== $applied,
		];
	}

	/**
	 *	Installs modules, which are needed after update of modules list in hymn file.
	 *	@return		list<array{id:string,action:string,success:bool,applied:bool,error:?string}>
	 */
	protected function installNewlyNeededModules(): array
	{
		$library	= $this->getLibrary();
		$config		= $this->client->getConfig();

		$activeSourceList	= $library->getActiveSources();
		$activeSourceIds	= array_keys( $activeSourceList );
		$listInstalled		= $library->listInstalledModules();

		$relation	= new Hymn_Module_Graph( $this->client, $library );
		$results	= [];
		foreach( $config->modules as $moduleId => $moduleConfig ){
			if( '' === $moduleId || str_starts_with( $moduleId, '@' ) )
				continue;
			$sourceId	= $this->detectModuleSource( $moduleId );
			$sourceId	= $this->client->getModuleInstallSource( $moduleId, $activeSourceIds, $sourceId );
			$module		= $library->getAvailableModule( $moduleId, $sourceId );
			if( !$module->isActive )
				continue;
			$relation->addModule( $module );
		}

		foreach( $relation->getModulesOrderedByDependency() as $module ){
			try{
				if( array_key_exists( $module->id, $listInstalled ) )
					continue;
				$this->client->getFramework()->checkModuleSupport( $module );
				$installType	= $this->client->getModuleInstallType( $module->id );
				if( !$this->flags->quiet )
					$this->out( vsprintf( "%sInstalling module '%s' (from %s) version %s as %s ...", [
						$this->flags->dry ? 'Dry: ' : '',
						$module->id,
						$module->sourceId,
						$module->version->current,
						$installType
					] ) );
				$installer	= new Hymn_Module_Installer( $this->client, $library );
				$success	= $installer->install( $module, $installType );
				$error		= $success ? NULL : 'Installer reported that the module was not installed.';
				if( NULL !== $error )
					$this->out( 'Error: '.$error.' ('.$module->id.').' );
				$results[]	= [
					'id'      => $module->id,
					'action'  => 'install',
					'success' => $success,
					'applied' => $success,
					'error'   => $error,
				];
			}
			catch( Exception $e ){
				$this->out( 'Error: '.$e->getMessage().'.' );				//  error, but continue, not exit
				$results[]	= [
					'id'      => $module->id,
					'action'  => 'install',
					'success' => FALSE,
					'applied' => FALSE,
					'error'   => $e->getMessage(),
				];
			}
		}
		return $results;
	}

	/**
	 * @return array{array<string,Hymn_Structure_Module>,list<string>}
	 */
	protected function getModulesToUpdate(): array
	{
		$library			= $this->getLibrary();
		$listInstalled		= $library->listInstalledModules();
		$outdatedModules	= $library->getOutdatedModules();
		$updates			= $outdatedModules;
		$moduleIds			= $this->client->arguments->getArguments();
		if( $moduleIds )
			$updates	= $this->getModulesToUpdateFromIdListAndKnownUpdateModules( $moduleIds, $listInstalled, $outdatedModules );

		$modules	= [];
		$blockers	= [];
		foreach( $updates as $update ){
			$module	= $library->getAvailableModule( $update->id, $update->source, FALSE );
			if( !$module ){
				$blockers[]	= 'Module '.$update->id.' is no longer available from source '.$update->source.'.';
				continue;
			}
			$modules[$module->id]	= $module;
		}
		return [$modules, $blockers];
	}

	/**
	 * @return array<string,Hymn_Structure_Module>
	 */
	protected function getModulesToInstall(): array
	{
		$library			= $this->getLibrary();
		$config				= $this->client->getConfig();
		$activeSourceIds	= array_keys( $library->getActiveSources() );
		$listInstalled		= $library->listInstalledModules();
		$relation			= new Hymn_Module_Graph( $this->client, $library );
		foreach( $config->modules as $moduleId => $moduleConfig ){
			if( '' === $moduleId || str_starts_with( $moduleId, '@' ) )
				continue;
			$sourceId	= $this->detectModuleSource( $moduleId );
			$sourceId	= $this->client->getModuleInstallSource( $moduleId, $activeSourceIds, $sourceId );
			$module		= $library->getAvailableModule( $moduleId, $sourceId );
			if( !$module->isActive )
				continue;
			$relation->addModule( $module );
		}

		$modules	= [];
		foreach( $relation->getModulesOrderedByDependency() as $module )
			if( !array_key_exists( $module->id, $listInstalled ) )
				$modules[$module->id]	= $module;
		return $modules;
	}

	/**
	 * @param array<string,Hymn_Structure_Module> $modulesToUpdate
	 * @return list<array{id:string,action:string,success:bool,applied:bool,error:?string}>
	 */
	protected function updateOutdatedModules( array $modulesToUpdate ): array
	{
		$library	= $this->getLibrary();
		$updater	= new Hymn_Module_Updater( $this->client, $library );
		$results	= [];
		foreach( $modulesToUpdate as $module ){
			try{
				$this->client->getFramework()->checkModuleSupport( $module );
			}
			catch( Exception $e ){
				$this->out( 'Error: '.$e->getMessage().'.' );					//  error, but continue, not exit
				$results[]	= [
					'id'      => $module->id,
					'action'  => 'update',
					'success' => FALSE,
					'applied' => FALSE,
					'error'   => $e->getMessage(),
				];
				continue;
			}
			try{
				$installedModule	= $library->readInstalledModule( $module->id );
				$installType		= $this->client->getModuleInstallType( $module->id, $this->installType );
				$message			= vsprintf( 'Updating module "%s" from %s to %s as %s ...', [
					$module->id,
					$installedModule->version->current,
					$module->version->current,
					$installType
				] );
				$this->out( $message );
				$success	= $updater->update( $module, $installType );
				$error		= $success ? NULL : 'Updater reported that the module was not updated.';
				if( NULL !== $error )
					$this->out( 'Error: '.$error.' ('.$module->id.').' );
				$results[]	= [
					'id'      => $module->id,
					'action'  => 'update',
					'success' => $success,
					'applied' => $success,
					'error'   => $error,
				];
			}
			catch( Exception $e ){
				$this->out( 'Error: '.$e->getMessage().'.' );
				$results[]	= [
					'id'      => $module->id,
					'action'  => 'update',
					'success' => FALSE,
					'applied' => FALSE,
					'error'   => $e->getMessage(),
				];
			}
		}
		return $results;
	}

	/**
	 * @param array{modules:list<array<string,scalar|array|null>>,blockers:list<string>} $plan
	 */
	protected function renderUpdatePlan( array $plan ): void
	{
			$this->out( 'Update plan:' );
		if( [] === $plan['modules'] )
			$this->out( '- No module updates or installations are needed.' );
		foreach( $plan['modules'] as $module ){
			$this->out( sprintf( '- %s %s (%s → %s; source: %s)',
				ucfirst( $module['action'] ),
				$module['id'],
				$module['installed'] ?? 'not installed',
				$module['available'],
				$module['source'] ?? '-'
			) );
			foreach( ['added' => '+', 'replaced' => '~', 'removed' => '-'] as $kind => $marker ){
				$paths	= $module['files'][$kind];
				$this->out( sprintf( '  Files %s: %d', $kind, count( $paths ) ) );
				foreach( $paths as $path )
					$this->out( '    '.$marker.' '.$path );
			}
			foreach( $module['configuration'] as $change )
				$this->out( sprintf( '  Config %s: %s (%s)', $change['status'], $change['key'], $change['type'] ) );
			foreach( $module['dependencies'] as $dependency )
				$this->out( sprintf( '  Dependency %s %s (%s; required: %s; installed: %s; available: %s)',
					$dependency['action'],
					$dependency['id'],
					$dependency['type'],
					$dependency['required'],
					$dependency['installed'] ?? '-',
					$dependency['available'] ?? '-'
				) );
			foreach( $module['sql'] as $script )
				$this->out( sprintf( '  SQL %s %s (%s)%s', $script['event'], $script['version'], $script['driver'], isset( $script['module'] ) ? ' for '.$script['module'] : '' ) );
		}
		foreach( $plan['blockers'] as $blocker )
			$this->out( 'Blocker: '.$blocker );
	}

	protected function getModulesToUpdateFromIdListAndKnownUpdateModules( array $moduleIds, array $installedModules, array $outdatedModules ): array
	{
		$outdatedModuleIds	= array_keys( $outdatedModules );
		$moduleIds	= $this->realizeWildcardedModuleIds( $moduleIds, $outdatedModuleIds );		//  replace wildcarded modules

		$modulesToUpdate	= [];																//  start with empty list again
		foreach( $moduleIds as $moduleId ){														//  iterate given modules
			if( !array_key_exists( $moduleId, $installedModules ) )								//  module is not installed, no update
				$this->out( sprintf(
					"Module '%s' is not installed and cannot be updated",
					$moduleId
				) );
			else if( !array_key_exists( $moduleId, $outdatedModules ) ){						//  module is not outdated, no update
				if( $this->flags->force ){
					$installedModule	= $installedModules[$moduleId];
					$modulesToUpdate[$moduleId]	= (object) [
						'id'		=> $installedModule->id,
						'installed'	=> $installedModule->version->current,
						'available'	=> $installedModule->version->current,
						'source'	=> $installedModule->install->source,
					];
				}
				else{
					$this->out( sprintf(
						"Module '%s' is not outdated and cannot be updated",
						$moduleId
					) );
				}
			}
			else																				//  module is updatable
				$modulesToUpdate[$moduleId]	= $outdatedModules[$moduleId];						//  note module by copy from outdated modules
		}
		return $modulesToUpdate;
	}
}
