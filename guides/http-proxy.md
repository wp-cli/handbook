# HTTP Proxy Configuration

When running WP-CLI in restricted network environments or behind corporate firewalls, you may need to route outbound HTTP/HTTPS requests through an HTTP proxy.

WP-CLI and WordPress core use the Requests HTTP library for performing remote HTTP requests. WP-CLI has no HTTP proxy setting of its own, but when PHP's cURL extension sends a request, cURL reads some standard proxy environment variables itself: HTTPS requests go through a proxy set in `https_proxy` or `HTTPS_PROXY`, and hosts listed in `no_proxy` or `NO_PROXY` connect directly.

To configure an HTTP proxy for WP-CLI, you can use the community package [`ekamran/http-proxy-command`](https://github.com/ekamran/http-proxy-command) (recommended for WordPress core requests and WP-CLI's own HTTP requests), or manually configure WordPress core proxy constants in a bootstrap file.

## Using the HTTP Proxy Package (Recommended)

The [`ekamran/http-proxy-command`](https://github.com/ekamran/http-proxy-command) community package configures the proxy for both WordPress core HTTP requests and WP-CLI's own HTTP requests made through `WP_CLI\Utils\http_request()`, such as `wp core verify-checksums`.

> Note: The package requires WP-CLI 2.12.0 or newer and PHP 7.2.24 or newer.

### Installation

Install the package using the `wp package install` command:

```bash
wp package install ekamran/http-proxy-command:@stable
```

WP-CLI 3.0 installs the package from Packagist. WP-CLI 2.12 installs it from GitHub through GitHub's API, which allows 60 requests an hour per IP address without a token. If `:@stable` fails there with "Could not guess stable version", wait for the limit to reset, or use WP-CLI 3.0.

If the machine can reach the internet only through the proxy, set `https_proxy` when you run this command and any other `wp package` command (see Limitations below):

```bash
https_proxy=http://proxy.example.com:8080 wp package install ekamran/http-proxy-command:@stable
```

### Configuration

Add an `http-proxy` configuration block to your project's `wp-cli.yml` or your global `~/.wp-cli/config.yml` file:

```yaml
http-proxy:
  url: http://proxy.example.com:8080
```

Scheme-less proxy URLs are also supported:

```yaml
http-proxy:
  url: proxy.example.com:8080
```

Or configure the host and port separately:

```yaml
http-proxy:
  host: proxy.example.com
  port: 8080
```

### Authentication and Bypass Hosts

If your proxy requires authentication or if specific hosts should bypass the proxy, specify them in the configuration:

```yaml
http-proxy:
  url: http://proxy.example.com:8080
  username: proxy-user
  password: proxy-password
  bypass-hosts:
    - localhost
    - 127.0.0.1
    - "*.local"
    - "*.example.com"
```

> Warning: Do not commit proxy credentials to source control. Use an untracked configuration file (for example `wp-cli.local.yml`), restrict file permissions, or inject credentials through your deployment environment.

WP-CLI reads only one project configuration file, so a `wp-cli.local.yml` next to `wp-cli.yml` is used instead of it. To keep `wp-cli.yml` and add only the credentials, inherit it and merge the `http-proxy` settings:

```yaml
_:
  inherit: wp-cli.yml
  merge: true
http-proxy:
  username: proxy-user
  password: proxy-password
```

Without `merge: true`, this `http-proxy` block replaces the one in `wp-cli.yml`, and the proxy URL is lost.

### Using Environment Variables

By default, proxy environment variables are not read automatically. To opt into reading proxy settings from your environment variables, set `env: true`:

```yaml
http-proxy:
  env: true
```

When `env: true` is set, the package selects the **first non-empty** environment variable from this list and applies **one global proxy** for all requests:

1. `HTTPS_PROXY`
2. `https_proxy`
3. `HTTP_PROXY`
4. `http_proxy`

This differs from libcurl, which can use separate proxies per scheme (for example `http_proxy` for HTTP and `https_proxy` for HTTPS). The package does not read `NO_PROXY` or `no_proxy`, but cURL still does, so a host listed there skips the proxy configured by this package as well. To keep bypass rules in your WP-CLI configuration, list those hosts in `bypass-hosts`.

### Diagnostic Commands

The package includes diagnostic commands to help verify your proxy configuration.

Check the current proxy configuration status:

```bash
wp http-proxy status
```

Perform a test HTTP request through WP-CLI's HTTP helper to verify connectivity:

```bash
wp http-proxy check https://wordpress.org
```

### Behavior and Disabling

When active, the package:

- Automatically defines missing WordPress proxy constants (`WP_PROXY_HOST`, `WP_PROXY_PORT`, `WP_PROXY_USERNAME`, `WP_PROXY_PASSWORD`, `WP_PROXY_BYPASS_HOSTS`) after `wp-config.php` loads.
- Configures WP-CLI's internal HTTP requests by filtering `http_request_options`.
- Normalizes proxy URLs to Requests' `host:port` format.
- Applies `bypass-hosts` to both WordPress and WP-CLI HTTP requests.

To temporarily disable the proxy without removing the package, set `enabled: false` in your YAML configuration:

```yaml
http-proxy:
  enabled: false
```

You can also bypass all installed packages for a single command invocation by passing the `--skip-packages` global flag:

```bash
wp --skip-packages core update
```

### Limitations

WP-CLI does not load installed packages for `wp package` commands, such as `browse`, `list`, `install`, and `update`, so this package configures none of their requests. Composer, which these commands use, reads the standard proxy environment variables itself, so set `https_proxy` for them as shown in Installation above.

WordPress looks up the IP address of the download host before it downloads a plugin, theme or translation, even when a proxy sends the request (`wp_safe_remote_get()`). On a machine that cannot resolve public hostnames, such as `downloads.wordpress.org`, these commands fail with `A valid URL was not provided.`: `wp plugin install`, `wp plugin update`, `wp theme install` and `wp language core install`. `wp core download`, `wp core update` and the checksum commands still work. Such a machine needs DNS for public hostnames.

The package's README covers [proxy logins](https://github.com/ekamran/http-proxy-command#proxy-logins) (Basic, Digest and NTLM), [proxies that inspect HTTPS](https://github.com/ekamran/http-proxy-command#https-inspection), and [troubleshooting](https://github.com/ekamran/http-proxy-command#troubleshooting).

## Manual Configuration (WordPress Core Only)

If you cannot install community packages or only need to configure proxy support for WordPress core HTTP requests, you can define the core proxy constants in a custom PHP file loaded via `wp-cli.yml`.

1. Create a `proxy.php` file next to the configuration file that will load it (for example in your project root next to `wp-cli.yml`, or in `~/.wp-cli/` next to `config.yml`):

```php
<?php
$proxy_host = getenv( 'HTTPS_PROXY' ) ?: getenv( 'https_proxy' ) ?: getenv( 'HTTP_PROXY' ) ?: getenv( 'http_proxy' );

if ( ! $proxy_host ) {
	return;
}

$proxy_url = parse_url( $proxy_host );

if ( ! is_array( $proxy_url ) || empty( $proxy_url['host'] ) ) {
	return;
}

$proxy_port = ! empty( $proxy_url['port'] ) ? (int) $proxy_url['port'] : null;

if ( null === $proxy_port ) {
	$scheme = ! empty( $proxy_url['scheme'] ) ? $proxy_url['scheme'] : 'http';
	$proxy_port = ( 'https' === $scheme ) ? 443 : 80;
}

define( 'WP_PROXY_HOST', $proxy_url['host'] );
define( 'WP_PROXY_PORT', $proxy_port );

if ( ! empty( $proxy_url['user'] ) ) {
	define( 'WP_PROXY_USERNAME', rawurldecode( $proxy_url['user'] ) );
}

if ( ! empty( $proxy_url['pass'] ) ) {
	define( 'WP_PROXY_PASSWORD', rawurldecode( $proxy_url['pass'] ) );
}

if ( ! defined( 'WP_PROXY_BYPASS_HOSTS' ) ) {
	define( 'WP_PROXY_BYPASS_HOSTS', 'localhost, 127.0.0.1' );
}
```

2. Require this file in your `wp-cli.yml` or `~/.wp-cli/config.yml`. Relative paths in `require` are resolved from the directory of the configuration file, and WP-CLI stops with an error if the file does not exist:

```yaml
require:
  - proxy.php
```

Alternatively, when creating a new WordPress install, you can embed proxy constants in `wp-config.php` using `wp config create --extra-php`:

```bash
wp config create --dbname=example --dbuser=root --dbpass=secret --extra-php <<'PHP'
define( 'WP_PROXY_HOST', 'proxy.example.com' );
define( 'WP_PROXY_PORT', 8080 );
PHP
```

This `extra-php` approach only applies to the generated `wp-config.php` at install time. It does not configure WP-CLI's own HTTP requests and is not suitable for existing installs unless you add the constants manually.

> Note: This manual approach only defines the constants that WordPress core uses for its own HTTP requests. WP-CLI's own HTTP requests do not use them. To route those through the proxy as well, use the [`ekamran/http-proxy-command`](https://github.com/ekamran/http-proxy-command) package. Neither approach covers `wp package` commands (see Limitations above).

## Related Documentation

* [Global parameters and configuration files](https://make.wordpress.org/cli/handbook/references/config/) — how `wp-cli.yml` and the `require` option work.
* [Installing WP-CLI Packages](https://make.wordpress.org/cli/handbook/guides/installing-packages/) — package installation and version constraints.
* [Troubleshooting Guide](https://make.wordpress.org/cli/handbook/guides/troubleshooting/) — debugging network and configuration issues.
