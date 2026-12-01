# wp db status

Displays an overview of the database.

This command runs on the `after_wp_config_load` hook, after wp-config.php has been loaded into scope.

Available since WP-CLI 3.0.0.

Shows the database name, the number of tables and their total size, the table prefix, the storage engine, character set and collation of the tables, and whether `mysqlcheck` reports any problems. Engine, charset and collation read "Mixed" when the tables don't all share the same one.

Unlike `wp db size` or `wp db prefix`, this doesn't load WordPress, so it also works before WordPress is installed.

For SQLite databases, the engine is reported as SQLite, and charset, collation and check status are not available.

### OPTIONS

See the [argument syntax](https://make.wordpress.org/cli/handbook/references/argument-syntax/) reference for a detailed explanation of the syntax conventions used.

[\--dbuser=&lt;value&gt;]
: Username to pass to mysql and mysqlcheck. Defaults to DB_USER.

[\--dbpass=&lt;value&gt;]
: Password to pass to mysql and mysqlcheck. Defaults to DB_PASSWORD.

[\--skip-check]
: Don't run `mysqlcheck`, which reads every table and can take a while on large databases.

[\--format=&lt;format&gt;]
: Render output in a particular format. The JSON output lists the total size in bytes.
\---
default: list
options:
  - list
  - json
\---

[\--defaults]
: Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.

### EXAMPLES

    $ wp db status
    Database Name:     wordpress_dbase
    Tables:            12
    Total Size:        868.35 KB
    Prefix:            wp_
    Engine:            InnoDB
    Charset:           utf8mb4
    Collation:         utf8mb4_unicode_520_ci
    Check Status:      OK

    $ wp db status --skip-check --format=json
    {"database":"wordpress_dbase","tables":12,"size":868352,"prefix":"wp_","engine":"InnoDB","charset":"utf8mb4","collation":"utf8mb4_unicode_520_ci","check":"Skipped"}

### GLOBAL PARAMETERS

These [global parameters](https://make.wordpress.org/cli/handbook/config/) have the same behavior across all commands and affect how WP-CLI interacts with WordPress.

| **Argument**    | **Description**              |
|:----------------|:-----------------------------|
| `--path=<path>` | Path to the WordPress files. |
| `--url=<url>` | Pretend request came from given URL. In multisite, this argument is how the target site is specified. |
| `--ssh=[<scheme>:][<user>@]<host\|container>[:<port>][<path>]` | Perform operation against a remote server over SSH (or a container using scheme of "docker", "docker-compose", "docker-compose-run", "vagrant"). |
| `--ssh-args=<args>` | Pass additional arguments to SSH (or other tools specified by --ssh scheme). |
| `--http=<http>` | Perform operation against a remote WordPress installation over HTTP. |
| `--user=<id\|login\|email>` | Set the WordPress user. |
| `--skip-plugins[=<plugins>]` | Skip loading all plugins, or a comma-separated list of plugins. Note: mu-plugins are still loaded. |
| `--skip-themes[=<themes>]` | Skip loading all themes, or a comma-separated list of themes. |
| `--skip-packages` | Skip loading all installed packages. |
| `--require=<path>` | Load PHP file before running the command (may be used more than once). |
| `--exec=<php-code>` | Execute PHP code before running the command (may be used more than once). |
| `--context=<context>` | Load WordPress in a given context. |
| `--[no-]color` | Whether to colorize the output. |
| `--debug[=<group>]` | Show all PHP errors and add verbosity to WP-CLI output. Built-in groups include: bootstrap, commandfactory, and help. |
| `--prompt[=<assoc>]` | Prompt the user to enter values for all command arguments, or a subset specified as comma-separated values. |
| `--quiet` | Suppress informational messages. |
| `--alias=<name>` | Name of the alias to use. Aliases can reference local WordPress installations or remote SSH connections. Aliases are defined in the wp-cli.yml file. |
| `--assume-https` | Set $_SERVER['HTTPS'] to make WordPress treat the site as HTTPS. Use when WordPress is behind an HTTPS proxy or load balancer. |
