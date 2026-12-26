# Change Log

## v1.1.2
- Add doctor command for runtime, project paths, database and optional tool checks.
- Report the declared application environment and add opt-in security checks for sensitive file permissions and live installations.
- Add app-update plans for module, dependency, file, configuration and SQL changes, with confirmation and JSON output.
- Back up managed files and module settings before updates and restore them when an update fails; retain database dumps for manual recovery.
- Add JSON results for app-status and per-module app-update execution status and errors.
- Read module <source> entries and restore the default framework constraint when frameworks are omitted.
- Parse boolean module XML attributes strictly; only true, yes, on and 1 are treated as true.
- Fix PHP 8.5 deprecations and temporary MySQL options-file cleanup warnings.

## v1.1.1
- 1.0.3: Improve exception handling on module indexing / reading.
- 1.0.3: Allow module config value on/off as boolean.
- 1.0.3: Show why a modules is installed in module info.
- 1.0.3: On app-graph, create SVG next to PNG and graph file.
- 1.0.3: Add command app-module-config-uncache.
- 1.0.3: Add command app-module-config-validate.

## v1.1.0
- 1.0.2: Fix structure migration bug in module update.
- 1.0.2: Add log output of updatable modules.
- 1.0.2: Module relation type is now integer.
- 1.0.2: Fix installation to theme source.Add graph structure for module relations.
- Add graph structure for module relations.

## v1.0.5
- Add full-featured semantic versioning support.
- Check related (composer) packages on install and update.
- Add new commands module-install and module-update.
- Fix version constraints: caret and tilde like Composer, support wildcards, ranges, AND/OR.
- Fix package check: check all needed packages, support constraint appended to package name.
- Find Composer of app by application URI.
- Fix updater uninstalling wrong module on changed relations.
- Fix config values on module update, read as true before.
- Prefer latest.sql on database-load.
- Allow numbers in Hymn file and null values in config.ini.
- Fix crashes of commands on missing arguments.
- Fix database access configured by module, eg. Resource_Database.
- Fix yes/no questions and endless questions on end of input.
- Support option --interactive=no for all questions.
- Fix self-update: replace running file safely, check download, allow tags and branches.
- Fix database-keep: crash on rules, weekly rule, exit code; add --weekly to help.
- Fix database-clear and database-dump matching tables of other prefixes, like app2_ for app_.
- Fix database-load and module updates ignoring SQL errors.
- Fix MySQL passwords with special characters and removal of temporary options file.
- Fix sub commands of app-info -v and silent exit on invalid options.
- Command module-install installs needed modules, too.
- Fix module-update for modules not available in source anymore.
- Fix source of module set in Hymn file (sourceId) being ignored, support older key source.
- Support install type per module in Hymn file.
- Fix saving Hymn file dropping paths and unknown sections.
- Fix app-install adding Resource_Database without configured database.
- Support combined short flags, like -dv, and match flags completely.
- Update help: add missing commands and options, fix English and German intro.
- Add clearing of logs to app-clear, use configured paths for locks and logs.
- Fix database-dump: portable table prefix placeholder, create missing folder, folder without slash.
- Fix database-test and other database commands reporting connection errors.
- Refuse module file paths outside of module and app folder, create no folders on dry runs.
- Build: quote paths, check downloaded module schema, use local copy without network.
- Fix default source if first source is inactive.
- Make nullable parameters explicit, avoiding deprecation warnings on PHP 8.4.
- Remove unused module reader, source index loading modes and read mode.
- Add documentation (MkDocs) with command reference.

## v1.0.4
- Integrate updates from 1.1.0.
- Command app-stamp-dump supports target file or path.

## v1.0.3
- Improve exception handling on module indexing / reading.
- Allow module config value on/off as boolean.
- Show why a modules is installed in module info.
- On app-graph, create SVG next to PNG and graph file.
- Add command app-module-config-uncache.
- Add command app-module-config-validate.

## v1.0.2
- Fix structure migration bug in module update.
- Add log output of updatable modules.
- Module relation type is now integer.
- Fix installation to theme source.

## v1.0.1
- Move tool config files to own folder.
- Add and use module structure objects.
- Add structures for source and stamp.
- Improve hook management.
- Reach PHPStan level 6.
- Work towards PHPStan level 7.
- Root path within PHAR is now a static property of client.
- Fix for PHP 8.3.
- Move tool config files to own folder.
- Update composer script for PHPStan.
- Cleanup.

## v1.0.0
- Migration to PHP 8
	- Upgrade code for PHP 8
	- Strictly typed parameters and return values
	- Refactored to use new language features
	- Support configurable PHP binary path in build process
	- Improved code strictness (typed parameters and return values)
	- Reach PHPStan level 2, 3, 4 & 5 for PHP 8.1
- Handle hymn file data as object:
	- Add Hymn_Tool_ConfigFile as file parser (reader) and serializer (writer)
	- Refactored all read/write operations in commands
	- Add config structure data classes:
		- Add Hymn_Structure_Config* as data object for parsed file
		- Rewritten commands to read and write configuration
		- Rewritten handling of default database configuration 
		- Extracted default paths to Hymn_Structure_Config_Paths
- Core, commands and build:
	- Refactor module reader to prepare merge with framework data structure
	- Allow force on app-base-config-set
	- Use new exception trace view on error in verbose mode.
	- Cleanup
- Minor updates:
	- Add badges
	- Update copyright.
	- Renamed internally used 'shelf/shelves' to 'source/sources'.
	- Fixed typos
	- Improved code documentation

## v0.9.11
- New command: app-base-config-list
- New command: database-console
- New Hymn modes on build and run
	- Flags: dev, prod, default: prod
- Deny commands in production mode:
	- app-uninstall
	- database-clear
	- database-config
	- database-console
	- database-keep
	- database-load
- Command version shows more on verbose mode
- New CLI tool for rendering tables
- PHAR compression of on dev mode
- Going for PHPStan level 2
- New command: changelog
- Add badges in readme

## v0.9.9.6
- Allow to skip database tables on dump by module config. 

## v0.9.9.5
- Apply defined module sources from hymn file on install.
- Add command init-makefile.
- Update make file template.
- Update PHPUnit and PHPStan.
- Ease framework support handling.
- Move prefix argument to command.

## v0.9.9.4
- Core:
	- Update module reader on frameworks and hooks.
	- Extend module source folder handling by source cache support.
	- Support module source index "JSON" to boost performance.
	- Support module source index "serial" to maximize performance.
- Commands:
	- Allow to create a Git ignore file on init.
	- Disable foreign key checks on database-clear.
	- Update app-move to fix module sources in hymn file.
	- Improve app-move in dry mode.
- Quality
	- Improve syntax test and verbosity.
	- Refactor client and provide memory usage tracking.
	- Add PHPStan and reach level 1.

## v0.9.9.3
- Fix dry mode app-move.
- Support deprecation of modules and rank deprecated modules lower during installations.
- Keep order of sources on loading up.
- Fix bug in PHP 8.
- Update code doc to 2021.
- Extract client configuration handling from client class.

## v0.9.9.2
- Support relations to composer packages.
- Prepare support for versioned relations.

## v0.9.9.1
- Dump app stamps as pretty JSON.
- Extend module info relations by neededBy.
- Extend modules-search verbosity.
- Extend module info relations by requiredBy.
- Create modules graph from installed modules (instead of configured modules).
- Remove deprecated classes and methods.

## v0.9.9.0
- Support self upgrade/downgrade to given version.
- Add hymn as binary in package definition.
- Fix bug in list of installed modules: shelf ID is ignored.
- Fix bug in module installer.

## v0.9.8.9
- Split module library for available and installed modules.
- Extract output methods from client to own tool class.
- Add new command database-keep to remove outdated database dumps.
- Remove symlinks on module uninstall even if target is not existing anymore.

## v0.9.8.8
- Support command specific argument options.
- Add shortcut to client output methods in all command classes (via abstract command class).
- Add new command app-clear to remove module cache, job locks and logs.
	- defines new argument option as "--age=MINUTES"
	- removes module config cache
	- removes job locks
	- removes logs (not yet implemented)

## v0.9.8.7
- Finish support of linked database resource modules in hymn file.
- Restructure CLI classes and MySQL file handling.
- Extract finding latest stamp or database file to own tool class.

## v0.9.8.6
- Extend module-info by related modules (in verbose mode).
- On module update remove modules which are not needed anymore.
- Support PHP <7.
- Add new command modules-unneeded to list modules not needed by other modules.
- Add command app-stamp-info and extract module info class from command module-info.
- Add new command stamp-diff to compare stamp against available modules.

## v0.9.8.5
- Fix bug in semantic versioning.
- Update bootstrap for PHPUnit.
- Fix bug in command for module info.
- Detect installed framework version and support module framework attribute.
- Updated make file template.
- Add option to disable interactive mode.
- Support ambiguous modules in different sources and extend module info command by verbosity.
- Details:
	- add support for sematic versioning
		- new class Hymn_Tool_Semver
		- supports version operator prefixes
		- supported operator prefixes: <,>,<>,<=,>=,!=,==,=,^
		- example: =>1.2 (same as ^1.2)
		- not supported yet: wildcards (*,?) and operator suffixes
	- add module config attribute to note supported frameworks and versions
		- attribute of XML node "module" named "frameworks"
		- format: Framework@version or Framwork1@version|Framework2@version
		- allows several frameworks, separated by colon
		- supports semantic versioning
		- defaults to: Hydrogen@<0.9
		- supported frameworks will be displayed by command module-info
	- add detection of installed Hydrogen framework
		- new class Hymn_Tool_Framework
		- available by client->getFramework()
		- lazy loading: create framework object on first call
		- has method checkModuleSupport
			- checks module framework version against installed framework version
			- will respond with exceptions if mismatch or framework config error
			- can be used by commands by try/catch
		- detected framework will be display by command app-info in verbose mode
	- add check if module supports current framework
		- compares module framework support against installed framework version
		- applies on module installation and update
		- applies only if framework could been detected
