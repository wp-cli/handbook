# wp package install

Installs a WP-CLI package.

This command runs on the `before_wp_load` hook, just before the WP load process begins.

Options added later: `--insecure` (2.5.0), `--interaction` (3.0.0).

Packages are required to be a valid Composer package, and can be specified as:

* Package name, such as `wp-cli/server-command`.
* Git URL accessible by the current shell user.
* Path to a directory on the local machine.
* Local or remote .zip file.

A package name is looked up in WP-CLI's package index, which is deprecated, and then on Packagist. If neither has it, WP-CLI tries `https://github.com/<package-name>.git` and then `https://gitlab.com/<package-name>.git`. Set the `GITHUB_TOKEN` or `GITLAB_TOKEN` environment variable to avoid rate limiting on that check.

Packages are installed to `~/.wp-cli/packages/` by default. Use the `WP_CLI_PACKAGES_DIR` environment variable to provide a custom path.

When installing a local directory, WP-CLI simply registers a reference to the directory. If you move or delete the directory, WP-CLI's reference breaks.

When installing a .zip file, WP-CLI extracts the package to `~/.wp-cli/packages/local/<package-name>`.

If Github token authorization is required, a GitHub Personal Access Token (https://github.com/settings/tokens) can be used. The following command will add a GitHub Personal Access Token to Composer's global configuration:
composer config -g github-oauth.github.com &lt;GITHUB_TOKEN&gt; Once this has been added, the value used for &lt;GITHUB_TOKEN&gt; will be used for future authorization requests.

### OPTIONS

See the [argument syntax](https://make.wordpress.org/cli/handbook/references/argument-syntax/) reference for a detailed explanation of the syntax conventions used.

&lt;name|git|path|zip&gt;
: Name, git URL, directory path, or .zip file for the package to install. Names can optionally include a version constraint (e.g. wp-cli/server-command:@stable).

[\--insecure]
: Retry downloads without certificate validation if TLS handshake fails. Note: This makes the request vulnerable to a MITM attack.

[\--interaction]
: Control interactive mode. Use `--no-interaction` to disable prompts (interactive by default). Useful for scripting.

### EXAMPLES

    # Install the latest stable version of a package.
    $ wp package install runcommand/hook

    # Install a specific version.
    $ wp package install wp-cli/server-command:2.0.0

    # Install with caret operator (allows non-breaking updates).
    $ wp package install wp-cli/server-command:^1.0

    # Install with tilde operator (allows patch-level updates).
    $ wp package install wp-cli/server-command:~1.2

    # Install the latest stable version (explicitly specified).
    $ wp package install wp-cli/server-command:@stable

    # Install from a development branch.
    $ wp package install wp-cli/server-command:dev-main

    # Install a package hosted at a GitLab.com URL.
    $ wp package install https://gitlab.com/foo/wp-cli-bar-command.git

    # Install a package in a .zip file.
    $ wp package install google-sitemap-generator-cli.zip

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
