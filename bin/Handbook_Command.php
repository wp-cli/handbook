<?php
/**
 * WP-CLI commands to generate docs from the codebase.
 */

namespace WP_CLI\Handbook;

use Mustache\Engine as Mustache_Engine;
use WP_CLI;
use WP_CLI\Utils;


/**
 * @when before_wp_load
 *
 * @phpstan-type ParsedPhpDoc array{description: string, short_description?: string, long_description?: string, behat_step?: string, parameters: array<string, array<int, array<int, string>>>}
 * @phpstan-type ApiRepresentation array{phpdoc: ParsedPhpDoc, type: string, signature: string, short_name: string, full_name: string, class: string, api_slug?: string}
 * @phpstan-type CommandDump array{name: string, description: string, longdesc: string, hook: string|false, alias?: string, synopsis?: string, subcommands?: list<array<string, mixed>>}
 * @phpstan-type ParamSpec array{runtime: string|bool, desc?: string, deprecated?: string|bool}
 */
class Handbook_Command {
	/**
	 * Sentence used to flag commands missing from the latest stable release.
	 *
	 * Also used to detect such commands when generating the commands manifest.
	 */
	const UNRELEASED_COMMAND_NOTE = 'This command is not part of a stable WP-CLI release yet.';

	/**
	 * Commands that are not bundled with WP-CLI, but documented in the handbook.
	 */
	const NON_BUNDLED_COMMANDS = [ 'admin', 'find', 'profile', 'dist-archive' ];

	/**
	 * Commands that are not documented in the handbook.
	 */
	const IGNORED_COMMANDS = [ 'website', 'handbook' ];

	/**
	 * Version of the latest stable WP-CLI release, if a stable Phar was given.
	 *
	 * @var string|null
	 */
	private static $stable_version = null;

	/**
	 * Commands available in the latest stable release, mapped to their options.
	 *
	 * `generic` is true if the command accepts arbitrary options, e.g. `[--<field>=<value>]`.
	 *
	 * @var array<string, array{options: string[], generic: bool}>|null
	 */
	private static $stable_commands = null;

	/**
	 * Releases in which commands and options first appeared, as stored in `bin/command-history.json`.
	 *
	 * `baseline` is the oldest recorded release. Anything available in it may be older.
	 *
	 * @var array{baseline: string|null, commands: array<string, array{since: string, generic: bool, options: array<string, string>}>}|null
	 */
	private static $command_history = null;

	/**
	 * @return string
	 */
	protected static function get_handbook_path() {
		return dirname( __DIR__ );
	}

	/**
	 * Regenerates all doc pages.
	 *
	 * ## OPTIONS
	 *
	 * [--verbose]
	 * : If set will list command pages as they are generated.
	 *
	 * [--stable-phar=<path>]
	 * : Path to the latest stable WP-CLI Phar. If set, commands and options missing from it are flagged as unreleased.
	 *
	 * @subcommand gen-all
	 *
	 * @param string[] $args                       Positional arguments. Unused.
	 * @param array{verbose?: bool, stable-phar?: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function gen_all( $args, $assoc_args ) {
		// Warn if not invoked with null WP_CLI_CONFIG_PATH.
		if ( '/dev/null' !== getenv( 'WP_CLI_CONFIG_PATH' ) ) {
			WP_CLI::warning( "Should be invoked on the target WP-CLI with 'WP_CLI_CONFIG_PATH=/dev/null'." );
		}

		self::gen_api_docs();
		self::gen_behat_docs();
		self::gen_commands( $args, $assoc_args );
		self::gen_commands_manifest();
		self::gen_hb_manifest();
		WP_CLI::success( 'Generated all doc pages.' );
	}

	private function prepare_api_slug( string $full_name ): string {
		$replacements = [
			'\\w+' => '',
			'\\s'  => '',
			'\\d'  => '',
			'a-z'  => '',
			's?'   => '',
			'::'   => '-',
			'_'    => '-',
			'\\'   => '-',
			' '    => '-',
			'.'    => '-',
			'|'    => '-',
		];
		$full_name    = strtolower( str_replace( array_keys( $replacements ), array_values( $replacements ), $full_name ) );
		$full_name    = (string) preg_replace( '/[^a-zA-Z0-9-]/', '', $full_name );
		$full_name    = (string) preg_replace( '/-+/', '-', $full_name );
		$full_name    = trim( $full_name, '-' );
		return $full_name;
	}

	/**
	 * Generates internal API doc pages.
	 *
	 * @subcommand gen-api-docs
	 *
	 * @return void
	 */
	public function gen_api_docs() {
		$apis = $this->get_internal_apis();

		$categories = [
			'Registration' => [],
			'Output'       => [],
			'Input'        => [],
			'Execution'    => [],
			'System'       => [],
			'Misc'         => [],
		];

		foreach ( $apis as $api ) {

			$api['api_slug'] = $this->prepare_api_slug( $api['full_name'] );

			if ( ! empty( $api['phpdoc']['parameters']['category'][0][0] )
				&& isset( $categories[ $api['phpdoc']['parameters']['category'][0][0] ] ) ) {
				$categories[ $api['phpdoc']['parameters']['category'][0][0] ][] = $api;
			} else {
				$categories['Misc'][] = $api;
			}
		}
		$out = <<<'EOT'
# Internal API

WP-CLI includes a number of utilities which are considered stable and meant to be used by commands.

This also means functions and methods not listed here are considered part of the private API. They may change or disappear at any time.

*Internal API documentation is generated from the WP-CLI codebase on every release. To suggest improvements, please submit a pull request.*

***

EOT;

		self::empty_dir( self::get_handbook_path() . '/references/internal-api/' );

		foreach ( $categories as $name => $apis ) {
			$out .= '## ' . $name . PHP_EOL . PHP_EOL;
			$out .= self::render( 'internal-api-list.mustache', [ 'apis' => $apis ] );
			foreach ( $apis as $i => $api ) {
				$api['category']             = $name;
				$api['related']              = $apis;
				$api['phpdoc']['parameters'] = array_map(
					function ( $parameter ) {
						foreach ( $parameter as $key => $values ) {
							if ( isset( $values[2] ) ) {
								$values[2]         = str_replace( array( PHP_EOL ), array( '<br />' ), $values[2] );
								$parameter[ $key ] = $values;
							}
						}
						return $parameter;
					},
					$api['phpdoc']['parameters']
				);
				unset( $api['related'][ $i ] );
				$api['related']     = array_values( $api['related'] );
				$api['has_related'] = ! empty( $api['related'] );

				$api_doc = self::render( 'internal-api.mustache', $api );
				$path    = self::get_handbook_path() . "/references/internal-api/{$api['api_slug']}.md";
				if ( ! is_dir( dirname( $path ) ) ) {
					mkdir( dirname( $path ) );
				}
				file_put_contents( $path, $api_doc );
			}
			$out .= PHP_EOL . PHP_EOL;
		}

		file_put_contents( self::get_handbook_path() . '/references/internal-api.md', $out );
		WP_CLI::success( 'Generated internal-api/' );
	}

	/**
	 * Generates Behat steps doc pages.
	 *
	 * @subcommand gen-behat-docs
	 *
	 * @return void
	 */
	public function gen_behat_docs() {
		$apis = $this->get_behat_steps();

		$categories = [
			'Given' => [],
			'When'  => [],
			'Then'  => [],
		];

		foreach ( $apis as $api ) {

			$api['api_slug'] = $this->prepare_api_slug( $api['full_name'] );

			if ( isset( $api['phpdoc']['parameters']['Given'] ) ) {
				$categories['Given'][] = $api;
			} elseif ( isset( $api['phpdoc']['parameters']['When'] ) ) {
				$categories['When'][] = $api;
			} elseif ( isset( $api['phpdoc']['parameters']['Then'] ) ) {
				$categories['Then'][] = $api;
			}
		}
		$out = <<<'EOT'
# Behat Steps

WP-CLI makes use of a Behat-based testing framework and provides a set of custom step definitions to write feature tests.

*Behat steps documentation is generated from the WP-CLI codebase on every release. To suggest improvements, please submit a pull request.*

***

EOT;

		self::empty_dir( self::get_handbook_path() . '/references/behat-steps/' );

		foreach ( $categories as $name => $apis ) {
			$out .= '## ' . $name . PHP_EOL . PHP_EOL;
			$out .= self::render( 'behat-steps-list.mustache', [ 'apis' => $apis ] );
			foreach ( $apis as $i => $api ) {
				$api['category']             = $name;
				$api['related']              = $apis;
				$api['phpdoc']['parameters'] = array_map(
					function ( $parameter ) {
						foreach ( $parameter as $key => $values ) {
							if ( isset( $values[2] ) ) {
								$values[2]         = str_replace( array( PHP_EOL ), array( '<br />' ), $values[2] );
								$parameter[ $key ] = $values;
							}
						}
						return $parameter;
					},
					$api['phpdoc']['parameters']
				);
				unset( $api['related'][ $i ] );
				$api['related']     = array_values( $api['related'] );
				$api['has_related'] = ! empty( $api['related'] );

				$api_doc = self::render( 'behat-steps.mustache', $api );
				$path    = self::get_handbook_path() . "/references/behat-steps/{$api['api_slug']}.md";
				if ( ! is_dir( dirname( $path ) ) ) {
					mkdir( dirname( $path ) );
				}
				file_put_contents( $path, $api_doc );
			}
			$out .= PHP_EOL . PHP_EOL;
		}

		file_put_contents( self::get_handbook_path() . '/references/behat-steps.md', $out );
		WP_CLI::success( 'Generated behat-steps/' );
	}

	/**
	 * Generates all command pages.
	 *
	 * ## OPTIONS
	 *
	 * [--verbose]
	 * : If set will list command pages as they are generated.
	 *
	 * [--stable-phar=<path>]
	 * : Path to the latest stable WP-CLI Phar. If set, commands and options missing from it are flagged as unreleased.
	 *
	 * @subcommand gen-commands
	 *
	 * @param string[] $args Positional arguments. Unused.
	 * @param array{verbose?: bool, stable-phar?: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function gen_commands( $args, $assoc_args ) {
		// Check invoked with packages directory set to `bin/packages'.
		$packages_dir = getenv( 'WP_CLI_PACKAGES_DIR' );
		if ( false === $packages_dir || ! preg_match( '/bin\/packages\/?$/', $packages_dir ) ) {
			WP_CLI::error( "Needs to be invoked on the target WP-CLI with 'WP_CLI_PACKAGES_DIR=bin/packages'." );
		}

		// Check non-bundled commands installed.
		$runner                    = WP_CLI::get_runner();
		$have_nonbundled_installed = true;
		foreach ( self::NON_BUNDLED_COMMANDS as $cmd ) {
			$have_nonbundled_installed = $have_nonbundled_installed && is_array( $runner->find_command_to_run( [ $cmd ] ) );
		}
		if ( ! $have_nonbundled_installed ) {
			WP_CLI::error( sprintf( "Install non-bundled packages by running '%s' first.", 'bin/install_packages.sh' ) );
		}

		$command_history       = self::load_command_history();
		self::$command_history = $command_history;

		$stable_phar = Utils\get_flag_value( $assoc_args, 'stable-phar' );
		if ( $stable_phar ) {
			self::load_stable_reference( $stable_phar );
			self::record_command_history( $command_history, (string) self::$stable_version, (array) self::$stable_commands );
			self::save_command_history( $command_history );
			self::$command_history = $command_history;
		}

		self::empty_dir( self::get_handbook_path() . '/commands/' );

		/** @var array{subcommands: list<CommandDump>}|null $wp */
		$wp = WP_CLI::runcommand(
			'cli cmd-dump',
			[
				'launch' => false,
				'return' => 'stdout',
				'parse'  => 'json',
			]
		);
		if ( ! is_array( $wp ) ) {
			WP_CLI::error( 'Could not dump commands.' );
		}

		$verbose = Utils\get_flag_value( $assoc_args, 'verbose', false );

		foreach ( $wp['subcommands'] as $cmd ) {
			if ( in_array( $cmd['name'], self::IGNORED_COMMANDS, true ) ) {
				continue;
			}
			self::gen_cmd_pages( $cmd, [] /*parent*/, $verbose );
		}

		WP_CLI::success( 'Generated all command pages.' );
	}

	/**
	 * Records in which releases commands and options first appeared.
	 *
	 * Updates `bin/command-history.json`, which is used to add "Available since" information to command pages.
	 * Releases can be given in any order. For each command and option, the oldest release is kept.
	 *
	 * Packages are skipped, so only bundled commands are recorded.
	 *
	 * ## OPTIONS
	 *
	 * <phar>...
	 * : Paths to Phars of stable WP-CLI releases.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp handbook update-command-history wp-cli-2.11.0.phar wp-cli-2.12.0.phar
	 *
	 * @subcommand update-command-history
	 *
	 * @param string[] $args Paths to WP-CLI Phars.
	 * @return void
	 */
	public function update_command_history( $args ) {
		$history = self::load_command_history();
		foreach ( $args as $phar ) {
			list( $version, $commands ) = self::dump_phar_commands( $phar, '--skip-packages' );
			self::record_command_history( $history, $version, $commands );
			WP_CLI::log( sprintf( 'Recorded WP-CLI %s (%d commands).', $version, count( $commands ) ) );
		}
		self::save_command_history( $history );
		WP_CLI::success( sprintf( 'Updated bin/command-history.json with %d commands.', count( $history['commands'] ) ) );
	}

	/**
	 * Loads the commands and options available in the latest stable release.
	 *
	 * @param string $phar Path to the stable WP-CLI Phar.
	 * @return void
	 */
	private static function load_stable_reference( $phar ) {
		list( self::$stable_version, self::$stable_commands ) = self::dump_phar_commands( $phar );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', self::$stable_version ) ) {
			WP_CLI::error( 'Not a stable WP-CLI release: ' . self::$stable_version );
		}

		WP_CLI::log( sprintf( 'Comparing against WP-CLI %s (%d commands).', self::$stable_version, count( self::$stable_commands ) ) );
	}

	/**
	 * Gets the version and the commands of a WP-CLI Phar.
	 *
	 * @param string $phar        Path to the WP-CLI Phar.
	 * @param string $global_args Global arguments to pass, e.g. `--skip-packages`.
	 * @return array{0: string, 1: array<string, array{options: string[], generic: bool}>} Version and flattened commands.
	 */
	private static function dump_phar_commands( $phar, $global_args = '' ) {
		if ( ! is_file( $phar ) ) {
			WP_CLI::error( "Phar not found: {$phar}" );
		}

		$version = self::run_phar( $phar, trim( "{$global_args} cli version" ) );
		if ( ! preg_match( '/^WP-CLI (\S+)$/', $version, $matches ) ) {
			WP_CLI::error( "Could not determine version of {$phar}: {$version}" );
		}

		$dump = json_decode( self::run_phar( $phar, trim( "{$global_args} cli cmd-dump" ) ), true );
		if ( ! is_array( $dump ) || ! isset( $dump['subcommands'] ) || ! is_array( $dump['subcommands'] ) ) {
			WP_CLI::error( "Could not dump commands of {$phar}." );
		}

		$commands = [];
		foreach ( $dump['subcommands'] as $cmd ) {
			/** @var array<string, mixed> $cmd */
			self::flatten_cmd_dump( $cmd, [], $commands );
		}

		return [ $matches[1], $commands ];
	}

	/**
	 * Runs a WP-CLI command using the given Phar, inheriting the current environment.
	 *
	 * The command runs outside of the handbook directory, so that the handbook's `wp-cli.yml` isn't loaded.
	 *
	 * @param string $phar    Path to the WP-CLI Phar.
	 * @param string $command WP-CLI command to run, without the leading `wp`.
	 * @return string Trimmed STDOUT.
	 */
	private static function run_phar( $phar, $command ) {
		$env = getenv();
		if ( ! empty( $env['WP_CLI_PACKAGES_DIR'] ) && realpath( $env['WP_CLI_PACKAGES_DIR'] ) ) {
			$env['WP_CLI_PACKAGES_DIR'] = (string) realpath( $env['WP_CLI_PACKAGES_DIR'] );
		}

		$stderr_file = (string) tempnam( sys_get_temp_dir(), 'wp-cli-handbook' );
		$process     = proc_open(
			// Keep PHP notices out of STDOUT, which might be JSON.
			Utils\esc_cmd( '%s -d display_errors=stderr %s', PHP_BINARY, (string) realpath( $phar ) ) . ' ' . $command,
			[
				1 => [ 'pipe', 'w' ],
				2 => [ 'file', $stderr_file, 'w' ],
			],
			$pipes,
			sys_get_temp_dir(),
			$env
		);
		if ( ! is_resource( $process ) ) {
			WP_CLI::error( "Could not run '{$command}' using {$phar}." );
		}
		$stdout = (string) stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		$return_code = proc_close( $process );
		$stderr      = (string) file_get_contents( $stderr_file );
		unlink( $stderr_file );

		if ( 0 !== $return_code ) {
			WP_CLI::error( "Running '{$command}' using {$phar} failed: {$stderr}" );
		}

		return trim( $stdout );
	}

	/**
	 * Flattens a `cli cmd-dump` command tree into a list of command paths and their options.
	 *
	 * Aliases are not included, as older versions of `cli cmd-dump` don't list them.
	 * Alias pages reuse the note of the command they point to instead.
	 *
	 * @param array<string, mixed>                                     $cmd    Command as returned by `cli cmd-dump`.
	 * @param string[]                                                 $parent Names of the parent commands.
	 * @param array<string, array{options: string[], generic: bool}> $out    Command paths mapped to their options.
	 * @return void
	 */
	private static function flatten_cmd_dump( $cmd, $parent, &$out ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.parentFound
		$name     = isset( $cmd['name'] ) && is_scalar( $cmd['name'] ) ? (string) $cmd['name'] : '';
		$synopsis = isset( $cmd['synopsis'] ) && is_scalar( $cmd['synopsis'] ) ? (string) $cmd['synopsis'] : '';
		$options  = [
			'options' => self::get_option_names( $synopsis ),
			'generic' => in_array( 'generic', array_column( WP_CLI\SynopsisParser::parse( $synopsis ), 'type' ), true ),
		];

		$out[ implode( ' ', array_merge( $parent, [ $name ] ) ) ] = $options;

		if ( isset( $cmd['subcommands'] ) && is_array( $cmd['subcommands'] ) ) {
			foreach ( $cmd['subcommands'] as $subcmd ) {
				/** @var array<string, mixed> $subcmd */
				self::flatten_cmd_dump( $subcmd, array_merge( $parent, [ $name ] ), $out );
			}
		}
	}

	/**
	 * Extracts the option names (e.g. `--format`) from a command synopsis.
	 *
	 * Option aliases (e.g. `--dbpass|db_password`) are included as separate names.
	 *
	 * @param string $synopsis Command synopsis.
	 * @return string[]
	 */
	private static function get_option_names( $synopsis ) {
		$options = [];
		foreach ( WP_CLI\SynopsisParser::parse( $synopsis ) as $param ) {
			if ( in_array( $param['type'], [ 'assoc', 'flag' ], true ) && isset( $param['name'] ) && is_string( $param['name'] ) ) {
				$options[] = '--' . $param['name'];
				foreach ( isset( $param['aliases'] ) ? (array) $param['aliases'] : [] as $alias ) {
					if ( is_string( $alias ) ) {
						$options[] = '--' . $alias;
					}
				}
			}
		}
		return $options;
	}

	/**
	 * Builds a note about parts of a command that are not in the latest stable release yet.
	 *
	 * @param string $full_name Full command name, e.g. `block type list`.
	 * @param string $synopsis  Command synopsis.
	 * @return string Markdown note, or an empty string if everything is released or no stable Phar was given.
	 */
	private static function get_release_note( $full_name, $synopsis ) {
		if ( null === self::$stable_commands ) {
			return '';
		}

		$nightly = 'To use %s now, [switch to the nightly build](https://make.wordpress.org/cli/handbook/guides/installing/#updating-wp-cli) with `wp cli update --nightly`. If you installed the command as a separate package, updating that package may be enough.';

		if ( ! isset( self::$stable_commands[ $full_name ] ) ) {
			return sprintf(
				'> **Note:** %s %s',
				self::UNRELEASED_COMMAND_NOTE,
				sprintf( $nightly, 'it' )
			);
		}

		// Commands accepting arbitrary options might have supported a newly documented option already.
		if ( self::$stable_commands[ $full_name ]['generic'] ) {
			return '';
		}

		$unreleased = array_diff( self::get_option_names( $synopsis ), self::$stable_commands[ $full_name ]['options'] );
		if ( empty( $unreleased ) ) {
			return '';
		}

		return sprintf(
			'> **Note:** The following options are not part of a stable WP-CLI release yet: %s. %s',
			'`' . implode( '`, `', $unreleased ) . '`',
			sprintf( $nightly, 'them' )
		);
	}

	/**
	 * Loads the command history from `bin/command-history.json`.
	 *
	 * @return array{baseline: string|null, commands: array<string, array{since: string, generic: bool, options: array<string, string>}>}
	 */
	private static function load_command_history() {
		$file    = self::get_handbook_path() . '/bin/command-history.json';
		$history = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		if ( ! is_array( $history ) ) {
			return [
				'baseline' => null,
				'commands' => [],
			];
		}
		/** @var array{baseline: string|null, commands: array<string, array{since: string, generic: bool, options: array<string, string>}>} $history */
		return $history;
	}

	/**
	 * Saves the command history to `bin/command-history.json`.
	 *
	 * @param array{baseline: string|null, commands: array<string, array{since: string, generic: bool, options: array<string, string>}>} $history
	 * @return void
	 */
	private static function save_command_history( $history ) {
		ksort( $history['commands'] );
		$data = $history;
		foreach ( $data['commands'] as $full_name => $entry ) {
			// Keep options a JSON object even if empty.
			$data['commands'][ $full_name ]['options'] = (object) $entry['options'];
		}
		file_put_contents(
			self::get_handbook_path() . '/bin/command-history.json',
			json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL
		);
	}

	/**
	 * Records the commands and options of a release in the command history, keeping the oldest release for each.
	 *
	 * @param array{baseline: string|null, commands: array<string, array{since: string, generic: bool, options: array<string, string>}>} $history
	 * @param string                                                   $version  Stable release version, e.g. `2.12.0`.
	 * @param array<string, array{options: string[], generic: bool}> $commands Flattened commands of that release.
	 * @return void
	 */
	private static function record_command_history( &$history, $version, $commands ) {
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			WP_CLI::error( "Only stable releases can be recorded in the command history, got {$version}." );
		}

		$is_older = static function ( $since ) use ( $version ) {
			return null === $since || version_compare( $version, $since, '<' );
		};

		if ( $is_older( $history['baseline'] ) ) {
			$history['baseline'] = $version;
		}

		$skipped = array_merge( self::NON_BUNDLED_COMMANDS, self::IGNORED_COMMANDS );
		foreach ( $commands as $full_name => $command ) {
			if ( in_array( explode( ' ', $full_name )[0], $skipped, true ) ) {
				continue;
			}

			$entry = isset( $history['commands'][ $full_name ] ) ? $history['commands'][ $full_name ] : [
				'since'   => $version,
				'generic' => false,
				'options' => [],
			];

			if ( $is_older( $entry['since'] ) ) {
				$entry['since'] = $version;
			}
			$entry['generic'] = $entry['generic'] || $command['generic'];
			foreach ( $command['options'] as $option ) {
				if ( $is_older( isset( $entry['options'][ $option ] ) ? $entry['options'][ $option ] : null ) ) {
					$entry['options'][ $option ] = $version;
				}
			}
			ksort( $entry['options'] );

			$history['commands'][ $full_name ] = $entry;
		}
	}

	/**
	 * Builds a note about the releases in which a command and its options first appeared.
	 *
	 * Nothing is shown for commands and options that were already part of the oldest recorded release.
	 *
	 * @param string $full_name Full command name, e.g. `block type list`.
	 * @param string $synopsis  Command synopsis.
	 * @return string Markdown note, or an empty string if there is nothing to show.
	 */
	private static function get_since_note( $full_name, $synopsis ) {
		if ( empty( self::$command_history['commands'][ $full_name ] ) ) {
			return '';
		}

		$entry = self::$command_history['commands'][ $full_name ];
		$parts = [];

		if ( $entry['since'] !== self::$command_history['baseline'] ) {
			$parts[] = sprintf( 'Available since WP-CLI %s.', $entry['since'] );
		}

		// Commands accepting arbitrary options might have supported a newly documented option already.
		if ( ! $entry['generic'] ) {
			$later_options = [];
			foreach ( self::get_option_names( $synopsis ) as $option ) {
				if ( isset( $entry['options'][ $option ] ) && version_compare( $entry['options'][ $option ], $entry['since'], '>' ) ) {
					$later_options[] = sprintf( '`%s` (%s)', $option, $entry['options'][ $option ] );
				}
			}
			if ( $later_options ) {
				$parts[] = sprintf( 'Options added later: %s.', implode( ', ', $later_options ) );
			}
		}

		return implode( ' ', $parts );
	}

	/**
	 * Update the commands data array with new data
	 *
	 * @param WP_CLI\Dispatcher\CompositeCommand $command
	 * @param array<string, array{repo_url: string}> $commands_data
	 * @param string $full
	 * @return void
	 */
	private static function update_commands_data( $command, &$commands_data, $full ) {
		$reflection = new \ReflectionClass( $command );
		$repo_url   = '';
		if ( 'help' === substr( $full, 0, 4 )
			|| 'cli' === substr( $full, 0, 3 ) ) {
			$repo_url = 'https://github.com/wp-cli/wp-cli';
		}
		if ( $reflection->hasProperty( 'when_invoked' ) ) {
			$filename     = '';
			$when_invoked = $reflection->getProperty( 'when_invoked' );
			if ( PHP_VERSION_ID < 80100 ) {
				// @phpstan-ignore method.deprecated
				$when_invoked->setAccessible( true );
			}
			$closure = $when_invoked->getValue( $command );
			$static  = [];
			if ( $closure instanceof \Closure || is_string( $closure ) ) {
				$closure_reflection = new \ReflectionFunction( $closure );
				// PHP stores use clause arguments of closures as static variables internally - see https://bugs.php.net/bug.php?id=71250
				$static = $closure_reflection->getStaticVariables();
			}
			if ( isset( $static['callable'] ) ) {
				// See `CommandFactory::create_subcommand()`.
				if ( is_array( $static['callable'] ) && isset( $static['callable'][0] ) && ( is_object( $static['callable'][0] ) || ( is_string( $static['callable'][0] ) && class_exists( $static['callable'][0] ) ) ) ) {
					$reflection_class = new \ReflectionClass( $static['callable'][0] );
					$filename         = $reflection_class->getFileName();
				} elseif ( is_callable( $static['callable'] ) && ( $static['callable'] instanceof \Closure || is_string( $static['callable'] ) ) ) {
					$reflection_func = new \ReflectionFunction( $static['callable'] );
					$filename        = $reflection_func->getFileName();
				}
			}
			if ( $filename ) {
				preg_match( '#(?:vendor/wp-cli/|wp-cli-dev/)([^/]+)#', $filename, $matches );
				if ( ! empty( $matches[1] ) ) {
					$repo_url = 'https://github.com/wp-cli/' . $matches[1];
				}
			} else {
				WP_CLI::error( 'No callable for: ' . var_export( $static, true ) );
			}
		}
		foreach ( $command->get_subcommands() as $subcommand ) {
			$sub_full = trim( $full . ' ' . $subcommand->get_name() );
			self::update_commands_data( $subcommand, $commands_data, $sub_full );
			if ( '' === $repo_url && isset( $commands_data[ $sub_full ]['repo_url'] ) ) {
				$repo_url = $commands_data[ $sub_full ]['repo_url'];
			}
		}
		if ( $repo_url ) {
			$commands_data[ $full ] = [
				'repo_url' => $repo_url,
			];
		}
	}

	/**
	 * Generates a manifest document of all command pages.
	 *
	 * @subcommand gen-commands-manifest
	 *
	 * @return void
	 */
	public function gen_commands_manifest() {
		$manifest      = [];
		$paths         = [
			self::get_handbook_path() . '/commands/*.md',
			self::get_handbook_path() . '/commands/*/*.md',
			self::get_handbook_path() . '/commands/*/*/*.md',
		];
		$commands_data = [];
		foreach ( WP_CLI::get_root_command()->get_subcommands() as $command ) {
			self::update_commands_data( $command, $commands_data, $command->get_name() );
		}
		foreach ( $paths as $path ) {
			$files = glob( $path );
			if ( false === $files ) {
				continue;
			}
			foreach ( $files as $file ) {
				$slug     = basename( $file, '.md' );
				$cmd_path = str_replace( [ self::get_handbook_path() . '/commands/', '.md' ], '', $file );
				$title    = '';
				$contents = (string) file_get_contents( $file );
				if ( preg_match( '/^#\swp\s(.+)/', $contents, $matches ) ) {
					$title = $matches[1];
				}
				$parent = null;
				if ( stripos( $cmd_path, '/' ) ) {
					$bits = explode( '/', $cmd_path );
					array_pop( $bits );
					$parent = implode( '/', $bits );
				}
				$ignored = [
					'doctor',
					'google-sitemap',
					'maintenance',
					'maintenance/release',
					'super-cache',
				];
				if ( in_array( $slug, $ignored, true ) || in_array( $parent, $ignored, true ) ) {
					continue;
				}

				$manifest[ $cmd_path ] = [
					'title'           => $title,
					'slug'            => $slug,
					'cmd_path'        => $cmd_path,
					'parent'          => $parent,
					'markdown_source' => sprintf(
						'https://github.com/wp-cli/handbook/blob/main/commands/%s.md',
						$cmd_path
					),
				];
				if ( ! empty( $commands_data[ $title ] ) ) {
					$manifest[ $cmd_path ] = array_merge( $manifest[ $cmd_path ], $commands_data[ $title ] );
				}
				if ( false !== strpos( $contents, self::UNRELEASED_COMMAND_NOTE ) ) {
					$manifest[ $cmd_path ]['unreleased'] = true;
				}
			}
		}
		file_put_contents( self::get_handbook_path() . '/bin/commands-manifest.json', json_encode( $manifest, JSON_PRETTY_PRINT ) );
		$count = count( $manifest );
		WP_CLI::success( "Generated bin/commands-manifest.json of {$count} commands" );
	}

	/**
	 * Generates a manifest document of all handbook pages.
	 *
	 * @subcommand gen-hb-manifest
	 *
	 * @return void
	 */
	public function gen_hb_manifest() {
		$manifest = [];

		$ignored_dirs = [
			'.git',
			'.github',
			'bin',
			'commands',
			'vendor',
		];

		$files = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( self::get_handbook_path(), \RecursiveDirectoryIterator::SKIP_DOTS ),
				static function ( $file ) use ( $ignored_dirs ) {
					/** @var \SplFileInfo $file */

					if ( $file->isDir() && in_array( $file->getBasename(), $ignored_dirs, true ) ) {
						return false;
					}

					if ( $file->isFile() && $file->getExtension() !== 'md' ) {
						return false;
					}

					if ( 'README.md' === $file->getBasename() ) {
						return false;
					}

					return true;
				}
			),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $file ) {
			/** @var \SplFileInfo $file */
			if ( $file->isDir() ) {
				continue;
			}

			$rel_path = str_replace( self::get_handbook_path() . '/', '', $file->getPathname() );

			$path = explode( '/', $rel_path );
			array_pop( $path );

			$parent = ! empty( $path ) ? end( $path ) : null;

			$slug = $file->getBasename( '.md' );

			$title    = '';
			$contents = (string) file_get_contents( $file->getPathname() );
			if ( preg_match( '/^#\s(.+)/', $contents, $matches ) ) {
				$title = $matches[1];
			}
			$manifest[ $slug ] = [
				'title'           => $title,
				'slug'            => 'index' === $slug ? 'handbook' : $slug,
				'markdown_source' => sprintf(
					'https://github.com/wp-cli/handbook/blob/main/%s',
					$rel_path
				),
				'parent'          => $parent,
			];
		}

		ksort( $manifest );

		file_put_contents( self::get_handbook_path() . '/bin/handbook-manifest.json', json_encode( $manifest, JSON_PRETTY_PRINT ) );
		WP_CLI::success( 'Generated bin/handbook-manifest.json' );
	}

	/**
	 * @return array<int, ApiRepresentation>
	 */
	private function get_internal_apis() {
		$apis      = [];
		$functions = get_defined_functions();
		foreach ( $functions['user'] as $function ) {
			$reflection = new \ReflectionFunction( $function );
			$phpdoc     = $reflection->getDocComment();
			if ( false === $phpdoc || false === stripos( $phpdoc, '@access public' ) ) {
				continue;
			}
			$apis[] = self::get_simple_representation( $reflection );
		}

		$classes = get_declared_classes();
		foreach ( $classes as $class ) {
			if ( false === stripos( $class, 'WP_CLI' ) ) {
				continue;
			}

			$reflection = new \ReflectionClass( $class );
			foreach ( $reflection->getMethods() as $method ) {
				$method_reflection = new \ReflectionMethod( $method->class, $method->name );
				$phpdoc            = $method_reflection->getDocComment();
				if ( false === $phpdoc || false === stripos( $phpdoc, '@access public' ) ) {
					continue;
				}
				$apis[] = self::get_simple_representation( $method_reflection );
			}
		}

		return $apis;
	}

	/**
	 * @return array<int, ApiRepresentation>
	 */
	private function get_behat_steps() {
		$apis    = [];
		$classes = [
			'\WP_CLI\Tests\Context\FeatureContext',
		];

		foreach ( $classes as $class ) {
			if ( false === stripos( $class, 'WP_CLI' ) ) {
				continue;
			}

			$reflection = new \ReflectionClass( $class );
			foreach ( $reflection->getMethods() as $method ) {
				$method_reflection = new \ReflectionMethod( $method->class, $method->name );
				$phpdoc            = $method_reflection->getDocComment();
				if ( false === $phpdoc || false === stripos( $phpdoc, '@access public' ) ) {
					continue;
				}
				$apis[] = self::get_simple_representation( $method_reflection );
			}
		}

		return $apis;
	}

	/**
	 * @param CommandDump  $cmd
	 * @param list<string> $parent
	 * @param bool         $verbose
	 * @return void
	 */
	private static function gen_cmd_pages( $cmd, $parent = [], $verbose = false ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.parentFound
		$parent[] = $cmd['name'];

		/** @var array<string, ParamSpec>|null $params */
		static $params;
		if ( ! isset( $params ) ) {
			/** @var array<string, ParamSpec>|null $params */
			$params = WP_CLI::runcommand(
				'cli param-dump',
				[
					'launch' => false,
					'return' => 'stdout',
					'parse'  => 'json',
				]
			);
			if ( ! is_array( $params ) ) {
				WP_CLI::error( 'Could not dump parameters.' );
			}
			// Preserve positioning of 'url' param.
			$url_param = $params['url'];
			unset( $params['url'] );
			$new_params = [];
			foreach ( $params as $param => $meta ) {
				$new_params[ $param ] = $meta;
				if ( 'path' === $param ) {
					$new_params['url'] = $url_param;
				}
			}
			$params = $new_params;
		}

		$binding                = $cmd;
		$binding['synopsis']    = implode( ' ', $parent );
		$binding['path']        = implode( '/', $parent );
		$path                   = '/commands/';
		$binding['breadcrumbs'] = '[Commands](' . $path . ')';
		foreach ( $parent as $i => $p ) {
			$path .= $p . '/';
			if ( $i < ( count( $parent ) - 1 ) ) {
				$binding['breadcrumbs'] .= " &raquo; [{$p}]({$path})";
			} else {
				$binding['breadcrumbs'] .= " &raquo; {$p}";
			}
		}
		$binding['has-subcommands'] = isset( $cmd['subcommands'] ) ? [ true ] : false;
		$binding['release-note']    = self::get_release_note( $binding['synopsis'], $cmd['synopsis'] ?? '' );
		$binding['since-note']      = self::get_since_note( $binding['synopsis'], $cmd['synopsis'] ?? '' );

		$hook_name        = $cmd['hook'];
		$hook_description = $hook_name ? Utils\get_hook_description( $hook_name ) : null;
		if ( $hook_description && 'after_wp_load' !== $hook_name ) {
			if ( $binding['has-subcommands'] ) {
				$binding['description'] .= "\n\nUnless overridden, these commands run on the `$hook_name` hook, $hook_description";
			} else {
				$binding['description'] .= "\n\nThis command runs on the `$hook_name` hook, $hook_description";
			}
		}

		if ( $cmd['longdesc'] ) {
			$docs = $cmd['longdesc'];
			$docs = htmlspecialchars( $docs, ENT_COMPAT, 'UTF-8' );

			// Decrease header level.
			$docs = (string) preg_replace( '/^## /m', '### ', $docs );

			// Escape `--` so that it doesn't get converted into `&mdash;`.
			$docs = (string) preg_replace( '/^(\[?)--/m', '\1\--', $docs );
			$docs = (string) preg_replace( '/^(\s\s)--/m', '\1\--', $docs );

			// Remove word wrapping from docs
			// Match words, '().,;', and --arg before/after the newline.
			$bits         = explode( "\n", $docs );
			$in_yaml_doc  = false;
			$in_code_bloc = false;
			$total_bits   = count( $bits );
			for ( $i = 0; $i < $total_bits; $i++ ) {
				if ( ! isset( $bits[ $i ] ) || ! isset( $bits[ $i + 1 ] ) ) {
					continue;
				}
				if ( '---' === $bits[ $i ] || '\---' === $bits[ $i ] ) {
					$in_yaml_doc = ! $in_yaml_doc;
				}
				if ( '```' === $bits[ $i ] ) {
					$in_code_bloc = ! $in_code_bloc;
				}
				if ( $in_yaml_doc || $in_code_bloc ) {
					continue;
				}

				if ( preg_match( '#([\w\(\)\.\,\;]|[`]{1})$#', $bits[ $i ] )
					&& preg_match( '#^([\w\(\)\.\,\;`]|\\\--[\w]|[`]{1})#', $bits[ $i + 1 ] ) ) {
					$bits[ $i ] .= ' ' . $bits[ $i + 1 ];
					unset( $bits[ $i + 1 ] );
					--$i;
					$bits = array_values( $bits );
				}
			}
			$docs = implode( "\n", $bits );

			// Decode HTML entities inside backticks.
			$docs = (string) preg_replace_callback(
				'/`([^`]*)`/',
				function ( $matches ) {
					return '`' . html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML401 ) . '`';
				},
				$docs
			);

			// Hack to prevent double encoding in code blocks.
			$docs = (string) preg_replace( '/ &lt; /', ' < ', $docs );
			$docs = (string) preg_replace( '/ &gt; /', ' > ', $docs );
			$docs = (string) preg_replace( '/ &lt;&lt;/', ' <<', $docs );
			$docs = (string) preg_replace( '/&quot;/', '"', $docs );
			$docs = (string) preg_replace( '/wp&gt; /', 'wp> ', $docs );
			$docs = (string) preg_replace( '/2&gt;\//', '2>/', $docs );
			$docs = (string) preg_replace( '/=&gt;/', '=>', $docs );
			$docs = (string) preg_replace( '/ &amp;&amp; /', ' && ', $docs );

			$global_parameters = <<<'EOT'
These [global parameters](https://make.wordpress.org/cli/handbook/config/) have the same behavior across all commands and affect how WP-CLI interacts with WordPress.

| **Argument**    | **Description**              |
|:----------------|:-----------------------------|
EOT;
			foreach ( $params as $param => $meta ) {
				if ( false === $meta['runtime']
					|| empty( $meta['desc'] )
					|| ! empty( $meta['deprecated'] ) ) {
					continue;
				}
				$param_arg = '--' . $param;
				if ( ! empty( $meta['runtime'] ) && true !== $meta['runtime'] ) {
					$param_arg .= $meta['runtime'];
				}
				if ( 'color' === $param ) {
					$param_arg = '--[no-]color';
				}
				$global_parameters .= PHP_EOL . '| `' . str_replace( '|', '\\|', $param_arg ) . '` | ' . str_replace( '|', '\\|', $meta['desc'] ) . ' |';
			}

			// Replace Global parameters with a nice table.
			if ( $binding['has-subcommands'] ) {
				$replace_global = '';
			} else {
				$replace_global = '$1' . PHP_EOL . PHP_EOL . $global_parameters;
			}
			$docs = (string) preg_replace( '/(#?## GLOBAL PARAMETERS).+/s', $replace_global, $docs );

			// Add link to argument syntax documentation after OPTIONS heading.
			$options_note = 'See the [argument syntax](https://make.wordpress.org/cli/handbook/references/argument-syntax/) reference for a detailed explanation of the syntax conventions used.';
			$docs         = (string) preg_replace( '/(### OPTIONS)/', '$1' . PHP_EOL . PHP_EOL . $options_note, $docs );

			$binding['docs'] = $docs;
		}

		$path = dirname( __DIR__ ) . '/commands/' . $binding['path'];
		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ) );
		}
		file_put_contents( "$path.md", self::render( 'subcmd-list.mustache', $binding ) );
		if ( $verbose ) {
			WP_CLI::log( 'Generated commands/' . $binding['path'] . '/' );
		}

		// Generate alias page if command has an alias.
		if ( ! empty( $cmd['alias'] ) ) {
			$alias_parent                               = $parent;
			$alias_parent[ count( $alias_parent ) - 1 ] = $cmd['alias'];
			$alias_binding                              = $binding;
			$alias_binding['synopsis']                  = implode( ' ', $alias_parent );
			$alias_binding['path']                      = implode( '/', $alias_parent );
			$alias_binding['description']              .= sprintf( "\n\nThis is an alias for `wp %s`.", $binding['synopsis'] );
			$alias_path                                 = dirname( __DIR__ ) . '/commands/' . $alias_binding['path'];
			$alias_dir                                  = dirname( $alias_path );

			// Don't mention alias for the alias.
			unset( $alias_binding['alias'] );

			if ( ! is_dir( $alias_dir ) ) {
				mkdir( $alias_dir, 0755, true );
			}
			file_put_contents( "$alias_path.md", self::render( 'subcmd-list.mustache', $alias_binding ) );
			if ( $verbose ) {
				WP_CLI::log( 'Generated commands/' . $alias_binding['path'] . '/ (alias)' );
			}
		}

		if ( ! isset( $cmd['subcommands'] ) ) {
			return;
		}

		foreach ( $cmd['subcommands'] as $subcmd ) {
			/** @var CommandDump $subcmd */
			self::gen_cmd_pages( $subcmd, $parent, $verbose );
		}
	}

	/**
	 * Get a simple representation of a function or method
	 *
	 * @param \ReflectionMethod|\ReflectionFunction $reflection
	 * @return ApiRepresentation
	 */
	private static function get_simple_representation( $reflection ) {
		$signature  = $reflection->getName();
		$parameters = [];
		foreach ( $reflection->getParameters() as $parameter ) {
			$parameter_signature = '$' . $parameter->getName();
			if ( $parameter->isOptional() && $parameter->isDefaultValueAvailable() ) {
				$default_value = $parameter->getDefaultValue();
				if ( false === $default_value ) {
					$parameter_signature .= ' = false';
				} elseif ( [] === $default_value ) {
					$parameter_signature .= ' = []';
				} elseif ( '' === $default_value ) {
					$parameter_signature .= " = ''";
				} elseif ( null === $default_value ) {
					$parameter_signature .= ' = null';
				} elseif ( true === $default_value ) {
					$parameter_signature .= ' = true';
				} elseif ( is_scalar( $default_value ) ) {
					$parameter_signature .= ' = ' . $default_value;
				} else {
					$parameter_signature .= ' = ' . var_export( $default_value, true );
				}
			}
			$parameters[] = $parameter_signature;
		}
		if ( ! empty( $parameters ) ) {
			$signature = $signature . '( ' . implode( ', ', $parameters ) . ' )';
		} else {
			$signature = $signature . '()';
		}
		$phpdoc = self::parse_docblock( (string) $reflection->getDocComment() );
		$phpdoc = self::parse_behat_attributes( $reflection, $phpdoc );
		$type   = strtolower( str_replace( 'Reflection', '', get_class( $reflection ) ) );
		$class  = '';
		if ( $reflection instanceof \ReflectionMethod ) {
			$separator = $reflection->isStatic() ? '::' : '->';
			$class     = $reflection->class;
			$full_name = $class . $separator . $reflection->getName();
			$signature = $class . $separator . $signature;
		} else {
			$full_name = $reflection->getName();
		}

		if ( isset( $phpdoc['behat_step'] ) ) {
			$full_name = $phpdoc['behat_step'];
		}

		return [
			'phpdoc'     => $phpdoc,
			'type'       => $type,
			'signature'  => $signature,
			'short_name' => $reflection->getShortName(),
			'full_name'  => $full_name,
			'class'      => $class,
		];
	}

	/**
	 * Add Behat step definitions declared as PHP attributes to the parsed PHPDoc.
	 *
	 * Since wp-cli-tests v5.6.0, step definitions are declared using
	 * attributes like `#[Given( 'an empty directory' )]` instead of
	 * `@Given an empty directory` docblock annotations.
	 *
	 * @param \ReflectionMethod|\ReflectionFunction $reflection
	 * @param ParsedPhpDoc                          $phpdoc
	 * @return ParsedPhpDoc
	 */
	private static function parse_behat_attributes( $reflection, $phpdoc ) {
		if ( ! method_exists( $reflection, 'getAttributes' ) ) {
			return $phpdoc;
		}

		foreach ( $reflection->getAttributes() as $attribute ) {
			$parts = explode( '\\', $attribute->getName() );
			$step  = end( $parts );

			if ( ! in_array( $step, [ 'Given', 'When', 'Then' ], true ) ) {
				continue;
			}

			$arguments = $attribute->getArguments();
			$pattern   = $arguments[0] ?? $arguments['pattern'] ?? null;

			if ( ! is_string( $pattern ) || '' === $pattern ) {
				continue;
			}

			if ( ! isset( $phpdoc['behat_step'] ) ) {
				$phpdoc['behat_step'] = "$step $pattern";
			}

			if ( ! isset( $phpdoc['parameters'][ $step ] ) ) {
				$phpdoc['parameters'][ $step ] = [];
			}
			$parts                           = preg_split( '/[\s]+/', $pattern, 3 );
			$phpdoc['parameters'][ $step ][] = false !== $parts ? $parts : [];
		}

		return $phpdoc;
	}

	/**
	 * Parse PHPDoc into a structured representation.
	 *
	 * @param string $docblock
	 * @return ParsedPhpDoc
	 */
	private static function parse_docblock( $docblock ) {
		$ret        = [
			'description' => '',
			'parameters'  => [],
		];
		$extra_line = '';
		$in_param   = false;
		$lines      = preg_split( "/(\r?\n)/", $docblock );
		foreach ( false !== $lines ? $lines : [] as $line ) {
			if ( preg_match( '/^(?=\s+?\*[^\/])(.+)/', $line, $matches ) ) {
				$info = trim( $matches[1] );
				$info = (string) preg_replace( '/^(\*\s+?)/', '', $info );
				if ( $in_param && ! empty( $info ) && '@' !== $info[0] ) {
					list( $param_name, $key )                     = $in_param;
					$ret['parameters'][ $param_name ][ $key ][2] .= PHP_EOL . $info;
				} elseif ( ! empty( $info ) && '@' !== $info[0] ) {
					$ret['description'] .= PHP_EOL . "{$extra_line}{$info}";
				} elseif ( preg_match( '/@(\w+)/', $info, $matches ) ) {
					$param_name = $matches[1];
					$value      = str_replace( "@$param_name ", '', $info );

					if ( in_array( $param_name, [ 'Given', 'Then', 'When' ], true ) ) {
						$ret['behat_step'] = "$param_name $value";
					}

					if ( ! isset( $ret['parameters'][ $param_name ] ) ) {
						$ret['parameters'][ $param_name ] = [];
					}
					$parts                              = preg_split( '/[\s]+/', $value, 3 );
					$ret['parameters'][ $param_name ][] = false !== $parts ? $parts : [];
					end( $ret['parameters'][ $param_name ] );
					$key = key( $ret['parameters'][ $param_name ] );
					reset( $ret['parameters'][ $param_name ] );
					// Always set $in_param for tags that can have multiline descriptions
					if ( ! empty( $ret['parameters'][ $param_name ][ $key ][2] ) ) {
						$in_param = [ $param_name, $key ];
					} else {
						$in_param = false;
					}
				}
				$extra_line = '';
			} else {
				$extra_line .= PHP_EOL;
			}
		}
		$ret['description'] = str_replace( '\/', '/', trim( $ret['description'], PHP_EOL ) );
		$bits               = explode( PHP_EOL, $ret['description'] );
		$short_desc         = [ array_shift( $bits ) ];
		while ( isset( $bits[0] ) && ! empty( $bits[0] ) ) {
			$short_desc[] = array_shift( $bits );
		}
		$ret['short_description'] = trim( implode( ' ', $short_desc ) );
		$long_description         = trim( implode( PHP_EOL, $bits ), PHP_EOL );
		$ret['long_description']  = $long_description;
		return $ret;
	}

	/**
	 * @param string $path
	 * @param array<string, mixed> $binding
	 */
	private static function render( string $path, $binding ): string {
		$m        = new Mustache_Engine();
		$template = (string) file_get_contents( self::get_handbook_path() . "/bin/templates/$path" );
		return $m->render( $template, $binding );
	}

	/**
	 * Removes existing contents of given directory.
	 *
	 * @param string $dir Name of directory to empty.
	 *
	 * @return void
	 */
	private static function empty_dir( $dir ) {
		$cmd = Utils\esc_cmd( 'rm -rf %s', $dir );
		$pr  = WP_CLI::launch( $cmd, false /*exit_on_error*/, true /*return_detailed*/ ); // Won't fail if directory doesn't exist.
		if ( $pr->return_code ) {
			WP_CLI::error( sprintf( 'Failed to `%s`: (%d) %s', $cmd, $pr->return_code, $pr->stderr ) );
		}
		if ( ! mkdir( $dir ) ) {
			$error = error_get_last();
			WP_CLI::error( sprintf( "Failed to create '%s' directory: %s", $dir, $error['message'] ?? '' ) );
		}
		WP_CLI::log( sprintf( "Removed existing contents of '%s'", $dir ) );
	}
}
