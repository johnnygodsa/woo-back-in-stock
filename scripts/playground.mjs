// Runs the plugin in WordPress Playground: `serve` for a local demo, `test` for the suite.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const CLI = '@wp-playground/cli@3.1.20';
const root = resolve( fileURLToPath( new URL( '..', import.meta.url ) ) );
const [ mode = 'serve', ...rest ] = process.argv.slice( 2 );
const args = Object.fromEntries( rest.map( ( arg ) => arg.replace( /^--/, '' ).split( '=' ) ) );
const php = args.php ?? '8.3';
const wp = args.wp ?? 'latest';
const out = mkdtempSync( join( tmpdir(), 'wbis-' ) );

const blueprint = JSON.parse( readFileSync( join( root, 'blueprint.json' ), 'utf8' ) );
blueprint.preferredVersions = { php, wp };
const [ woocommerce, , seed ] = blueprint.steps;
if ( args.wc ) {
	woocommerce.pluginData = { resource: 'url', url: `https://downloads.wordpress.org/plugin/woocommerce.${ args.wc }.zip` };
}
const activate = { step: 'activatePlugin', pluginPath: 'woo-back-in-stock/woo-back-in-stock.php' };
const tests = { step: 'runPHP', code: "<?php require '/wordpress/wp-content/plugins/woo-back-in-stock/tests/run.php';" };
blueprint.steps = [ woocommerce, activate, mode === 'test' ? tests : seed ];
const blueprintPath = join( out, 'blueprint.json' );
writeFileSync( blueprintPath, JSON.stringify( blueprint ) );

const command = [
	'npx', '-y', CLI,
	mode === 'test' ? 'run-blueprint' : 'server',
	`--blueprint=${ blueprintPath }`,
	`--php=${ php }`,
	`--wp=${ wp }`,
	'--mount-dir', root, '/wordpress/wp-content/plugins/woo-back-in-stock',
	'--mount-dir', out, '/wbis-out',
	...( mode === 'test' ? [] : [ `--port=${ args.port ?? 9400 }`, '--login' ] ),
];
const child = spawn( command.map( ( part ) => ( part.includes( ' ' ) || part.includes( '\\' ) ? `"${ part }"` : part ) ).join( ' ' ), {
	shell: true,
	stdio: 'inherit',
	env: { ...process.env, NODE_OPTIONS: `--require "${ join( root, 'scripts', 'loopback.cjs' ).replaceAll( '\\', '/' ) }"` },
} );

child.on( 'exit', ( code ) => {
	const report = join( out, 'report.txt' );
	const text = existsSync( report ) ? readFileSync( report, 'utf8' ) : '';
	if ( mode === 'test' ) {
		console.log( `\n${ text || 'No test report was written.' }` );
	}
	rmSync( out, { recursive: true, force: true } );
	process.exit( mode === 'test' && ! /\n0 failed/.test( text ) ? 1 : code ?? 0 );
} );
