<?php
declare(strict_types=1);

namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;

/**
 * ArchiveController
 *
 * Builds mod_zip manifests and triggers streaming ZIP downloads.
 *
 * Manifest format per line (tab-separated):
 *   <crc32|->  <size>  <url>  <[folder1/folder2/]filename-in-archive>
 */
class ArchiveController
{
    /**
     * Local sample files — served from /local-files/ (nginx internal alias)
     */
    private array $localFiles = [
        'data.csv'    => '/local-files/data.csv',
        'config.json' => '/local-files/config.json',
        'lorem.txt'   => '/local-files/lorem.txt',
    ];

    /**
     * Remote files from GitHub — proxied via /proxy-remote/ (nginx internal)
     * These are real files from the mod_zip repo itself, fitting the demo theme.
     */
    private array $remoteFiles = [
        'remote/Makefile'           => '/proxy-remote/evanmiller/mod_zip/master/Makefile',
        'remote/ngx_http_zip_file.c'=> '/proxy-remote/evanmiller/mod_zip/master/ngx_http_zip_file.c',
        'remote/README.md'          => '/proxy-remote/evanmiller/mod_zip/master/README.md',
        'remote/CHANGES'            => '/proxy-remote/evanmiller/mod_zip/master/CHANGES',
        'remote/LICENSE'            => '/proxy-remote/evanmiller/mod_zip/master/LICENSE',
    ];

    // ─── Manifest endpoints ──────────────────────────────────────────────────
    public function manifestLocal(Request $req, Response $res): Response
    {
        return $this->jsonResponse($res, [
            'description' => 'Archive: local files only (flat, all in ZIP root)',
            'mode'        => 'local',
            'note'        => 'CRC32=calculated, size=calculated',
            'files'       => $this->buildManifestArray($this->getLocalFilesWithSize()),
        ]);
    }

    public function manifestRemote(Request $req, Response $res): Response
    {
        return $this->jsonResponse($res, [
            'description' => 'Archive: remote GitHub files (proxied via nginx /proxy-remote/)',
            'mode'        => 'remote',
            'note'        => 'nginx proxies /proxy-remote/* → raw.githubusercontent.com internally',
            'files'       => $this->buildManifestArray($this->getRemoteFilesWithSize()),
        ]);
    }

    public function manifestMixed(Request $req, Response $res): Response
    {
        $all = array_merge(
            $this->buildManifestArray($this->getLocalFilesWithSize()),
            $this->buildManifestArray($this->getRemoteFilesWithSize()),
        );

        return $this->jsonResponse($res, [
            'description' => 'Archive: mixed — local files in the root directory + remote/ subfolder',
            'mode'        => 'mixed',
            'note'        => 'Both local and remote files in one archive',
            'files'       => $all,
        ]);
    }

    // ─── Download endpoints ──────────────────────────────────────────────────
    public function downloadLocal(Request $req, Response $res): Response
    {
        return $this->streamZip($res, 'local-files.zip', $this->getLocalFilesWithSize());
    }

    public function downloadRemote(Request $req, Response $res): Response
    {
        return $this->streamZip($res, 'remote-files.zip', $this->getRemoteFilesWithSize());
    }

    public function downloadMixed(Request $req, Response $res): Response
    {
        return $this->streamZip(
            $res,
            'mixed-files.zip',
            array_merge($this->getLocalFilesWithSize(), $this->getRemoteFilesWithSize()),
        );
    }

    // ─── Private helpers ─────────────────────────────────────────────────────
    private function jsonResponse(Response $res, array $data): Response
    {
        $body = $this->stringStream(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        return $res
            ->withHeader('Content-Type', 'application/json')
            ->withBody($body);
    }

    private function stringStream(string $content): \Slim\Psr7\Stream
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        return new \Slim\Psr7\Stream($stream);
    }

    /**
     * Build the X-Archive-Files manifest string and set it on the response.
     * mod_zip picks this header up and replaces the response body with the ZIP.
     *
     * Line format:  crc32  size  url  filename
     */
    private function streamZip(Response $res, string $filename, array $files): Response
    {
        $lines = [];

        foreach ($files as $file) {
            $lines[] = sprintf(
                '%s %d  %s  %s',
                $file['crc32'] ?? '-',
                $file['size'],
                $file['url'],
                $file['name'],
            );
        }

        $manifest = implode("\n", $lines) . "\n";

        $res->getBody()->write($manifest);

        return $res
            ->withHeader('Content-Type', 'text/plain')
            ->withHeader('X-Archive-Files', 'zip')
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . $filename . '"'
            );
    }

    private function buildManifestArray(array $files): array
    {
        $result = [];

        foreach ($files as $file) {
            $result[] = [
                'filename_in_archive' => $file['name'],
                'internal_url'        => $file['url'],
                'crc32'               => $file['crc32'] ?? '-',
                'size'                => $file['size'],
            ];
        }

        return $result;
    }

    /**
     * Local files with real sizes and CRC32.
     */
    private function getLocalFilesWithSize(): array
    {
        $result = [];

        foreach ($this->localFiles as $name => $url) {

            $path = '/var/www/sample-files/' . basename($url);

            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $size = filesize($path);

            // you can use exceptions or other logic what you really need
            if (false === $size) {
                continue;
            }

            $crc32 = hash_file('crc32b', $path);

            $result[] = [
                'name'  => $name,
                'url'   => $url,
                'size'  => $size,
                'crc32' => strtolower($crc32),
            ];
        }

        return $result;
    }

    /**
     * Remote files proxied through nginx.
     *
     * We ask nginx via HEAD request and extract Content-Length.
     */
    private function getRemoteFilesWithSize(): array
    {
        $result = [];

        foreach ($this->remoteFiles as $name => $url) {
            $size = $this->fetchRemoteFileSize($url);

            if (null === $size) {
                continue;
            }

            $result[] = [
                'name' => $name,
                'url'  => $url,
                'size' => $size,
            ];
        }

        return $result;
    }

    private function fetchRemoteFileSize(string $internalUrl): ?int
    {
        /**
         * IMPORTANT: PHP container must access nginx container.
         *
         * `nginx` is service name in compose.yaml file
         */
        $headUrl = str_replace(
            '/proxy-remote/',
            '/proxy-head/',
            $internalUrl
        );

        $url = 'http://nginx' . $headUrl;

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_NOBODY            => true,
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_FOLLOWLOCATION    => true,
            CURLOPT_TIMEOUT           => 10,
            CURLOPT_HEADER            => false,
        ]);

        curl_exec($ch);

        if (curl_errno($ch)) {
            curl_close($ch);

            return null;
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($httpCode >= 400) {
            curl_close($ch);

            return null;
        }

        $size = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);

        curl_close($ch);

        if ($size <= 0) {
            return null;
        }

        return (int) $size;
    }
}
