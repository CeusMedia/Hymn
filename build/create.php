<?php
/*  --  REQUIREMENTS  --  */
require_once __DIR__.'/../src/classes/Tool/Test.php';
require_once __DIR__.'/../src/classes/Client.php';

/*  --  ARGUMENTS  --  */
$modes		= ['prod', 'dev'];

$options	= array_merge( [
	'mode'		=> 'prod',
	'php'		=> '/usr/bin/env php',
], getopt( "", preg_split( '/\|/', 'mode:|locale:|php:' ) ) );
$options['mode']	= in_array( $options['mode'], $modes ) ? $options['mode'] : $modes[0];

//  Plesk: absolute path of specific version
//$options['php']		= '/opt/plesk/php/8.1/bin/php';


print('Mode: '.$options['mode'].PHP_EOL);
print('PHP:  '.$options['php'].PHP_EOL);
//print('Term: '.getEnv( 'TERM' ).PHP_EOL);

/*  --  SETUP  --  */
$output			= shell_exec( 'tput cols -T xterm-256color' );
$cols			= is_string( $output ) && is_numeric( trim( $output ) ) ? (int) trim( $output ) : 0;
$cols			= $cols ? min( $cols, 200 ) : 80;
$rootPath		= dirname( __DIR__ );
$pharFileName	= 'hymn.phar';
$pharFilePath	= $rootPath.'/'.$pharFileName;
$mainFileName	= 'hymn.php';
$stubFileName	= __DIR__.'/'.'stub.php';
$filesToAdd		= [];
$pathsToAdd		= ['locales', 'templates'];

foreach( $pathsToAdd as $pathToAdd ){
	$directory	= new RecursiveDirectoryIterator( $rootPath."/src/".$pathToAdd, RecursiveDirectoryIterator::SKIP_DOTS );
	$iterator	= new RecursiveIteratorIterator( $directory, RecursiveIteratorIterator::CHILD_FIRST );
	$pattern	= '/^'.preg_quote( $rootPath."/src/", '/' ).'/';
	foreach( $iterator as $entry )
		if( !$entry->isDir() )
			$filesToAdd[]	= preg_replace( $pattern, '', $entry->getPathname() );
}

/*  --  CREATION  --  */
$pharFlags	= FilesystemIterator::CURRENT_AS_FILEINFO | FilesystemIterator::KEY_AS_FILENAME;
$archive	= new Phar( $pharFilePath, $pharFlags, $pharFileName );
$stub		= $options['mode'] === 'prod' ? php_strip_whitespace( $stubFileName ) : file_get_contents( $stubFileName );
$stub		= strtr( $stub, ['[pharFileName]' => $pharFileName, '[mainFileName]' => $mainFileName] );

$archive->startBuffering();
$archive->setStub( "#!".trim( $options['php'] ).PHP_EOL.$stub );
$archive->addFromString( $mainFileName, file_get_contents( __DIR__.'/'.$mainFileName ) );
foreach( $filesToAdd as $item )
	$archive->addFile( $rootPath.'/src/'.$item, $item );

file_put_contents( $rootPath."/build/.mode", $options['mode'] );
file_put_contents( $rootPath."/build/.php", $options['php'] );
Hymn_Client::$phpPath	= $options['php'];

$buildClassesPath	= $rootPath.'/build/classes';
if( is_dir( $buildClassesPath ) )
	shell_exec( 'rm -rf '.escapeshellarg( $buildClassesPath ) );
shell_exec( 'cp -r '.escapeshellarg( $rootPath.'/src/classes' ).' '.escapeshellarg( $rootPath.'/build/' ) );

$directory	= new RecursiveDirectoryIterator( $rootPath."/build/classes", RecursiveDirectoryIterator::SKIP_DOTS );
$iterator	= new RecursiveIteratorIterator( $directory, RecursiveIteratorIterator::CHILD_FIRST );
$nrFiles	= 0;
foreach( $iterator as $entry )
	if( !$entry->isDir() )
		$nrFiles++;

$count	= 0;
foreach( $iterator as $entry ){
	if( !$entry->isDir() ){
		$count++;
		$filePath	= $entry->getPathname();
		$message	= vsprintf( "\r".'[%4$s%%] %1$s', [
			str_replace( $rootPath.'/build/', 'src/', $filePath ),
			$count,
			$nrFiles,
			str_pad( ceil( $count / $nrFiles * 100 ), 3, ' ', STR_PAD_LEFT ),
		] );
		print( str_pad( $message, $cols - 2, ' ' ) );
		if( str_ends_with( $filePath, '.php' ) ){
			$syntax	= Hymn_Tool_Test::staticCheckPhpFileSyntax( $filePath );
			if( !$syntax->valid ){
				$message	= str_replace( $rootPath.'/build/', 'src/', $syntax->message );
				print( "\r".str_pad( 'FAIL: '.$message, $cols - 2, ' ' ).PHP_EOL );
				exit( 1 );
			}
		}
		if( $options['mode'] !== 'dev' )
			file_put_contents( $filePath, trim( php_strip_whitespace( $filePath ) ) );
	}
}
print( "\r".str_repeat( ' ', $cols - 2 )."\r" );

$archive->buildFromDirectory( $rootPath.'/build/classes/', '$(.*)\.php$' );
$archive->addFile( $rootPath.'/CHANGELOG.md', '.changelog' );
//$archive->addFile( $rootPath.'/src/classes/Structure/Module.xsd', 'Module.xsd' );
$archive->addFromString( 'module-1.0.0.xsd', getModuleSchema( $rootPath.'/src/classes/Structure/Module.xsd' ) );
$archive->addFile( $rootPath.'/src/baseArgumentOptions.json', 'baseArgumentOptions.json' );
$archive->addFile( $rootPath.'/build/.mode', '.mode' );
$archive->addFile( $rootPath.'/build/.php', '.php' );
if( $options['mode'] !== 'dev' )
	$archive->compressFiles( Phar::GZ );
$archive->stopBuffering();
shell_exec( 'rm -rf '.escapeshellarg( $buildClassesPath ) );
require_once __DIR__.'/../src/classes/Client.php';
print( vsprintf( 'Done building version %3$s-%4$s into %1$s (%2$s).'.PHP_EOL, [
	$pharFileName,
	round( filesize( $pharFilePath ) / 1024, 1 ).'kB',
	Hymn_Client::$version,
	$options['mode'],
] ) );

/**
 *	Returns XML schema of module definitions: latest from schema server, or local copy, if download fails.
 *	The schema is checked to be valid XML schema, so no broken or empty schema gets into the PHAR file.
 *	@param		string		$localFile		Local copy of schema
 *	@return		string
 */
function getModuleSchema( string $localFile ): string
{
	$url		= 'https://schema.ceusmedia.de/hydrogen/module-1.0.0.xsd';
	$context	= stream_context_create( ['http' => ['timeout' => 10]] );
	$schema		= @file_get_contents( $url, FALSE, $context );
	if( FALSE !== $schema && isModuleSchema( $schema ) )
		return $schema;
	print( 'Warning: Download of module schema failed, using local copy '.basename( $localFile ).PHP_EOL );
	$schema		= (string) file_get_contents( $localFile );
	if( !isModuleSchema( $schema ) )
		throw new RuntimeException( 'Local module schema '.$localFile.' is invalid' );
	return $schema;
}

function isModuleSchema( string $content ): bool
{
	$document	= new DOMDocument();
	if( '' === trim( $content ) || !@$document->loadXML( $content ) )
		return FALSE;
	return 'schema' === $document->documentElement?->localName
		&& 'http://www.w3.org/2001/XMLSchema' === $document->documentElement->namespaceURI;
}
