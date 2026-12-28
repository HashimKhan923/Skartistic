<?php

namespace App\Support;

use App\Models\Integration;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Storage that speaks the S3 language: Cloudflare R2, Backblaze B2, Wasabi, Amazon S3 and others. */
class CloudStore
{
    public function __construct(private array $c) {}

    public static function connected(): ?self
    {
        $i = Integration::for('offsite');

        return $i->active ? new self($i->config) : null;
    }

    /** Only a public address may be used, so nobody can point this at the inside of the server. */
    public static function allowed(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        $host = $u['host'] ?? '';
        if (($u['scheme'] ?? '') !== 'https' || isset($u['user']) || isset($u['query']) || isset($u['port']) || trim($u['path'] ?? '', '/') !== '' || ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (app()->runningUnitTests()) {
            return ! str_ends_with($host, '.internal');
        }
        $ips = gethostbynamel($host) ?: [];

        return $ips && ! array_filter($ips, fn ($ip) => ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }

    /** Writes, reads and removes a tiny file. Throws the reason when one of the three does not work. */
    public function check(): void
    {
        $key = $this->name('connection-test.txt');
        $this->send('PUT', $key, $text = 'Test from the dashboard, '.now());
        if ($this->send('GET', $key)->body() !== $text) {
            throw new \DomainException('The test file came back different.');
        }
        $this->send('DELETE', $key);
    }

    public function put(string $key, string $path, string $sha256): void
    {
        if (filesize($path) > 5 * 1073741824) {
            throw new \DomainException('This file is larger than 5 GB, the most that can be sent in one piece.');
        }
        // The storage compares the fingerprint itself and refuses a damaged upload
        $file = fopen($path, 'rb');
        try {
            $this->send('PUT', $key, $file, $sha256);
        } finally {
            is_resource($file) && fclose($file);
        }
        if ((int) $this->send('HEAD', $key)->header('Content-Length') !== filesize($path)) {
            throw new \DomainException('The copy in the cloud does not have the right size.');
        }
    }

    public function delete(string $key): void
    {
        $this->send('DELETE', $key);
    }

    public function name(string $file): string
    {
        return ltrim(trim($this->c['folder'] ?? '', '/').'/'.$file, '/');
    }

    private function send(string $method, string $key, mixed $body = '', ?string $hash = null): Response
    {
        $hash ??= hash('sha256', is_string($body) ? $body : '');
        $url = rtrim($this->c['endpoint'], '/');
        $host = parse_url($url, PHP_URL_HOST);
        $path = '/'.rawurlencode($this->c['bucket']).'/'.implode('/', array_map('rawurlencode', explode('/', $key)));
        $time = now()->utc()->format('Ymd\THis\Z');
        $day = substr($time, 0, 8);
        $scope = "$day/{$this->c['region']}/s3/aws4_request";
        $request = "$method\n$path\n\nhost:$host\nx-amz-content-sha256:$hash\nx-amz-date:$time\n\nhost;x-amz-content-sha256;x-amz-date\n$hash";
        $sign = array_reduce([$this->c['region'], 's3', 'aws4_request'], fn ($k, $v) => hash_hmac('sha256', $v, $k, true), hash_hmac('sha256', $day, 'AWS4'.$this->c['secret'], true));
        $signature = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$time\n$scope\n".hash('sha256', $request), $sign);
        $http = Http::withHeaders(['x-amz-date' => $time, 'x-amz-content-sha256' => $hash, 'Authorization' => "AWS4-HMAC-SHA256 Credential={$this->c['key']}/$scope, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=$signature"])
            ->withOptions(['allow_redirects' => false])->connectTimeout(15)->timeout(is_string($body) ? 30 : 1800);
        if ($method === 'PUT') {
            $http = $http->withBody(is_string($body) ? $body : Utils::streamFor($body), 'application/octet-stream');
        }
        try {
            $r = $http->send($method, $url.$path);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new \DomainException('The storage does not answer.');
        }
        if (! $r->successful()) {
            $code = preg_match('~<Code>(\w+)</Code>~', $r->body(), $m) ? $m[1] : '';
            throw new \DomainException(match (true) {
                in_array($code, ['InvalidAccessKeyId', 'SignatureDoesNotMatch', 'Unauthorized']), $r->status() === 401 => 'The storage does not accept the key or the secret.',
                $code === 'NoSuchBucket' => 'There is no bucket with this name.',
                $r->status() === 403 => 'The key may not write, read and delete in this bucket.',
                default => 'The storage answered with error '.$r->status().($code ? " ($code)" : '').'.',
            });
        }

        return $r;
    }
}
