# wp db users create

Creates a database user.

This command runs on the `after_wp_config_load` hook, after wp-config.php has been loaded into scope.

Available since WP-CLI 3.0.0.

The statements are sent to the `mysql` client through STDIN, so the new user's password doesn't show up in the process list or in `--debug` output.

### OPTIONS

See the [argument syntax](https://make.wordpress.org/cli/handbook/references/argument-syntax/) reference for a detailed explanation of the syntax conventions used.

&lt;username&gt;
: Name of the user to create.

[&lt;host&gt;]
: Host the user is allowed to connect from. Use `%` for any host.
\---
default: localhost
\---

[\--password=&lt;password&gt;]
: Password for the new user. If omitted, it is read from STDIN when input is piped, and prompted for otherwise. Avoid passing it here on shared systems, as it ends up in the shell history.

[\--grant-privileges]
: Grant the new user all privileges on the WordPress database (DB_NAME).

[\--dbuser=&lt;value&gt;]
: Username to connect as. Needs the `CREATE USER` privilege. Defaults to DB_USER.

[\--dbpass=&lt;value&gt;]
: Password to connect with. Defaults to DB_PASSWORD.

[\--defaults]
: Loads the environment's MySQL option files. Default behavior is to skip loading them to avoid failures due to misconfiguration.

### EXAMPLES

    # Create a user that can connect from any host, reading its password from a file.
    # This connects as DB_USER, which then needs the CREATE USER privilege.
    $ wp db users create appuser '%' < password.txt
    Success: Created database user 'appuser'@'%'.

    # Create a user with full privileges on the WordPress database.
    $ wp db users create appuser localhost --grant-privileges --dbuser=root --prompt=dbpass
    1/1 [--dbpass=&lt;value&gt;]:
    Password:
    Success: Created database user 'appuser'@'localhost' with all privileges on 'wp_database'.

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
