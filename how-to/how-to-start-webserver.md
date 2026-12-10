# How to start the webserver

You can use the command `wp server` to launch PHP's built-in web server for a specific WordPress installation. By default, the webserver will start using the localhost and default port 8080 but, you can change them using the `--host` and `--port` options.

### Step 1 - Start the web server using the default settings

```
    $ wp server
    PHP 7.2.24-0ubuntu0.18.04.4 Development Server started at Thu Jun  4 17:40:13 2020
    Listening on http://localhost:8080
    Document root is ../wpdemo.test
    Press Ctrl-C to quit.
```

The command above starts the server using the default settings. We can now open our browser
and visit the link http://localhost:8080 to access our WordPress installation.

### Step 2 - Start the web server using different settings

If you want to specify a different port number or host, you can pass them to the following flags:
`--port` and `--host`

```
    $ wp server --port=9090 --host=192.168.0.4
```

The command above will start the webserver and listen for requests on http://192.168.0.4:9090.
You can open the browser and visit the page to access your WordPress installation.

### Troubleshooting

If the server reports that the address is already in use, another process may
already be listening on that host and port. Stop the earlier `wp server` process
with `Ctrl-C` in its terminal, or choose an unused port:

```sh
wp server --port=8081
```

Open http://localhost:8081 when using this example. Keep the terminal running
while using the site; pressing `Ctrl-C` stops the server.

If requests depend on rules in `.htaccess`, use a web server that supports those
rules. PHP's built-in server does not read `.htaccess`, so starting `wp server`
does not apply custom redirects or access restrictions from that file.
