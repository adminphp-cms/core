<?php

namespace AdminPhp\Actions;

use AdminPhp\Models\Media;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

/**
 * Adds a file found on the web to the media library, as if it had been uploaded.
 *
 * The URL comes from outside (an AI client), so the server must not be made to fetch its own
 * network: only http(s) URLs whose host resolves to public addresses are fetched, the address
 * checked is the one connected to (no DNS rebinding), every redirect is checked the same way,
 * and the download stops at the size limit of the library.
 */
class StoreMediaFromUrl
{
    protected const MAX_REDIRECTS = 3;

    public function __construct(protected StoreMedia $storeMedia) {}

    /**
     * @param  string|null  $name  The name shown in the library, the end of the URL by default.
     *
     * @throws ValidationException
     */
    public function handle(string $url, ?string $name = null): Media
    {
        $maxBytes = (int) config('adminphp.media.max_size', 10240) * 1024;
        $path = tempnam(sys_get_temp_dir(), 'adminphp');

        try {
            $response = $this->download($url, $path, $maxBytes);

            $file = new UploadedFile($path, $this->fileName($name, $url, $response), $response->header('Content-Type') ?: null, null, true);

            Validator::make(['file' => $file], [
                'file' => ['required', File::types([...config('adminphp.media.mimes', []), ...config('adminphp.media.document_mimes', [])])->max((int) config('adminphp.media.max_size', 10240))],
            ], [], ['file' => 'url'])->validate();

            return $this->storeMedia->handle($file);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Fetches the URL into the file, following the redirects it is allowed to.
     *
     * @throws ValidationException
     */
    protected function download(string $url, string $path, int $maxBytes): Response
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            [$host, $port, $address] = $this->publicTarget($url);

            try {
                $response = Http::withOptions([
                    'stream' => true,
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]],
                ])
                    ->withoutRedirecting()
                    ->connectTimeout(5)
                    ->timeout(30)
                    ->accept('*/*')
                    ->get($url);
            } catch (ConnectionException) {
                $this->fail('The URL could not be reached.');
            }

            if ($response->redirect()) {
                $url = $this->absoluteUrl((string) $response->header('Location'), $url);

                continue;
            }

            if (! $response->successful()) {
                $this->fail(sprintf('The URL answered with the HTTP status %d.', $response->status()));
            }

            $this->saveBody($response, $path, $maxBytes);

            return $response;
        }

        $this->fail('The URL redirects too many times.');
    }

    /**
     * The host, port and public address to connect to for the URL.
     *
     * @return array{0: string, 1: int, 2: string}
     *
     * @throws ValidationException
     */
    protected function publicTarget(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            $this->fail('Only http and https URLs can be fetched.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $addresses = $this->addresses(trim($host, '[]'));

        if ($addresses === []) {
            $this->fail(sprintf('The host [%s] could not be found.', $host));
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                $this->fail('The URL leads to a private network: only public addresses can be fetched.');
            }
        }

        $address = $addresses[0];

        return [$host, $port, str_contains($address, ':') ? "[{$address}]" : $address];
    }

    /**
     * The IP addresses of the host, itself when it is one.
     *
     * @return array<int, string>
     */
    protected function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null, $records)));
    }

    /**
     * @throws ValidationException
     */
    protected function saveBody(Response $response, string $path, int $maxBytes): void
    {
        $length = $response->header('Content-Length');

        if ($length !== '' && (int) $length > $maxBytes) {
            $this->fail('The file is larger than the media library accepts.');
        }

        $body = $response->toPsrResponse()->getBody();
        $handle = fopen($path, 'wb');
        $written = 0;

        try {
            while (! $body->eof()) {
                $chunk = $body->read(65536);
                $written += strlen($chunk);

                if ($written > $maxBytes) {
                    $this->fail('The file is larger than the media library accepts.');
                }

                fwrite($handle, $chunk);
            }
        } finally {
            fclose($handle);
            $body->close();
        }
    }

    /**
     * The name given, or the last segment of the URL, with an extension matching the content.
     */
    protected function fileName(?string $name, string $url, Response $response): string
    {
        $name = trim((string) ($name ?? '')) ?: rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
        $name = $name !== '' && $name !== '/' ? $name : 'media';

        if (pathinfo($name, PATHINFO_EXTENSION) === '') {
            $extension = match (strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]))) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                'image/avif' => 'avif',
                'application/pdf' => 'pdf',
                default => null,
            };

            $name .= $extension !== null ? ".{$extension}" : '';
        }

        return mb_substr($name, 0, 255);
    }

    protected function absoluteUrl(string $location, string $base): string
    {
        if ($location === '' || preg_match('~^[a-z][a-z0-9+.-]*://~i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        return $origin.rtrim(dirname($parts['path'] ?? '/'), '/').'/'.$location;
    }

    /**
     * @throws ValidationException
     */
    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['url' => $message]);
    }
}
