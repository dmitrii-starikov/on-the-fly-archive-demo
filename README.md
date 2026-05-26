# nginx + mod_zip — streaming archive demo

Demonstrates how to create ZIP archives ‘on the fly’ without buffering to disk, using [mod_zip](https://github.com/evanmiller/mod_zip).

This demo demonstrates not only the documented behaviour regarding the delivery of local 
files from the archive, but also the transfer of files from remote servers within the archive, utilising nginx’s own capabilities. It also demonstrates the option to omit CRC32 checksums for files (this feature was added in one of the most recent commits and has not yet been included in a release).

## Quick start

```bash
make start
```

Open http://localhost:8099

The first build may take a few minutes (compiling nginx and mod_zip from source code)

![how-it-works.gif](assets/how-it-works.gif)

## Key concept

PHP returns `X-Archive-Files: zip` + a manifest body.  
nginx mod_zip intercepts this, fetches each file via **internal subrequest**, and streams the ZIP.

```
037b3c3a   664  /local-files/lorem.txt  lorem.txt
- 1478  /proxy-remote/evanmiller/mod_zip/master/LICENSE remote/LICENSE
```

`-` = CRC32 is now optional; the remaining fields are required.

## Architecture

```
Client
 └─► nginx:8099
      ├─ /api/*  ─── FastCGI ──► PHP-FPM (Slim 4)
      │                               └─ returns X-Archive-Files manifest
      ├─ [internal] /local-files/  ─► alias /var/www/sample-files/
      └─ [internal] /proxy-remote/ ─► proxy_pass raw.githubusercontent.com
      └─ /proxy-head/              ─► the same proxy_pass for github
```

I split the proxy into two prefixes to demonstrate that `nginx mod_zip` subrequests can handle 
internal routes (so you can set up a proxy without exposing files outside the main application), 
but PHP itself can no longer use internal routes, which is why I assigned it a separate prefix.

- `location /local-files/` — `internal` + `alias`: local files, not browser-accessible
- `location /proxy-remote/` — `internal` + `proxy_pass`: remote files, not browser-accessible
- `location /proxy-head/` — `only HEAD` + `proxy_pass`: remote files, browser-accessible

![head-vs-get.gif](assets/head-vs-get.gif)